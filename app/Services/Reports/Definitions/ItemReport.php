<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Laporan Data Item (Laporan/01): Harga Pokok, Harga Jual, Tanpa Harga, Bergambar, Lengkap. */
class ItemReport extends ReportDefinition
{
    public function key(): string { return 'data-item'; }
    public function title(): string { return 'Laporan Data Item'; }

    public function variants(): array
    {
        return [
            'harga_pokok' => 'Daftar Item Harga Pokok',
            'harga_jual' => 'Daftar Item Harga Jual',
            'tanpa_harga' => 'Daftar Item Tanpa Harga',
            'bergambar' => 'Daftar Item Bergambar',
            'lengkap' => 'Daftar Item Lengkap',
        ];
    }

    public function fields(): array
    {
        return [
            ['name' => 'item_dari', 'label' => 'Dari Item', 'type' => 'text'],
            ['name' => 'item_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true],
            ['name' => 'jenis', 'label' => 'Jenis', 'type' => 'select', 'source' => 'item_types', 'blank' => '(Semua)'],
            ['name' => 'merek', 'label' => 'Merek', 'type' => 'select', 'source' => 'brands', 'blank' => '(Semua)'],
            ['name' => 'supplier', 'label' => 'Supplier', 'type' => 'select', 'source' => 'suppliers', 'blank' => '(Semua)'],
            ['name' => 'gudang', 'label' => 'Gudang', 'type' => 'select', 'source' => 'warehouses', 'blank' => '(Semua)'],
            ['name' => 'urut', 'label' => 'Urut Berdasar', 'type' => 'select', 'default' => 'kode',
                'options' => [['kode', 'Kode Item'], ['nama', 'Nama Item'], ['stok', 'Stok'], ['harga_pokok', 'Harga Pokok'], ['harga_jual', 'Harga Jual']]],
            self::arahField(),
            ['name' => 'tampil_kosong', 'label' => 'Tampilkan jika stok kosong (0)', 'type' => 'check', 'default' => true],
        ];
    }

    public function build(array $f, string $variant): ReportResult
    {
        $q = DB::table('items as i')
            ->leftJoin('item_types as t', 't.id', '=', 'i.item_type_id')
            ->leftJoin('brands as b', 'b.id', '=', 'i.brand_id')
            ->leftJoin('suppliers as s', 's.id', '=', 'i.supplier_id')
            ->leftJoin('units as bu', 'bu.id', '=', 'i.base_unit_id');
        $this->rentang($q, 'i.kode', $f['item_dari'] ?? null, $f['item_sampai'] ?? null);
        if (! empty($f['jenis'])) {
            $q->where('i.item_type_id', (int) $f['jenis']);
        }
        if (! empty($f['merek'])) {
            $q->where('i.brand_id', (int) $f['merek']);
        }
        if (! empty($f['supplier'])) {
            $q->where('s.kode', $f['supplier']);
        }
        if ($variant === 'tanpa_harga') {
            $q->where('i.harga_jual_default', '<=', 0)
                ->whereNotExists(fn ($x) => $x->selectRaw('1')->from('item_prices as ip')->whereColumn('ip.item_id', 'i.id')->where('ip.harga_jual', '>', 0));
        }
        if ($variant === 'bergambar') {
            $q->whereNotNull('i.image_path')->where('i.image_path', '!=', '');
        }

        $gudang = ! empty($f['gudang']) ? (int) $f['gudang'] : null;
        $stock = $this->stockMap($gudang);

        $items = $q->get(['i.id', 'i.kode', 'i.barcode', 'i.nama', 'i.tipe', 'i.harga_pokok', 'i.harga_jual_default', 'i.stok_minimum', 'i.image_path',
            't.nama as jenis', 'b.nama as merek', 's.nama as supplier', 'bu.kode as satuan', 'i.is_active']);

        $rows = [];
        foreach ($items as $it) {
            $r = $this->castRow($it);
            $r['stok'] = round($stock[$it->id] ?? 0, 2);
            $r['nilai'] = round($r['stok'] * (float) $it->harga_pokok, 2);
            $r['harga_jual'] = (float) $it->harga_jual_default;
            if (empty($f['tampil_kosong']) && abs($r['stok']) < 0.00001) {
                continue;
            }
            $rows[] = $r;
        }

        $key = match ($f['urut'] ?? 'kode') {
            'nama' => 'nama', 'stok' => 'stok', 'harga_pokok' => 'harga_pokok', 'harga_jual' => 'harga_jual', default => 'kode',
        };
        usort($rows, fn ($a, $b) => is_string($a[$key]) ? strcasecmp($a[$key], $b[$key]) : $a[$key] <=> $b[$key]);
        if ($this->urut($f['arah'] ?? 'asc') === 'desc') {
            $rows = array_reverse($rows);
        }

        $base = [['key' => 'kode', 'label' => 'Kode Item', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Item', 'type' => 'text'], ['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text']];
        $cols = match ($variant) {
            'harga_pokok' => array_merge($base, [
                ['key' => 'stok', 'label' => 'Stok', 'type' => 'qty', 'sum' => true],
                ['key' => 'harga_pokok', 'label' => 'Harga Pokok', 'type' => 'money'],
                ['key' => 'nilai', 'label' => 'Nilai Persediaan', 'type' => 'money', 'sum' => true],
            ]),
            'harga_jual', 'tanpa_harga' => array_merge($base, [
                ['key' => 'stok', 'label' => 'Stok', 'type' => 'qty'],
                ['key' => 'harga_pokok', 'label' => 'Harga Pokok', 'type' => 'money'],
                ['key' => 'harga_jual', 'label' => 'Harga Jual', 'type' => 'money'],
            ]),
            'bergambar' => array_merge($base, [
                ['key' => 'stok', 'label' => 'Stok', 'type' => 'qty'],
                ['key' => 'harga_jual', 'label' => 'Harga Jual', 'type' => 'money'],
                ['key' => 'image_path', 'label' => 'Gambar', 'type' => 'text'],
            ]),
            default => [
                ['key' => 'kode', 'label' => 'Kode Item', 'type' => 'text'], ['key' => 'barcode', 'label' => 'Barcode', 'type' => 'text'],
                ['key' => 'nama', 'label' => 'Nama Item', 'type' => 'text'], ['key' => 'tipe', 'label' => 'Tipe', 'type' => 'text'],
                ['key' => 'jenis', 'label' => 'Jenis', 'type' => 'text'], ['key' => 'merek', 'label' => 'Merek', 'type' => 'text'],
                ['key' => 'supplier', 'label' => 'Supplier', 'type' => 'text'], ['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text'],
                ['key' => 'stok', 'label' => 'Stok', 'type' => 'qty', 'sum' => true], ['key' => 'stok_minimum', 'label' => 'Stok Min', 'type' => 'qty'],
                ['key' => 'harga_pokok', 'label' => 'Harga Pokok', 'type' => 'money'], ['key' => 'harga_jual', 'label' => 'Harga Jual', 'type' => 'money'],
                ['key' => 'nilai', 'label' => 'Nilai Persediaan', 'type' => 'money', 'sum' => true],
            ],
        };

        return ReportResult::table($cols, $rows);
    }

    /** Stok per item (opsional per gudang): stok awal implisit master + saldo pergerakan, dalam dua query agregat. */
    protected function stockMap(?int $gudang): array
    {
        $net = DB::table('stock_movements')
            ->when($gudang, fn ($q) => $q->where('warehouse_id', $gudang))
            ->groupBy('item_id')
            ->selectRaw('item_id, COALESCE(SUM(qty_masuk),0) - COALESCE(SUM(qty_keluar),0) as net')
            ->pluck('net', 'item_id');
        $hasSaldoAwal = DB::table('stock_movements as m')->join('items as i', fn ($j) => $j->on('i.id', '=', 'm.item_id')->on('i.warehouse_id', '=', 'm.warehouse_id'))
            ->where('m.tipe', 'SALDO_AWAL')->distinct()->pluck('m.item_id')->flip();
        $map = [];
        foreach (DB::table('items')->get(['id', 'warehouse_id', 'stok_awal']) as $i) {
            $baseline = 0.0;
            if ($i->warehouse_id && (float) $i->stok_awal != 0.0 && ! isset($hasSaldoAwal[$i->id]) && (! $gudang || (int) $i->warehouse_id === $gudang)) {
                $baseline = (float) $i->stok_awal;
            }
            $map[$i->id] = $baseline + (float) ($net[$i->id] ?? 0);
        }

        return $map;
    }
}
