<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\Supplier;

/** Export Item ke CSV (Excel) — Pengaturan/26-27. Format "ipos" memakai kolom yang sama dengan Import Item. */
class ExportService
{
    public const FORMATS = ['ipos' => 'iPos 4 / 5 (siap diimpor kembali)', 'ketoko' => 'Ketoko'];

    private const TIPE = ['barang' => 'Barang', 'rakitan' => 'Rakitan', 'non_inventory' => 'Non Inventory', 'jasa' => 'Jasa'];

    public const PRICES = ['satu' => 'Satu Harga', 'multi' => 'Multi Harga'];

    /** @return array{header:array<int,string>, rows:\Generator<int,array<int,mixed>>} */
    public function items(string $format, string $harga): array
    {
        $format = array_key_exists($format, self::FORMATS) ? $format : 'ipos';
        $levels = $harga === 'multi'
            ? ItemPrice::query()->where('mode', 'level')->whereNotNull('level_harga')->distinct()->orderBy('level_harga')->pluck('level_harga')->all()
            : [];

        $header = $format === 'ketoko'
            ? ['Kode', 'Barcode', 'Nama Barang', 'Satuan', 'Harga Beli', 'Harga Jual', 'Stok Minimum']
            : ['Kode Item', 'Barcode', 'Nama Item', 'Jenis', 'Merek', 'Satuan', 'Satuan Dasar', 'Konversi', 'Tipe', 'Menggunakan Serial', 'Harga Pokok', 'Harga Jual', 'Stok Minimum', 'Rak', 'Keterangan'];
        foreach ($levels as $l) {
            $header[] = "Harga {$l}";
        }

        $rows = function () use ($format, $levels) {
            $query = Item::query()->with(['itemType:id,nama', 'brand:id,nama', 'baseUnit:id,kode', 'unitConversions.unit:id,kode', 'prices'])->orderBy('kode');
            foreach ($query->lazyById(500) as $it) {
                // Satuan jual = satuan dengan flag default jual, jika tidak ada pakai satuan dasar.
                $sell = $it->unitConversions->firstWhere('is_default_jual', true);
                $unit = $sell?->unit?->kode ?? $it->baseUnit?->kode;
                $konv = $sell ? (float) $sell->konversi : 1;
                $row = $format === 'ketoko'
                    ? [$it->kode, $it->barcode, $it->nama, $unit, $it->harga_pokok, $it->harga_jual_default, $it->stok_minimum]
                    : [$it->kode, $it->barcode, $it->nama, $it->itemType?->nama, $it->brand?->nama, $unit, $it->baseUnit?->kode, $konv, self::TIPE[$it->tipe] ?? 'Barang',
                        $it->is_serial ? 'Ya' : 'Tidak', $it->harga_pokok, $it->harga_jual_default, $it->stok_minimum, $it->rak, $it->keterangan];
                foreach ($levels as $l) {
                    $row[] = $it->prices->where('mode', 'level')->firstWhere('level_harga', $l)?->harga_jual;
                }
                yield $row;
            }
        };

        return ['header' => $header, 'rows' => $rows()];
    }

    private const PARTNER_COLS = [
        'kode' => 'Kode', 'nama' => 'Nama', 'mata_uang' => 'Mata Uang', 'alamat' => 'Alamat', 'kota' => 'Kota', 'provinsi' => 'Provinsi',
        'negara' => 'Negara', 'kode_pos' => 'Kode Pos', 'telepon' => 'Telepon', 'fax' => 'Fax', 'kontak' => 'Kontak', 'email' => 'Email',
        'no_rek' => 'No Rekening', 'pemilik_rek' => 'Pemilik Rekening', 'bank' => 'Bank', 'npwp' => 'NPWP', 'jatuh_tempo_hari' => 'Jatuh Tempo (Hari)',
        'keterangan' => 'Keterangan',
    ];

    /** Export Data Supplier / Pelanggan ke CSV (kolom sama dengan template Import). */
    public function partners(string $jenis): array
    {
        $model = $jenis === 'supplier' ? Supplier::class : Customer::class;
        $cols = self::PARTNER_COLS;
        if ($jenis === 'pelanggan') {
            $cols['limit_piutang'] = 'Limit Piutang';
        }
        $rows = function () use ($model, $cols) {
            foreach ($model::query()->orderBy('kode')->lazyById(500) as $m) {
                yield array_map(fn ($c) => $m->{$c}, array_keys($cols));
            }
        };

        return ['header' => array_values($cols), 'rows' => $rows()];
    }
}
