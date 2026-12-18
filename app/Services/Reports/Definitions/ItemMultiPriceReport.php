<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Laporan Data Item Multi Harga (Laporan/02): tipe harga jual Satu Harga, Satuan, Jumlah, Level Harga. */
class ItemMultiPriceReport extends ReportDefinition
{
    public function key(): string { return 'data-item-multi-harga'; }
    public function title(): string { return 'Laporan Data Item Multi Harga'; }

    public function variants(): array
    {
        return ['single' => 'Satu Harga', 'unit' => 'Satuan', 'qty' => 'Jumlah', 'level' => 'Level Harga'];
    }

    public function fields(): array
    {
        return [
            ['name' => 'item_dari', 'label' => 'Dari Item', 'type' => 'text'],
            ['name' => 'item_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true],
            ['name' => 'jenis', 'label' => 'Jenis', 'type' => 'select', 'source' => 'item_types', 'blank' => '(Semua)'],
            ['name' => 'gudang', 'label' => 'Gudang', 'type' => 'select', 'source' => 'warehouses', 'blank' => '(Semua)'],
            ['name' => 'stok_kosong', 'label' => 'Tampilkan jika stok kosong', 'type' => 'check', 'default' => true],
            ['name' => 'supplier', 'label' => 'Supplier', 'type' => 'select', 'source' => 'suppliers', 'blank' => '(Semua)'],
            ['name' => 'urut', 'label' => 'Urut Berdasar', 'type' => 'select', 'default' => 'kode', 'options' => [['kode', 'Kode Item'], ['nama', 'Nama Item']]],
            self::arahField(),
        ];
    }

    public function build(array $f, string $variant): ReportResult
    {
        $q = DB::table('items as i')
            ->leftJoin('suppliers as s', 's.id', '=', 'i.supplier_id')
            ->leftJoin('units as bu', 'bu.id', '=', 'i.base_unit_id')
            ->where('i.price_mode', $variant);
        $this->rentang($q, 'i.kode', $f['item_dari'] ?? null, $f['item_sampai'] ?? null);
        if (! empty($f['jenis'])) {
            $q->where('i.item_type_id', (int) $f['jenis']);
        }
        if (! empty($f['gudang'])) {
            $q->where('i.warehouse_id', (int) $f['gudang']);
        }
        if (isset($f['stok_kosong']) && ! filter_var($f['stok_kosong'], FILTER_VALIDATE_BOOLEAN)) {
            $stok = app(\App\Services\StockMovementService::class);
            $ada = \App\Models\Item::query()->pluck('id')->filter(fn ($id) => $stok->itemStock((int) $id) > 0)->all();
            $q->whereIn('i.id', $ada);
        }
        if (! empty($f['supplier'])) {
            $q->where('s.kode', $f['supplier']);
        }
        $col = ($f['urut'] ?? 'kode') === 'nama' ? 'i.nama' : 'i.kode';
        $dir = $this->urut($f['arah'] ?? 'asc');

        if ($variant === 'single') {
            $rows = $q->orderBy($col, $dir)->get(['i.kode', 'i.nama', 'bu.kode as satuan', 'i.harga_pokok', 'i.margin_persen', 'i.harga_jual_default as harga_jual'])
                ->map(fn ($r) => $this->castRow($r))->all();

            return ReportResult::table([
                ['key' => 'kode', 'label' => 'Kode Item', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Item', 'type' => 'text'],
                ['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text'], ['key' => 'harga_pokok', 'label' => 'Harga Pokok', 'type' => 'money'],
                ['key' => 'margin_persen', 'label' => 'Margin %', 'type' => 'pct'], ['key' => 'harga_jual', 'label' => 'Harga Jual', 'type' => 'money'],
            ], $rows);
        }

        $q->join('item_prices as p', 'p.item_id', '=', 'i.id')
            ->leftJoin('units as pu', 'pu.id', '=', 'p.unit_id')
            ->leftJoin('customer_groups as g', 'g.id', '=', 'p.customer_group_id')
            ->orderBy($col, $dir)->orderBy('p.min_qty')->orderBy('p.id');
        $rows = $q->get(['i.kode', 'i.nama', 'pu.kode as satuan', 'p.min_qty', 'p.max_qty', 'g.nama as grup', 'p.level_harga', 'p.margin_persen', 'p.harga_jual'])
            ->map(fn ($r) => $this->castRow($r))->all();
        $head = [['key' => 'kode', 'label' => 'Kode Item', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Item', 'type' => 'text']];
        $cols = match ($variant) {
            'unit' => array_merge($head, [['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text'], ['key' => 'harga_jual', 'label' => 'Harga Jual', 'type' => 'money']]),
            'qty' => array_merge($head, [['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text'], ['key' => 'min_qty', 'label' => 'Qty Dari', 'type' => 'qty'],
                ['key' => 'max_qty', 'label' => 'Qty Sampai', 'type' => 'qty'], ['key' => 'harga_jual', 'label' => 'Harga Jual', 'type' => 'money']]),
            default => array_merge($head, [['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text'], ['key' => 'grup', 'label' => 'Grup Pelanggan', 'type' => 'text'],
                ['key' => 'level_harga', 'label' => 'Level', 'type' => 'text'], ['key' => 'harga_jual', 'label' => 'Harga Jual', 'type' => 'money']]),
        };

        return ReportResult::table($cols, $rows);
    }
}
