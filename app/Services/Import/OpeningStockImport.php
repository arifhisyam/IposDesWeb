<?php

namespace App\Services\Import;

use App\Models\InventoryDocument;
use App\Models\Item;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;

/** Saldo Awal Item (stok + HPP awal per gudang): satu dokumen SALDO_AWAL, diposting lewat InventoryService. */
class OpeningStockImport extends ImportDefinition
{
    public function key(): string { return 'saldo_item'; }
    public function title(): string { return 'Saldo Awal Item'; }
    public function tableHints(): array { return ['saldo_item', 'stok_awal']; }

    public function columns(): array
    {
        return [
            'kode_item' => ['label' => 'Kode Item', 'required' => true, 'aliases' => ['kode', 'kode barang'], 'sample' => 'ITM-0001'],
            'kode_gudang' => ['label' => 'Kode Gudang', 'required' => true, 'aliases' => ['gudang'], 'sample' => 'GD01'],
            'jumlah' => ['label' => 'Jumlah', 'required' => true, 'aliases' => ['qty', 'stok'], 'sample' => '10'],
            'harga' => ['label' => 'Harga Pokok', 'required' => false, 'aliases' => ['hpp', 'harga pokok'], 'sample' => '15000'],
            'keterangan' => ['label' => 'Keterangan', 'required' => false, 'sample' => ''],
        ];
    }

    public function validate(array $rows, array $ctx = []): array
    {
        $items = Item::query()->get(['id', 'kode', 'tipe', 'is_serial'])->keyBy(fn ($i) => strtolower($i->kode));
        $whs = Warehouse::query()->pluck('id', 'kode')->mapWithKeys(fn ($id, $k) => [strtolower($k) => $id])->all();
        $exists = InventoryDocument::query()->where('tipe', 'SALDO_AWAL')->exists();

        $valid = $errors = [];
        $seen = [];
        foreach ($rows as $r) {
            $e = [];
            $exists && $e[] = 'Saldo awal item sudah dibuat. Edit atau hapus saldo awal yang ada';
            $kode = $this->norm($r['kode_item'] ?? '');
            $item = $items[$kode] ?? null;
            if ($kode === '') { $e[] = 'Kode Item wajib diisi'; }
            elseif (! $item) { $e[] = "{$r['kode_item']} tidak terdaftar"; }
            elseif (in_array($item->tipe, ['jasa', 'non_inventory'], true)) { $e[] = "{$item->kode} bukan item persediaan"; }
            elseif ($item->is_serial) { $e[] = "{$item->kode} item serial, isi lewat form Saldo Awal Item"; }
            $gk = $this->norm($r['kode_gudang'] ?? '');
            $wh = $whs[$gk] ?? null;
            if ($gk === '') { $e[] = 'Kode Gudang wajib diisi'; }
            elseif (! $wh) { $e[] = "Gudang {$r['kode_gudang']} tidak terdaftar"; }
            $jml = self::num($r['jumlah'] ?? null);
            ($jml === null || $jml <= 0) && $e[] = 'Jumlah harus lebih dari 0';
            $harga = null;
            if (trim((string) ($r['harga'] ?? '')) !== '') {
                $harga = self::num($r['harga']);
                ($harga === null || $harga < 0) && $e[] = 'Harga Pokok tidak valid';
            }
            if ($kode !== '' && $gk !== '') {
                isset($seen["$kode|$gk"]) && $e[] = 'Kombinasi item dan gudang ganda dalam file';
                $seen["$kode|$gk"] = true;
            }
            if ($e) {
                $errors[] = ['row' => $r['_row'], 'message' => implode('; ', $e)];

                continue;
            }
            $valid[] = ['_row' => $r['_row'], 'item_id' => $item->id, 'warehouse_id' => $wh, 'qty' => round($jml, 4),
                'harga' => $harga, 'keterangan' => trim((string) ($r['keterangan'] ?? '')) ?: null];
        }

        return ['valid' => $valid, 'errors' => $errors];
    }

    public function commit(array $valid, ?User $user = null): int
    {
        $lines = array_map(fn ($v) => array_filter(['item_id' => $v['item_id'], 'warehouse_id' => $v['warehouse_id'], 'qty' => $v['qty'],
            'harga' => $v['harga'], 'keterangan' => $v['keterangan']], fn ($x) => $x !== null), $valid);
        app(InventoryService::class)->save('SALDO_AWAL', ['tanggal' => now()->toDateString(), 'keterangan' => 'Saldo awal (impor)', 'lines' => $lines], $user);

        return count($valid);
    }
}
