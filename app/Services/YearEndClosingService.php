<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\StockPeriodBalance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proses Tahunan (tutup buku).
 *
 *  1. Closing entry: saldo akun nominal (Pendapatan, HPP, Biaya, Pendapatan/Biaya Lain) tahun itu
 *     dinolkan ke akun Laba Ditahan (pemetaan `laba_ditahan` di Setting Perkiraan, harus akun Modal).
 *     Jurnal tutup bertanggal 31 Desember, jenis TUTUP_TAHUN, sumber (year_end_closing, tahun).
 *  2. Carry-forward: saldo akhir akun riil disimpan sebagai SALDO AWAL tahun berikutnya di
 *     `account_year_openings` (record saldo awal, bukan jurnal pembuka), dan saldo stok akhir
 *     Desember disalin ke baris Januari tahun berikutnya di `stock_period_balances`.
 *
 * Idempoten: menutup tahun yang sudah ditutup tidak membuat jurnal/saldo ganda. Dapat dibuka kembali
 * (reopen) dengan menghapus jurnal tutup dan carry-forward tahun tersebut.
 */
class YearEndClosingService
{
    /** Kelompok akun nominal yang ditutup. */
    public const NOMINAL = ['PENDAPATAN', 'HPP', 'BEBAN', 'PENDAPATAN_LAIN', 'BEBAN_LAIN'];

    private const REAL = ['ASET', 'KEWAJIBAN', 'MODAL'];

    public function __construct(
        private readonly PeriodLockService $locks,
        private readonly MonthlyClosingService $monthly,
        private readonly JournalPostingService $journal,
        private readonly DocumentNumberService $numbers,
    ) {}

    /** @return array{fiscal_year:FiscalYear, sudah_ditutup:bool} */
    public function close(int $tahun, ?int $userId): array
    {
        return DB::transaction(function () use ($tahun, $userId) {
            $fy = FiscalYear::query()->where('tahun', $tahun)->lockForUpdate()->first();
            if ($fy && $fy->status === FiscalYear::CLOSED) {
                return ['fiscal_year' => $fy, 'sudah_ditutup' => true]; // idempoten
            }

            $this->assertCanClose($tahun);
            $retained = $this->retainedEarningsAccount();

            return $this->locks->runAsClosing($this, function () use ($tahun, $userId, $retained, $fy) {
                [$start, $next] = $this->yearBounds($tahun);

                // 1) Closing entry
                $net = DB::table('journal_lines')
                    ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
                    ->join('accounts', 'accounts.kode', '=', 'journal_lines.account_kode')
                    ->whereIn('accounts.kelompok', self::NOMINAL)
                    ->where('journals.tanggal', '>=', $start)->where('journals.tanggal', '<', $next)
                    ->where('journals.source_type', '!=', JournalPostingService::SRC_YEAR_END)
                    ->groupBy('journal_lines.account_kode')
                    ->selectRaw('journal_lines.account_kode as kode, COALESCE(SUM(journal_lines.debit),0) - COALESCE(SUM(journal_lines.kredit),0) as net')
                    ->get();

                $lines = [];
                $laba = 0.0; // laba = kredit nominal - debit nominal
                foreach ($net as $r) {
                    $v = round((float) $r->net, 2);
                    if ($v == 0.0) {
                        continue;
                    }
                    $lines[] = ['akun' => $r->kode, 'debit' => $v < 0 ? -$v : 0, 'kredit' => $v > 0 ? $v : 0, 'keterangan' => "Tutup buku {$tahun}"];
                    $laba -= $v;
                }
                $laba = round($laba, 2);
                $lines[] = ['akun' => $retained, 'debit' => $laba < 0 ? -$laba : 0, 'kredit' => $laba > 0 ? $laba : 0, 'keterangan' => "Laba (rugi) tahun {$tahun}"];

                $closing = $this->journal->post([
                    'no_transaksi' => $this->numbers->next('TT', 'UTM', Carbon::create($tahun, 12, 31)),
                    'tanggal' => "{$tahun}-12-31",
                    'jenis' => 'TUTUP_TAHUN',
                    'source_type' => JournalPostingService::SRC_YEAR_END,
                    'source_id' => $tahun,
                    'keterangan' => "Jurnal penutup tahun {$tahun}",
                    'created_by' => $userId,
                ], $lines);

                // 2) Carry-forward saldo akun riil -> saldo awal tahun berikutnya
                $this->writeOpenings($tahun);
                $this->monthly->snapshotAccounts("{$tahun}-12"); // Desember sekarang memuat jurnal tutup
                $this->carryForwardStock($tahun);

                $fy = FiscalYear::query()->updateOrCreate(['tahun' => $tahun], [
                    'status' => FiscalYear::CLOSED, 'laba_bersih' => $laba, 'closing_journal_id' => $closing?->id,
                    'closed_at' => now(), 'closed_by' => $userId,
                ]);
                $this->locks->log('TAHUN', (string) $tahun, 'CLOSE', $userId);

                return ['fiscal_year' => $fy, 'sudah_ditutup' => false];
            });
        });
    }

    /** Buka kembali tahun yang sudah ditutup: hapus jurnal tutup dan carry-forward tahun itu. */
    public function reopen(int $tahun, ?int $userId, string $alasan): FiscalYear
    {
        return DB::transaction(function () use ($tahun, $userId, $alasan) {
            $fy = FiscalYear::query()->where('tahun', $tahun)->lockForUpdate()->first();
            if (! $fy || $fy->status !== FiscalYear::CLOSED) {
                throw ValidationException::withMessages(['tahun' => "Tahun {$tahun} belum ditutup."]);
            }
            $nextYear = $tahun + 1;
            if (FiscalYear::query()->where('tahun', $nextYear)->where('status', FiscalYear::CLOSED)->exists()) {
                throw ValidationException::withMessages(['tahun' => "Tahun {$nextYear} sudah ditutup. Buka tutup tahun {$nextYear} terlebih dahulu."]);
            }
            $lockedNext = AccountingPeriod::query()->where('status', AccountingPeriod::LOCKED)->where('periode', 'like', "{$nextYear}-%")->exists();
            if ($lockedNext) {
                throw ValidationException::withMessages(['tahun' => "Periode tahun {$nextYear} sudah ada yang dikunci. Buka kunci bulan-bulan tersebut terlebih dahulu."]);
            }

            return $this->locks->runAsClosing($this, function () use ($fy, $tahun, $nextYear, $userId, $alasan) {
                $this->journal->remove(JournalPostingService::SRC_YEAR_END, $tahun);
                DB::table('account_year_openings')->where('tahun', $nextYear)->delete();
                StockPeriodBalance::query()->where('periode', "{$nextYear}-01")->delete();
                $this->monthly->snapshotAccounts("{$tahun}-12");

                $fy->update([
                    'status' => FiscalYear::OPEN, 'closing_journal_id' => null, 'laba_bersih' => 0,
                    'reopened_at' => now(), 'reopened_by' => $userId, 'alasan_buka' => $alasan,
                ]);
                $this->locks->log('TAHUN', (string) $tahun, 'REOPEN', $userId, $alasan);

                return $fy->fresh();
            });
        });
    }

    // ------------------------------------------------------------------ validasi

    public function assertCanClose(int $tahun): void
    {
        if ($tahun < 2000 || $tahun > (int) now()->year) {
            throw ValidationException::withMessages(['tahun' => 'Tahun buku tidak valid atau belum berjalan.']);
        }

        $locked = array_flip($this->locks->lockedPeriods());
        $missing = [];
        for ($m = 1; $m <= 12; $m++) {
            if (! isset($locked[sprintf('%d-%02d', $tahun, $m)])) {
                $missing[] = PeriodLockService::MONTHS[$m];
            }
        }
        if ($missing) {
            throw ValidationException::withMessages([
                'tahun' => "Proses Tahunan {$tahun} ditolak: bulan berikut belum diproses (Proses Bulanan): ".implode(', ', $missing).'.',
            ]);
        }

        $first = $this->locks->firstDataYear();
        if ($first !== null) {
            for ($y = $first; $y < $tahun; $y++) {
                if (! FiscalYear::query()->where('tahun', $y)->where('status', FiscalYear::CLOSED)->exists()) {
                    throw ValidationException::withMessages(['tahun' => "Tahun {$y} belum ditutup. Tutup tahun secara berurutan."]);
                }
            }
        }
    }

    /** Akun Laba Ditahan dari pemetaan (bukan hardcode); wajib ada, aktif, detail, dan bertipe Modal. */
    public function retainedEarningsAccount(): string
    {
        $this->journal->flushLinks(); // selalu baca pengaturan terbaru
        $kode = $this->journal->account('laba_ditahan');
        $acc = Account::query()->where('kode', $kode)->first();
        if (! $acc || $acc->is_header || ! $acc->is_active || $acc->kelompok !== 'MODAL') {
            throw ValidationException::withMessages([
                'tahun' => "Akun Laba Ditahan ({$kode}) tidak valid: harus akun detail aktif bertipe Modal. Perbaiki di Setting Perkiraan.",
            ]);
        }

        return $kode;
    }

    // ------------------------------------------------------------------ carry-forward

    /** Simpan saldo awal tahun berikutnya dan pastikan akun nominal bernilai nol setelah closing. */
    private function writeOpenings(int $tahun): void
    {
        [, $next] = $this->yearBounds($tahun);

        $rows = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.kode', '=', 'journal_lines.account_kode')
            ->where('journals.tanggal', '<', $next)
            ->groupBy('journal_lines.account_kode', 'accounts.kelompok')
            ->selectRaw('journal_lines.account_kode as kode, accounts.kelompok as kelompok, COALESCE(SUM(journal_lines.debit),0) - COALESCE(SUM(journal_lines.kredit),0) as net')
            ->get();

        $now = now();
        $openings = [];
        foreach ($rows as $r) {
            $v = round((float) $r->net, 2);
            if ($v == 0.0) {
                continue;
            }
            if (in_array($r->kelompok, self::NOMINAL, true)) {
                throw ValidationException::withMessages(['tahun' => "Saldo akun nominal {$r->kode} belum nol setelah closing (periksa tahun-tahun sebelumnya)."]);
            }
            $openings[] = [
                'tahun' => $tahun + 1, 'account_kode' => $r->kode,
                'debit' => $v > 0 ? $v : 0, 'kredit' => $v < 0 ? -$v : 0, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        $d = round(array_sum(array_column($openings, 'debit')), 2);
        $k = round(array_sum(array_column($openings, 'kredit')), 2);
        if (abs($d - $k) >= 0.005) {
            throw ValidationException::withMessages(['tahun' => 'Saldo awal tahun berikutnya tidak seimbang (debit '.$d.' / kredit '.$k.'). Periksa jurnal.']);
        }

        DB::table('account_year_openings')->where('tahun', $tahun + 1)->delete();
        foreach (array_chunk($openings, 200) as $chunk) {
            DB::table('account_year_openings')->insert($chunk);
        }
    }

    /** Stok akhir Desember menjadi stok awal Januari tahun berikutnya. */
    private function carryForwardStock(int $tahun): void
    {
        $now = now();
        $rows = StockPeriodBalance::query()->where('periode', "{$tahun}-12")->get()->map(fn ($b) => [
            'item_id' => $b->item_id, 'warehouse_id' => $b->warehouse_id, 'periode' => ($tahun + 1).'-01',
            'qty_awal' => $b->qty_akhir, 'nilai_awal' => $b->nilai_akhir,
            'qty_masuk' => 0, 'nilai_masuk' => 0, 'qty_keluar' => 0, 'nilai_keluar' => 0,
            'qty_akhir' => $b->qty_akhir, 'nilai_akhir' => $b->nilai_akhir,
            'created_at' => $now, 'updated_at' => $now,
        ])->all();

        StockPeriodBalance::query()->where('periode', ($tahun + 1).'-01')->delete();
        foreach (array_chunk($rows, 200) as $chunk) {
            StockPeriodBalance::query()->insert($chunk);
        }
    }

    /** @return array{0:string,1:string} 1 Januari tahun itu dan 1 Januari tahun berikutnya. */
    private function yearBounds(int $tahun): array
    {
        return ["{$tahun}-01-01", ($tahun + 1).'-01-01'];
    }
}
