<?php

namespace App\Services;

use App\Models\Item;
use App\Models\StockMovement;
use App\Models\StockPeriodBalance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Proses Bulanan: hitung ulang dan konsolidasi saldo akun (account_period_balances) serta saldo
 * stok (stock_period_balances) untuk satu bulan, lalu kunci periode tersebut.
 *
 * Idempoten: snapshot bulan yang sama dihapus lalu ditulis ulang, sehingga dijalankan berulang
 * tidak menggandakan saldo. Bulan hanya dapat dikunci berurutan (lihat PeriodLockService).
 */
class MonthlyClosingService
{
    public function __construct(private readonly PeriodLockService $locks) {}

    /**
     * @return array{periode:string, akun:int, stok:int, stok_minus:int, sudah_terkunci:bool}
     */
    public function process(string $periode, ?int $userId, bool $perbaikanStok = false): array
    {
        return DB::transaction(function () use ($periode, $userId, $perbaikanStok) {
            $this->locks->assertCanLock($periode);
            $already = in_array($periode, $this->locks->lockedPeriods(), true);

            return $this->locks->runAsClosing($this, function () use ($periode, $userId, $perbaikanStok, $already) {
                $akun = $this->snapshotAccounts($periode);

                if ($perbaikanStok) {
                    // Perbaikan stok: hitung ulang snapshot stok semua bulan terkunci sebelumnya.
                    foreach ($this->locks->lockedPeriods() as $p) {
                        if ($p < $periode) {
                            $this->snapshotStock($p);
                        }
                    }
                }
                [$stok, $minus] = $this->snapshotStock($periode);

                $this->locks->lock($periode, $userId);

                return ['periode' => $periode, 'akun' => $akun, 'stok' => $stok, 'stok_minus' => $minus, 'sudah_terkunci' => $already];
            });
        });
    }

    /** Tulis ulang saldo akun per bulan dari jurnal. Mengembalikan jumlah akun. */
    public function snapshotAccounts(string $periode): int
    {
        [$start, $next] = $this->bounds($periode);

        $agg = fn ($q) => $q->groupBy('journal_lines.account_kode')
            ->selectRaw('journal_lines.account_kode as kode, COALESCE(SUM(journal_lines.debit),0) as d, COALESCE(SUM(journal_lines.kredit),0) as k')
            ->get()->keyBy('kode');

        $base = fn () => DB::table('journal_lines')->join('journals', 'journals.id', '=', 'journal_lines.journal_id');
        $prior = $agg($base()->where('journals.tanggal', '<', $start));
        $month = $agg($base()->where('journals.tanggal', '>=', $start)->where('journals.tanggal', '<', $next));

        $now = now();
        $rows = [];
        foreach ($prior->keys()->merge($month->keys())->unique()->sort() as $kode) {
            $awal = round((float) ($prior[$kode]->d ?? 0) - (float) ($prior[$kode]->k ?? 0), 2);
            $d = round((float) ($month[$kode]->d ?? 0), 2);
            $k = round((float) ($month[$kode]->k ?? 0), 2);
            if ($awal == 0.0 && $d == 0.0 && $k == 0.0) {
                continue;
            }
            $rows[] = [
                'periode' => $periode, 'account_kode' => $kode, 'saldo_awal' => $awal,
                'mutasi_debit' => $d, 'mutasi_kredit' => $k, 'saldo_akhir' => round($awal + $d - $k, 2),
                'created_at' => $now, 'updated_at' => $now,
            ];
        }

        DB::table('account_period_balances')->where('periode', $periode)->delete();
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('account_period_balances')->insert($chunk);
        }

        return count($rows);
    }

    /**
     * Tulis ulang saldo stok per item+gudang. Nilai memakai HPP rata-rata item (sama dengan Mutasi Item).
     *
     * @return array{0:int,1:int} [jumlah baris, jumlah baris bersaldo akhir minus]
     */
    public function snapshotStock(string $periode): array
    {
        [$start, $next] = $this->bounds($periode);

        $items = Item::query()->whereNotIn('tipe', ['jasa', 'non_inventory'])
            ->get(['id', 'harga_pokok', 'warehouse_id', 'stok_awal'])->keyBy('id');

        $agg = fn ($q) => $q->groupBy('item_id', 'warehouse_id')
            ->selectRaw('item_id, warehouse_id, COALESCE(SUM(qty_masuk),0) as masuk, COALESCE(SUM(qty_keluar),0) as keluar')
            ->get()->keyBy(fn ($r) => $r->item_id.'|'.$r->warehouse_id);

        $prior = $agg(StockMovement::query()->where('tanggal', '<', $start));
        $month = $agg(StockMovement::query()->where('tanggal', '>=', $start)->where('tanggal', '<', $next));

        // Stok awal master item dihitung sebagai baseline selama belum ada transaksi SALDO_AWAL.
        $hasOpening = StockMovement::query()->where('tipe', 'SALDO_AWAL')->select('item_id', 'warehouse_id')->distinct()->get()
            ->mapWithKeys(fn ($r) => [$r->item_id.'|'.$r->warehouse_id => true]);
        $baseline = [];
        foreach ($items as $it) {
            $key = $it->id.'|'.$it->warehouse_id;
            if ($it->warehouse_id && (float) $it->stok_awal != 0.0 && ! isset($hasOpening[$key])) {
                $baseline[$key] = (float) $it->stok_awal;
            }
        }

        $now = now();
        $rows = [];
        $minus = 0;
        foreach ($prior->keys()->merge($month->keys())->merge(array_keys($baseline))->unique() as $key) {
            [$itemId, $whId] = array_map('intval', explode('|', $key));
            $item = $items[$itemId] ?? null;
            if (! $item) {
                continue;
            }
            $awal = ($baseline[$key] ?? 0) + (float) ($prior[$key]->masuk ?? 0) - (float) ($prior[$key]->keluar ?? 0);
            $in = (float) ($month[$key]->masuk ?? 0);
            $out = (float) ($month[$key]->keluar ?? 0);
            if ($awal == 0.0 && $in == 0.0 && $out == 0.0) {
                continue;
            }
            $akhir = $awal + $in - $out;
            $hpp = (float) $item->harga_pokok;
            $minus += $akhir < 0 ? 1 : 0;
            $rows[] = [
                'item_id' => $itemId, 'warehouse_id' => $whId, 'periode' => $periode,
                'qty_awal' => round($awal, 2), 'nilai_awal' => round($awal * $hpp, 2),
                'qty_masuk' => round($in, 2), 'nilai_masuk' => round($in * $hpp, 2),
                'qty_keluar' => round($out, 2), 'nilai_keluar' => round($out * $hpp, 2),
                'qty_akhir' => round($akhir, 2), 'nilai_akhir' => round($akhir * $hpp, 2),
                'created_at' => $now, 'updated_at' => $now,
            ];
        }

        StockPeriodBalance::query()->where('periode', $periode)->delete();
        foreach (array_chunk($rows, 200) as $chunk) {
            StockPeriodBalance::query()->insert($chunk);
        }

        return [count($rows), $minus];
    }

    /** @return array{0:string,1:string} awal bulan dan awal bulan berikutnya (Y-m-d). */
    private function bounds(string $periode): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $periode.'-01')->startOfDay();

        return [$start->toDateString(), $start->copy()->addMonth()->toDateString()];
    }
}
