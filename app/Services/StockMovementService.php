<?php

namespace App\Services;

use App\Models\Item;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Carbon\CarbonInterface as Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya pintu untuk mencatat & membaca pergerakan stok (tabel stock_movements).
 *
 * Dipakai oleh modul Persediaan (InventoryService), Pembelian (PurchasingService),
 * Penjualan (SalesService) serta laporan Kartu Stok, Stok Minimum dan Mutasi Item.
 *
 * Aturan baseline: kolom `items.stok_awal` (diisi dari form Item) dihitung sebagai stok
 * awal di gudang default item SELAMA belum ada transaksi SALDO_AWAL untuk item+gudang tsb.
 */
class StockMovementService
{
    /** Tipe pergerakan yang dikenal (untuk label laporan). */
    public const TYPES = [
        'SALDO_AWAL' => 'Saldo Awal',
        'BELI' => 'Pembelian',
        'RETUR_BELI' => 'Retur Pembelian',
        'JUAL' => 'Penjualan',
        'RETUR_JUAL' => 'Retur Penjualan',
        'MASUK' => 'Item Masuk',
        'KELUAR' => 'Item Keluar',
        'OPNAME' => 'Stok Opname',
        'TRANSFER' => 'Transfer Gudang',
    ];

    // ------------------------------------------------------------------ tulis

    /**
     * Catat satu pergerakan stok. Baris dengan qty masuk & keluar nol diabaikan.
     *
     * @param  array{item_id:int, warehouse_id:int, no_transaksi:string, tanggal:mixed, tipe:string,
     *               qty_masuk?:float, qty_keluar?:float, kantor?:string, keterangan?:?string,
     *               relasi_nama?:?string, document_id?:?int}  $a
     */
    public function record(array $a): ?StockMovement
    {
        $in = round((float) ($a['qty_masuk'] ?? 0), 4);
        $out = round((float) ($a['qty_keluar'] ?? 0), 4);
        if ($in < 0 || $out < 0) {
            throw ValidationException::withMessages(['lines' => 'Jumlah pergerakan stok tidak boleh negatif.']);
        }
        if ($in <= 0 && $out <= 0) {
            return null;
        }
        if (empty($a['item_id']) || empty($a['warehouse_id']) || empty($a['no_transaksi']) || empty($a['tipe'])) {
            throw ValidationException::withMessages(['lines' => 'Data pergerakan stok tidak lengkap.']);
        }

        app(PeriodLockService::class)->assertOpen($a['tanggal'] ?? now());

        return StockMovement::query()->forceCreate([
            'item_id' => (int) $a['item_id'],
            'warehouse_id' => (int) $a['warehouse_id'],
            'document_id' => $a['document_id'] ?? null,
            'no_transaksi' => $a['no_transaksi'],
            'kantor' => $a['kantor'] ?? 'UTM',
            'tanggal' => $a['tanggal'] ?? now(),
            'tipe' => $a['tipe'],
            'keterangan' => $a['keterangan'] ?? null,
            'qty_masuk' => $in,
            'qty_keluar' => $out,
            'relasi_nama' => $a['relasi_nama'] ?? null,
        ]);
    }

    /** Barang masuk ke gudang. */
    public function in(int $itemId, int $warehouseId, float $qty, array $meta): ?StockMovement
    {
        return $this->record(['item_id' => $itemId, 'warehouse_id' => $warehouseId, 'qty_masuk' => $qty] + $meta);
    }

    /** Barang keluar dari gudang; bila $check true, stok harus mencukupi. */
    public function out(int $itemId, int $warehouseId, float $qty, array $meta, bool $check = true): ?StockMovement
    {
        if ($check) {
            $this->assertAvailable($itemId, $warehouseId, $qty);
        }

        return $this->record(['item_id' => $itemId, 'warehouse_id' => $warehouseId, 'qty_keluar' => $qty] + $meta);
    }

    /** Hapus seluruh pergerakan milik satu nomor transaksi (opsional: tipe tertentu). */
    public function removeTransaction(string $noTransaksi, string|array|null $tipe = null): int
    {
        $query = StockMovement::query()
            ->where('no_transaksi', $noTransaksi)
            ->when($tipe, fn ($q) => $q->whereIn('tipe', (array) $tipe));
        $this->assertMovementsOpen($query);

        return $query->delete();
    }

    /** Hapus pergerakan milik dokumen persediaan. */
    public function removeDocument(int $documentId): int
    {
        $query = StockMovement::query()->where('document_id', $documentId);
        $this->assertMovementsOpen($query);

        return $query->delete();
    }

    /** Pergerakan stok di periode terkunci tidak boleh dihapus. */
    private function assertMovementsOpen($query): void
    {
        $locks = app(PeriodLockService::class);
        (clone $query)->pluck('tanggal')
            ->map(fn ($d) => PeriodLockService::periodeOf($d))->unique()
            ->each(fn ($p) => $locks->assertOpen($p.'-01'));
    }

    // ------------------------------------------------------------------ baca

    /** Stok awal implisit dari master item (lihat docblock kelas). */
    public function baseline(int $itemId, ?int $warehouseId = null): float
    {
        $item = Item::query()->find($itemId, ['id', 'warehouse_id', 'stok_awal']);
        if (! $item || (float) $item->stok_awal == 0.0 || ! $item->warehouse_id) {
            return 0.0;
        }
        if ($warehouseId !== null && (int) $item->warehouse_id !== $warehouseId) {
            return 0.0;
        }
        $hasSaldoAwal = StockMovement::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $item->warehouse_id)
            ->where('tipe', 'SALDO_AWAL')
            ->exists();

        return $hasSaldoAwal ? 0.0 : (float) $item->stok_awal;
    }

    /** Stok item di satu gudang (atau semua gudang bila null) sampai waktu tertentu. */
    public function onHand(int $itemId, ?int $warehouseId = null, ?Carbon $until = null): float
    {
        $net = (float) StockMovement::query()
            ->where('item_id', $itemId)
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($until, fn ($q) => $q->where('tanggal', '<=', $until))
            ->selectRaw('COALESCE(SUM(qty_masuk), 0) - COALESCE(SUM(qty_keluar), 0) as s')
            ->value('s');

        return round($this->baseline($itemId, $warehouseId) + $net, 4);
    }

    /** Stok item di seluruh gudang (dipakai perhitungan HPP rata-rata). */
    public function itemStock(int $itemId, ?Carbon $until = null): float
    {
        return $this->onHand($itemId, null, $until);
    }

    public function assertAvailable(int $itemId, int $warehouseId, float $qty, string $field = 'lines'): void
    {
        $onHand = $this->onHand($itemId, $warehouseId);
        if ($onHand + 1e-6 < $qty) {
            $kode = Item::query()->whereKey($itemId)->value('kode');
            $gudang = Warehouse::query()->whereKey($warehouseId)->value('kode');
            throw ValidationException::withMessages([
                $field => "Stok {$kode} di gudang {$gudang} tidak cukup (tersedia ".$this->fmt($onHand).', diminta '.$this->fmt($qty).').',
            ]);
        }
    }

    /** @param  array<int,string>  $keys  "item_id:warehouse_id" */
    public function assertNotNegative(array $keys, string $field = 'lines'): void
    {
        foreach (array_unique($keys) as $key) {
            [$itemId, $whId] = array_map('intval', explode(':', $key));
            if ($this->onHand($itemId, $whId) < -1e-6) {
                $kode = Item::query()->whereKey($itemId)->value('kode');
                $gudang = Warehouse::query()->whereKey($whId)->value('kode');
                throw ValidationException::withMessages([$field => "Stok {$kode} di gudang {$gudang} akan menjadi negatif."]);
            }
        }
    }

    /**
     * Kartu stok: saldo awal periode, daftar pergerakan dengan saldo berjalan, dan total.
     *
     * @return array{saldo_awal:float,total_masuk:float,total_keluar:float,saldo_akhir:float,rows:array<int,array>}
     */
    public function ledger(int $itemId, ?int $warehouseId, Carbon $from, Carbon $to): array
    {
        $base = StockMovement::query()
            ->where('item_id', $itemId)
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId));

        $prior = (clone $base)->where('tanggal', '<', $from)
            ->selectRaw('COALESCE(SUM(qty_masuk), 0) as masuk, COALESCE(SUM(qty_keluar), 0) as keluar')
            ->first();

        $saldoAwal = $this->baseline($itemId, $warehouseId) + (float) $prior->masuk - (float) $prior->keluar;
        $running = $saldoAwal;
        $masuk = 0.0;
        $keluar = 0.0;
        $rows = [];

        $list = (clone $base)->with('warehouse:id,kode')->whereBetween('tanggal', [$from, $to])->orderBy('tanggal')->orderBy('id')->get();
        foreach ($list as $m) {
            $in = (float) $m->qty_masuk;
            $outQ = (float) $m->qty_keluar;
            $running += $in - $outQ;
            $masuk += $in;
            $keluar += $outQ;
            $rows[] = [
                'id' => $m->id,
                'no_transaksi' => $m->no_transaksi,
                'kantor' => $m->kantor,
                'tanggal' => $m->tanggal->format('Y-m-d H:i'),
                'tipe' => $m->tipe,
                'tipe_label' => self::TYPES[$m->tipe] ?? $m->tipe,
                'gudang' => $m->warehouse?->kode,
                'keterangan' => $m->keterangan,
                'qty_masuk' => $in,
                'qty_keluar' => $outQ,
                'saldo' => round($running, 2),
                'relasi_nama' => $m->relasi_nama,
            ];
        }

        return [
            'saldo_awal' => round($saldoAwal, 2),
            'total_masuk' => round($masuk, 2),
            'total_keluar' => round($keluar, 2),
            'saldo_akhir' => round($running, 2),
            'rows' => $rows,
        ];
    }

    /**
     * Ringkasan mutasi per item (stok awal, masuk, keluar, akhir) dalam periode.
     * Nilai dihitung dengan HPP rata-rata item saat ini.
     *
     * @return Collection<int,array>
     */
    public function mutationSummary(Carbon $from, Carbon $to, ?int $warehouseId = null, ?string $keyword = null, bool $onlyMoving = false): Collection
    {
        $items = Item::query()
            ->with(['baseUnit:id,kode', 'itemType:id,nama'])
            ->whereNotIn('tipe', ['jasa', 'non_inventory'])
            ->when($keyword, fn ($q) => $q->where(fn ($w) => $w->where('kode', 'like', "%{$keyword}%")->orWhere('nama', 'like', "%{$keyword}%")))
            ->orderBy('kode')
            ->get(['id', 'kode', 'nama', 'base_unit_id', 'item_type_id', 'rak', 'harga_pokok', 'warehouse_id', 'stok_awal']);

        $agg = fn ($q) => $q->when($warehouseId !== null, fn ($w) => $w->where('warehouse_id', $warehouseId))
            ->groupBy('item_id')
            ->selectRaw('item_id, COALESCE(SUM(qty_masuk),0) as masuk, COALESCE(SUM(qty_keluar),0) as keluar')
            ->get()->keyBy('item_id');

        $prior = $agg(StockMovement::query()->where('tanggal', '<', $from));
        $period = $agg(StockMovement::query()->whereBetween('tanggal', [$from, $to]));

        return $items->map(function (Item $item) use ($prior, $period, $warehouseId) {
            $p = $prior[$item->id] ?? null;
            $m = $period[$item->id] ?? null;
            $awal = $this->baseline($item->id, $warehouseId) + (float) ($p->masuk ?? 0) - (float) ($p->keluar ?? 0);
            $masuk = (float) ($m->masuk ?? 0);
            $keluar = (float) ($m->keluar ?? 0);
            $akhir = $awal + $masuk - $keluar;
            $hpp = (float) $item->harga_pokok;

            return [
                'item_id' => $item->id,
                'kode' => $item->kode,
                'nama' => $item->nama,
                'satuan' => $item->baseUnit?->kode,
                'jenis_id' => $item->item_type_id,
                'jenis' => $item->itemType?->nama,
                'rak' => $item->rak,
                'stok_awal' => round($awal, 2),
                'masuk' => round($masuk, 2),
                'keluar' => round($keluar, 2),
                'stok_akhir' => round($akhir, 2),
                'hpp' => $hpp,
                'nilai_akhir' => round($akhir * $hpp, 2),
            ];
        })->when($onlyMoving, fn ($c) => $c->filter(fn ($r) => $r['stok_awal'] != 0 || $r['masuk'] != 0 || $r['keluar'] != 0))->values();
    }

    /**
     * Item persediaan yang stoknya <= stok minimum, per gudang.
     *
     * @return Collection<int,array>
     */
    public function belowMinimum(?int $warehouseId = null, ?string $keyword = null): Collection
    {
        $warehouses = Warehouse::query()->where('is_active', true)
            ->when($warehouseId !== null, fn ($q) => $q->whereKey($warehouseId))
            ->orderBy('kode')->get(['id', 'kode']);

        $items = Item::query()
            ->with(['baseUnit:id,kode', 'supplier:id,kode,nama', 'itemType:id,nama'])
            ->where('is_active', true)
            ->whereNotIn('tipe', ['jasa', 'non_inventory'])
            ->where('stok_minimum', '>', 0)
            ->when($keyword, fn ($q) => $q->where(fn ($w) => $w->where('kode', 'like', "%{$keyword}%")->orWhere('nama', 'like', "%{$keyword}%")))
            ->orderBy('kode')
            ->get();

        $rows = collect();
        foreach ($items as $item) {
            foreach ($warehouses as $wh) {
                $stok = $this->onHand($item->id, $wh->id);
                if ($stok <= (float) $item->stok_minimum + 1e-6) {
                    $max = (float) $item->stok_maksimum;
                    $rows->push([
                        'item_id' => $item->id,
                        'kode' => $item->kode,
                        'nama' => $item->nama,
                        'satuan' => $item->baseUnit?->kode,
                        'jenis_id' => $item->item_type_id,
                        'jenis' => $item->itemType?->nama,
                        'warehouse_id' => $wh->id,
                        'gudang' => $wh->kode,
                        'supplier_id' => $item->supplier_id,
                        'supplier' => $item->supplier?->nama,
                        'stok' => round($stok, 2),
                        'stok_minimum' => (float) $item->stok_minimum,
                        'stok_maksimum' => $max,
                        'kurang' => round((float) $item->stok_minimum - $stok, 2),
                        'saran_pesan' => round(max(0, ($max > 0 ? $max : (float) $item->stok_minimum) - $stok), 2),
                        'harga_pokok' => (float) $item->harga_pokok,
                    ]);
                }
            }
        }

        return $rows;
    }

    private function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
