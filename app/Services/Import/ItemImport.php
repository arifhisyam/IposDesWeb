<?php

namespace App\Services\Import;

use App\Models\Brand;
use App\Models\Item;
use App\Models\ItemType;
use App\Models\ItemUnit;
use App\Models\Unit;
use App\Models\User;

/** Import Item (Pengaturan/24): satu baris = satu item. Kode item tidak boleh kembar. */
class ItemImport extends ImportDefinition
{
    public function key(): string { return 'item'; }
    public function title(): string { return 'Data Item'; }
    public function tableHints(): array { return ['item', 'barang']; }

    private const TIPE = [
        'barang' => 'barang', 'inv' => 'barang', 'rakitan' => 'rakitan', 'asm' => 'rakitan',
        'non inventory' => 'non_inventory', 'non-inv' => 'non_inventory', 'noninv' => 'non_inventory', 'non_inventory' => 'non_inventory',
        'jasa' => 'jasa', 'srv' => 'jasa',
    ];

    public function columns(): array
    {
        return [
            'kode' => ['label' => 'Kode Item', 'required' => true, 'aliases' => ['kode barang'], 'sample' => 'ITM-0001'],
            'barcode' => ['label' => 'Barcode', 'required' => false, 'sample' => '8999999000011'],
            'nama' => ['label' => 'Nama Item', 'required' => true, 'aliases' => ['nama barang'], 'sample' => 'Kopi Bubuk 200g'],
            'jenis' => ['label' => 'Jenis', 'required' => true, 'sample' => 'Makanan'],
            'merek' => ['label' => 'Merek', 'required' => false, 'sample' => ''],
            'satuan' => ['label' => 'Satuan', 'required' => true, 'sample' => 'DUS'],
            'satuan_dasar' => ['label' => 'Satuan Dasar', 'required' => true, 'sample' => 'PCS'],
            'konversi' => ['label' => 'Konversi', 'required' => true, 'sample' => '12'],
            'tipe' => ['label' => 'Tipe', 'required' => true, 'sample' => 'Barang'],
            'serial' => ['label' => 'Menggunakan Serial', 'required' => true, 'aliases' => ['serial'], 'sample' => 'Tidak'],
            'harga_pokok' => ['label' => 'Harga Pokok', 'required' => false, 'aliases' => ['harga beli'], 'sample' => '15000'],
            'harga_jual' => ['label' => 'Harga Jual', 'required' => false, 'sample' => '18000'],
            'stok_minimum' => ['label' => 'Stok Minimum', 'required' => false, 'sample' => '5'],
            'rak' => ['label' => 'Rak', 'required' => false, 'sample' => 'A1'],
            'keterangan' => ['label' => 'Keterangan', 'required' => false, 'sample' => ''],
        ];
    }

    public function validate(array $rows, array $ctx = []): array
    {
        $units = Unit::query()->pluck('id', 'kode')->mapWithKeys(fn ($id, $k) => [strtolower($k) => $id])->all();
        $types = [];
        foreach (ItemType::query()->get(['id', 'kode', 'nama']) as $t) {
            $types[strtolower($t->kode)] = $t->id;
            $types[strtolower($t->nama)] = $t->id;
        }
        $brands = [];
        foreach (Brand::query()->get(['id', 'kode', 'nama']) as $b) {
            $brands[strtolower($b->kode)] = $b->id;
            $brands[strtolower($b->nama)] = $b->id;
        }
        $existing = Item::query()->pluck('kode')->map(fn ($k) => strtolower($k))->flip()->all();
        $barcodes = Item::query()->whereNotNull('barcode')->pluck('barcode')->flip()->all();

        $valid = $errors = [];
        $seen = $seenBarcode = [];
        foreach ($rows as $r) {
            $n = $r['_row'];
            $e = [];
            foreach ($this->columns() as $k => $c) {
                if ($c['required'] && trim((string) ($r[$k] ?? '')) === '') {
                    $e[] = "{$c['label']} wajib diisi";
                }
            }
            $kode = trim((string) ($r['kode'] ?? ''));
            if ($kode !== '') {
                if (mb_strlen($kode) > 60) { $e[] = 'Kode Item maksimal 60 karakter'; }
                if (isset($existing[strtolower($kode)])) { $e[] = "Kode Item {$kode} sudah terdaftar"; }
                if (isset($seen[strtolower($kode)])) { $e[] = "Kode Item {$kode} kembar dengan baris {$seen[strtolower($kode)]}"; }
                $seen[strtolower($kode)] = $n;
            }
            $barcode = trim((string) ($r['barcode'] ?? ''));
            if ($barcode !== '' && (isset($barcodes[$barcode]) || isset($seenBarcode[$barcode]))) {
                $e[] = "Barcode {$barcode} sudah dipakai";
            }
            $seenBarcode[$barcode] = true;

            $jenis = $types[$this->norm($r['jenis'] ?? '')] ?? null;
            if (trim((string) ($r['jenis'] ?? '')) !== '' && ! $jenis) { $e[] = "Jenis '{$r['jenis']}' tidak terdaftar"; }
            $merek = null;
            if (trim((string) ($r['merek'] ?? '')) !== '') {
                $merek = $brands[$this->norm($r['merek'])] ?? null;
                $merek || $e[] = "Merek '{$r['merek']}' tidak terdaftar";
            }
            $satuan = $units[$this->norm($r['satuan'] ?? '')] ?? null;
            $dasar = $units[$this->norm($r['satuan_dasar'] ?? '')] ?? null;
            if (trim((string) ($r['satuan'] ?? '')) !== '' && ! $satuan) { $e[] = "Satuan '{$r['satuan']}' tidak terdaftar"; }
            if (trim((string) ($r['satuan_dasar'] ?? '')) !== '' && ! $dasar) { $e[] = "Satuan Dasar '{$r['satuan_dasar']}' tidak terdaftar"; }
            $konv = self::num($r['konversi'] ?? null);
            if (trim((string) ($r['konversi'] ?? '')) !== '') {
                if ($konv === null || $konv <= 0) { $e[] = 'Konversi harus berupa angka lebih dari 0'; }
                elseif ($satuan && $dasar && $satuan === $dasar && abs($konv - 1) > 0.00001) { $e[] = 'Konversi harus 1 bila Satuan sama dengan Satuan Dasar'; }
            }
            $tipe = self::TIPE[$this->norm($r['tipe'] ?? '')] ?? null;
            if (trim((string) ($r['tipe'] ?? '')) !== '' && ! $tipe) { $e[] = "Tipe '{$r['tipe']}' tidak dikenal (Barang, Rakitan, Non Inventory, Jasa)"; }
            $serial = self::bool($r['serial'] ?? null);
            if (trim((string) ($r['serial'] ?? '')) !== '' && $serial === null) { $e[] = "Menggunakan Serial harus Ya atau Tidak"; }
            if ($serial && $tipe && $tipe !== 'barang') { $e[] = 'Serial hanya untuk item bertipe Barang'; }

            $money = [];
            foreach (['harga_pokok', 'harga_jual', 'stok_minimum'] as $f) {
                $v = self::num($r[$f] ?? null);
                if (trim((string) ($r[$f] ?? '')) !== '' && ($v === null || $v < 0)) { $e[] = $this->columns()[$f]['label'].' harus angka tidak negatif'; }
                $money[$f] = $v ?? 0.0;
            }

            if ($e) {
                $errors[] = ['row' => $n, 'message' => implode('; ', $e)];

                continue;
            }
            $valid[] = ['_row' => $n, 'kode' => $kode, 'barcode' => $barcode ?: null, 'nama' => trim($r['nama']), 'item_type_id' => $jenis, 'brand_id' => $merek,
                'unit_id' => $satuan, 'base_unit_id' => $dasar, 'konversi' => $konv, 'tipe' => $tipe, 'serial' => (bool) $serial,
                'rak' => trim((string) ($r['rak'] ?? '')) ?: null, 'keterangan' => trim((string) ($r['keterangan'] ?? '')) ?: null] + $money;
        }

        return ['valid' => $valid, 'errors' => $errors];
    }

    public function commit(array $valid, ?User $user = null): int
    {
        foreach ($valid as $v) {
            $item = Item::query()->create([
                'kode' => $v['kode'], 'barcode' => $v['barcode'], 'nama' => $v['nama'], 'tipe' => $v['tipe'],
                'item_type_id' => $v['item_type_id'], 'brand_id' => $v['brand_id'], 'base_unit_id' => $v['base_unit_id'],
                'rak' => $v['rak'], 'keterangan' => $v['keterangan'], 'is_serial' => $v['serial'],
                'stok_minimum' => $v['stok_minimum'], 'harga_pokok' => $v['harga_pokok'], 'harga_jual_default' => $v['harga_jual'],
                'price_mode' => 'single', 'is_active' => true,
            ]);
            $sameUnit = $v['unit_id'] === $v['base_unit_id'];
            ItemUnit::query()->create(['item_id' => $item->id, 'unit_id' => $v['base_unit_id'], 'konversi' => 1, 'barcode' => $v['barcode'],
                'harga_pokok' => $v['harga_pokok'], 'is_default_beli' => $sameUnit, 'is_default_jual' => $sameUnit]);
            if (! $sameUnit) {
                ItemUnit::query()->create(['item_id' => $item->id, 'unit_id' => $v['unit_id'], 'konversi' => $v['konversi'],
                    'harga_pokok' => round($v['harga_pokok'] * $v['konversi'], 2), 'is_default_beli' => true, 'is_default_jual' => true]);
            }
        }

        return count($valid);
    }
}
