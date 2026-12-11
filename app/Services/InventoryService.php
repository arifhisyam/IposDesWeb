<?php

namespace App\Services;

use App\Models\InventoryDocument;
use App\Models\InventoryDocumentLine;
use App\Models\InventoryLineSerial;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posting dokumen persediaan: SALDO_AWAL, MASUK, KELUAR, OPNAME, TRANSFER.
 *
 * Format $data untuk save():
 *  - tanggal (Y-m-d), warehouse_id, keterangan, akun_kode
 *  - warehouse_to_id (khusus TRANSFER)
 *  - lines[]: item_id, unit_id?, qty, harga?, keterangan?, serials?[]
 *      SALDO_AWAL: tiap baris wajib warehouse_id
 *      OPNAME    : pakai `fisik` (satuan dasar) sebagai pengganti `qty`
 */
class InventoryService
{
    /** Status serial setelah keluar lewat Item Keluar / Opname minus. */
    public const SERIAL_OUT_STATUS = 'sold';

    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly SalesService $sales,
    ) {}

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    // ------------------------------------------------------------------ public API

    public function save(string $tipe, array $data, ?User $user = null, ?InventoryDocument $existing = null): InventoryDocument
    {
        if (! isset(InventoryDocument::PREFIXES[$tipe])) {
            $this->fail('tipe', 'Tipe dokumen persediaan tidak dikenal.');
        }

        return DB::transaction(function () use ($tipe, $data, $user, $existing) {
            $tanggal = $this->resolveDate($tipe, $data['tanggal'] ?? null);
            $this->validateHeader($tipe, $data, $existing);

            $affected = [];
            if ($existing) {
                $doc = InventoryDocument::query()->lockForUpdate()->findOrFail($existing->id);
                if ($doc->tipe !== $tipe) {
                    $this->fail('tipe', 'Tipe dokumen tidak cocok.');
                }
                $affected = $this->reverse($doc);
            } else {
                $kantor = $user?->location_code ?: 'UTM';
                $doc = new InventoryDocument([
                    'tipe' => $tipe,
                    'kantor' => $kantor,
                    'no_transaksi' => $this->numbers->next(InventoryDocument::PREFIXES[$tipe], $kantor, $tanggal),
                    'created_by' => $user?->id,
                ]);
            }

            $doc->fill([
                'tanggal' => $tanggal,
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'warehouse_to_id' => $tipe === 'TRANSFER' ? ($data['warehouse_to_id'] ?? null) : null,
                'akun_kode' => $data['akun_kode'] ?? null,
                'keterangan' => $data['keterangan'] ?? null,
                'updated_by' => $user?->id,
            ]);
            $doc->save();

            $rows = $data['lines'] ?? [];
            if (! is_array($rows) || count($rows) === 0) {
                $this->fail('lines', 'Detail item tidak boleh kosong.');
            }

            foreach ($rows as $row) {
                $affected = array_merge($affected, $this->postLine($doc, (array) $row));
            }

            $this->assertNoNegativeStock($affected);

            return $doc->load(['lines.item', 'lines.unit', 'lines.warehouse', 'lines.serials', 'warehouse', 'warehouseTo']);
        });
    }

    public function delete(InventoryDocument $document): void
    {
        DB::transaction(function () use ($document) {
            $doc = InventoryDocument::query()->lockForUpdate()->findOrFail($document->id);
            $affected = $this->reverse($doc);
            $doc->delete();
            $this->assertNoNegativeStock($affected);
        });
    }

    /**
     * Stok satu item di satu gudang sampai waktu tertentu (null = sekarang).
     * Logika baseline sama dengan SalesService::onHand.
     */
    public function stockAsOf(int $itemId, int $warehouseId, ?Carbon $until = null): float
    {
        $item = Item::query()->find($itemId);
        $hasSaldoAwal = StockMovement::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->where('tipe', 'SALDO_AWAL')
            ->exists();

        $baseline = (! $hasSaldoAwal && $item && (int) $item->warehouse_id === $warehouseId)
            ? (float) $item->stok_awal
            : 0.0;

        $q = StockMovement::query()->where('item_id', $itemId)->where('warehouse_id', $warehouseId);
        if ($until) {
            $q->where('tanggal', '<=', $until);
        }
        $net = (float) $q->selectRaw('COALESCE(SUM(qty_masuk), 0) - COALESCE(SUM(qty_keluar), 0) as s')->value('s');

        return round($baseline + $net, 4);
    }

    // ------------------------------------------------------------------ header

    private function resolveDate(string $tipe, mixed $value): Carbon
    {
        $d = $value ? Carbon::parse($value) : now();

        return $tipe === 'SALDO_AWAL' ? $d->copy()->startOfDay() : $d->copy()->setTimeFrom(now());
    }

    private function validateHeader(string $tipe, array $data, ?InventoryDocument $existing): void
    {
        if ($tipe === 'SALDO_AWAL') {
            $dup = InventoryDocument::query()
                ->where('tipe', 'SALDO_AWAL')
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
                ->exists();
            if ($dup) {
                $this->fail('tipe', 'Saldo awal sudah dibuat. Edit atau hapus saldo awal yang ada.');
            }

            return;
        }

        if (! Warehouse::query()->whereKey($data['warehouse_id'] ?? 0)->exists()) {
            $this->fail('warehouse_id', 'Gudang wajib dipilih.');
        }

        if ($tipe === 'TRANSFER') {
            $to = $data['warehouse_to_id'] ?? 0;
            if (! Warehouse::query()->whereKey($to)->exists()) {
                $this->fail('warehouse_to_id', 'Gudang tujuan wajib dipilih.');
            }
            if ((int) $to === (int) $data['warehouse_id']) {
                $this->fail('warehouse_to_id', 'Gudang tujuan harus berbeda dengan gudang asal.');
            }
        }
    }

    // ------------------------------------------------------------------ posting satu baris

    /** @return array<int,string> daftar kunci "item:gudang" yang terpengaruh */
    private function postLine(InventoryDocument $doc, array $row): array
    {
        $item = Item::query()->find($row['item_id'] ?? 0) ?? $this->fail('lines', 'Item tidak ditemukan.');
        if (in_array($item->tipe, ['jasa', 'non_inventory'], true)) {
            $this->fail('lines', "Item {$item->kode} bukan item persediaan.");
        }

        $whId = (int) ($doc->tipe === 'SALDO_AWAL' ? ($row['warehouse_id'] ?? 0) : $doc->warehouse_id);
        if (! Warehouse::query()->whereKey($whId)->exists()) {
            $this->fail('lines', "Gudang untuk item {$item->kode} tidak valid.");
        }

        $isOpname = $doc->tipe === 'OPNAME';
        $unitId = $isOpname ? (int) $item->base_unit_id : (int) ($row['unit_id'] ?? $item->base_unit_id);
        $qty = (float) ($isOpname ? ($row['fisik'] ?? -1) : ($row['qty'] ?? 0));

        if ($isOpname ? $qty < 0 : $qty <= 0) {
            $this->fail('lines', $isOpname ? "Stok fisik {$item->kode} tidak valid." : "Jumlah item {$item->kode} harus lebih dari 0.");
        }

        $qtyBase = $this->toBaseQty($item, $unitId, $qty);
        $harga = (isset($row['harga']) && $row['harga'] !== '')
            ? (float) $row['harga']
            : round((float) $item->harga_pokok * ($qty > 0 ? $qtyBase / $qty : 1), 2);

        $line = $doc->lines()->create([
            'item_id' => $item->id,
            'warehouse_id' => $whId,
            'unit_id' => $unitId ?: null,
            'qty' => $qty,
            'qty_base' => $qtyBase,
            'harga' => $harga,
            'total' => round($qty * $harga, 2),
            'keterangan' => $row['keterangan'] ?? null,
        ]);

        $selisih = null;
        $moveQty = $qtyBase;
        if ($isOpname) {
            $buku = $this->stockAsOf($item->id, $whId, $doc->tanggal->copy()->endOfDay());
            $selisih = round($qtyBase - $buku, 2);
            $line->update(['buku' => $buku, 'fisik' => $qtyBase, 'selisih' => $selisih]);
            $moveQty = abs($selisih);
        }

        $dir = $this->direction($doc->tipe, $selisih);
        $serials = (array) ($row['serials'] ?? []);
        $keys = [$this->key($item->id, $whId)];

        if ($dir === 'in') {
            $this->move($doc, $line, $item->id, $whId, $moveQty, 0, null);
            $this->applySerials($doc, $line, $item, 'in', $serials, $whId, null, $moveQty);
        } elseif ($dir === 'out') {
            $this->assertStock($item, $whId, $moveQty);
            $this->move($doc, $line, $item->id, $whId, 0, $moveQty, null);
            $this->applySerials($doc, $line, $item, 'out', $serials, $whId, null, $moveQty);
        } elseif ($dir === 'transfer') {
            $to = (int) $doc->warehouse_to_id;
            $this->assertStock($item, $whId, $moveQty);
            $this->move($doc, $line, $item->id, $whId, 0, $moveQty, $this->warehouseCode($to));
            $this->move($doc, $line, $item->id, $to, $moveQty, 0, $this->warehouseCode($whId));
            $this->applySerials($doc, $line, $item, 'transfer', $serials, $whId, $to, $moveQty);
            $keys[] = $this->key($item->id, $to);
        }

        if ($doc->tipe === 'SALDO_AWAL' && $harga > 0) {
            // harga pokok per satuan dasar
            $item->update(['harga_pokok' => $qtyBase > 0 ? round(($qty * $harga) / $qtyBase, 2) : $harga]);
        }

        return $keys;
    }

    private function direction(string $tipe, ?float $selisih): string
    {
        return match ($tipe) {
            'SALDO_AWAL', 'MASUK' => 'in',
            'KELUAR' => 'out',
            'TRANSFER' => 'transfer',
            'OPNAME' => ($selisih ?? 0) > 0 ? 'in' : (($selisih ?? 0) < 0 ? 'out' : 'none'),
            default => 'none',
        };
    }

    private function move(InventoryDocument $doc, InventoryDocumentLine $line, int $itemId, int $whId, float $in, float $out, ?string $relasi): void
    {
        if ($in <= 0 && $out <= 0) {
            return;
        }

        StockMovement::query()->create([
            'item_id' => $itemId,
            'warehouse_id' => $whId,
            'document_id' => $doc->id,
            'no_transaksi' => $doc->no_transaksi,
            'kantor' => $doc->kantor,
            'tanggal' => $doc->tanggal,
            'tipe' => $doc->tipe,
            'keterangan' => $line->keterangan ?: $doc->keterangan,
            'qty_masuk' => $in,
            'qty_keluar' => $out,
            'relasi_nama' => $relasi,
        ]);
    }

    private function assertStock(Item $item, int $whId, float $qty): void
    {
        $onHand = $this->sales->onHand($item->id, $whId);
        if ($onHand + 0.00001 < $qty) {
            $this->fail('lines', "Stok {$item->kode} tidak cukup (tersedia {$onHand}, diminta {$qty}).");
        }
    }

    // ------------------------------------------------------------------ serial

    private function applySerials(InventoryDocument $doc, InventoryDocumentLine $line, Item $item, string $dir, array $raw, int $whId, ?int $toId, float $qtyBase): void
    {
        if (! $item->is_serial) {
            return;
        }

        $serials = array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), $raw), fn ($s) => $s !== '')));
        if (count($serials) !== (int) round($qtyBase)) {
            $this->fail('lines', "Nomor serial item {$item->kode} harus unik dan berjumlah {$qtyBase}.");
        }

        foreach ($serials as $sn) {
            $line->serials()->create(['serial_number' => $sn]);
        }

        $existing = ItemSerial::query()->where('item_id', $item->id)->whereIn('serial_number', $serials)->get()->keyBy('serial_number');

        if ($dir === 'in') {
            foreach ($serials as $sn) {
                $row = $existing[$sn] ?? null;
                if ($row && $row->status === 'available') {
                    $this->fail('lines', "Serial {$sn} sudah terdaftar dan tersedia.");
                }
                if ($row) {
                    $row->update(['warehouse_id' => $whId, 'status' => 'available', 'notes' => $doc->no_transaksi]);
                } else {
                    ItemSerial::query()->create([
                        'item_id' => $item->id,
                        'warehouse_id' => $whId,
                        'serial_number' => $sn,
                        'status' => 'available',
                        'notes' => $doc->no_transaksi,
                    ]);
                }
            }

            return;
        }

        foreach ($serials as $sn) {
            $row = $existing[$sn] ?? null;
            if (! $row || $row->status !== 'available' || (int) $row->warehouse_id !== $whId) {
                $this->fail('lines', "Serial {$sn} tidak tersedia di gudang asal.");
            }
        }

        $q = ItemSerial::query()->where('item_id', $item->id)->whereIn('serial_number', $serials);
        if ($dir === 'out') {
            $q->update(['status' => self::SERIAL_OUT_STATUS, 'notes' => "Keluar {$doc->no_transaksi}"]);
        } else {
            $q->update(['warehouse_id' => $toId, 'notes' => "Transfer {$doc->no_transaksi}"]);
        }
    }

    private function reverseSerials(InventoryDocument $doc, InventoryDocumentLine $line, Item $item): void
    {
        $serials = $line->serials->pluck('serial_number')->all();
        if (! $serials) {
            return;
        }

        $dir = $this->direction($doc->tipe, $line->selisih !== null ? (float) $line->selisih : null);
        $q = fn () => ItemSerial::query()->where('item_id', $item->id)->whereIn('serial_number', $serials);

        if ($dir === 'in') {
            $n = $q()->where('status', 'available')->where('warehouse_id', $line->warehouse_id)->count();
            if ($n !== count($serials)) {
                $this->fail('lines', "Serial item {$item->kode} dari {$doc->no_transaksi} sudah terpakai.");
            }
            $q()->delete();
        } elseif ($dir === 'out') {
            $q()->update(['status' => 'available', 'warehouse_id' => $line->warehouse_id, 'notes' => null]);
        } elseif ($dir === 'transfer') {
            $n = $q()->where('status', 'available')->where('warehouse_id', $doc->warehouse_to_id)->count();
            if ($n !== count($serials)) {
                $this->fail('lines', "Serial item {$item->kode} dari {$doc->no_transaksi} sudah berpindah/terpakai.");
            }
            $q()->update(['warehouse_id' => $line->warehouse_id, 'notes' => null]);
        }
    }

    // ------------------------------------------------------------------ pembatalan efek dokumen

    /** @return array<int,string> kunci "item:gudang" yang terpengaruh */
    private function reverse(InventoryDocument $doc): array
    {
        $doc->load('lines.serials');

        $affected = StockMovement::query()
            ->where('document_id', $doc->id)
            ->get(['item_id', 'warehouse_id'])
            ->map(fn ($m) => $this->key((int) $m->item_id, (int) $m->warehouse_id))
            ->unique()->values()->all();

        foreach ($doc->lines as $line) {
            $item = Item::query()->find($line->item_id);
            if ($item && $item->is_serial) {
                $this->reverseSerials($doc, $line, $item);
            }
        }

        StockMovement::query()->where('document_id', $doc->id)->delete();
        InventoryLineSerial::query()->whereIn('line_id', $doc->lines->pluck('id'))->delete();
        $doc->lines()->delete();
        $doc->unsetRelation('lines');

        return $affected;
    }

    private function assertNoNegativeStock(array $keys): void
    {
        foreach (array_unique($keys) as $key) {
            [$itemId, $whId] = array_map('intval', explode(':', $key));
            if ($this->sales->onHand($itemId, $whId) < -0.00001) {
                $kode = Item::query()->whereKey($itemId)->value('kode');
                $gd = $this->warehouseCode($whId);
                $this->fail('lines', "Stok {$kode} di gudang {$gd} akan menjadi negatif.");
            }
        }
    }

    // ------------------------------------------------------------------ util

    private function key(int $itemId, int $whId): string
    {
        return "{$itemId}:{$whId}";
    }

    private function warehouseCode(int $id): ?string
    {
        return Warehouse::query()->whereKey($id)->value('kode');
    }

    private function toBaseQty(Item $item, int $unitId, float $qty): float
    {
        if ($unitId === (int) $item->base_unit_id) {
            return $qty;
        }

        $konversi = DB::table('item_units')->where('item_id', $item->id)->where('unit_id', $unitId)->value('konversi');
        if (! $konversi) {
            $this->fail('lines', "Satuan tidak terdaftar untuk item {$item->kode}.");
        }

        return round($qty * (float) $konversi, 2);
    }
}
