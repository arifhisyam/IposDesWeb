<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/** Laporan Penjualan per Supplier (Laporan/Penjualan): penjualan back office + kasir dikelompokkan per supplier item. */
class SaleSupplierReport extends ReportDefinition
{
    public function key(): string { return 'penjualan-per-supplier'; }
    public function title(): string { return 'Laporan Penjualan per Supplier'; }
    public function permission(): string { return 'laporan.operasional'; }

    public function variants(): array
    {
        return ['detail' => 'Laporan Jual Per Supplier', 'global' => 'Laporan Jual Per Supplier Global'];
    }

    public function fields(): array
    {
        $f = self::periodeFields();
        $f[] = ['name' => 'supplier_dari', 'label' => 'Supplier', 'type' => 'select', 'source' => 'suppliers', 'blank' => '(Semua)'];
        $f[] = ['name' => 'supplier_sampai', 'label' => 's/d', 'type' => 'select', 'source' => 'suppliers', 'blank' => '(Semua)', 'hidden_label' => true];
        $f[] = ['name' => 'jenis', 'label' => 'Jenis', 'type' => 'select', 'source' => 'item_types', 'blank' => '(Semua)'];
        $f[] = self::tipeItemField();
        $f[] = ['name' => 'urut', 'label' => 'Urut Berdasar', 'type' => 'select', 'default' => 'jumlah',
            'options' => [['jumlah', 'Jumlah'], ['nilai', 'Nilai Penjualan'], ['kode', 'Kode'], ['nama', 'Nama']]];
        $f[] = ['name' => 'arah', 'label' => 'Arah', 'type' => 'select', 'default' => 'desc', 'options' => [['asc', 'Naik'], ['desc', 'Turun']]];

        return $f;
    }

    public function build(array $f, string $variant): ReportResult
    {
        $q = DB::table('sale_items as l')
            ->join('sales as d', 'd.id', '=', 'l.sale_id')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->leftJoin('suppliers as sup', 'sup.id', '=', 'i.supplier_id')
            ->leftJoin('units as bu', 'bu.id', '=', 'i.base_unit_id');

        $this->periode($q, 'd.tanggal', $f);
        $this->rentang($q, 'sup.kode', $f['supplier_dari'] ?? null, $f['supplier_sampai'] ?? null);
        if (! empty($f['jenis'])) {
            $q->where('i.item_type_id', (int) $f['jenis']);
        }
        $q->whereIn('i.tipe', ($f['tipe'] ?? []) ?: ['__none__']);

        $global = $variant === 'global';
        $dir = $this->urut($f['arah'] ?? 'desc');
        $supSel = [DB::raw("COALESCE(sup.kode, '-') as sup_kode"), DB::raw("COALESCE(sup.nama, '(Tanpa Supplier)') as sup_nama")];

        if ($global) {
            $q->groupBy('sup.id', 'sup.kode', 'sup.nama');
            $select = array_merge($supSel, [DB::raw('SUM(l.qty_base) as qty'), DB::raw('SUM(l.subtotal) as nilai')]);
            $cols = [['key' => 'sup_kode', 'label' => 'Kode Supplier', 'type' => 'text'], ['key' => 'sup_nama', 'label' => 'Nama Supplier', 'type' => 'text']];
            $order = ['kode' => 'sup.kode', 'nama' => 'sup.nama'];
        } else {
            $q->groupBy('sup.id', 'sup.kode', 'sup.nama', 'i.id', 'i.kode', 'i.nama', 'bu.kode');
            $select = array_merge($supSel, [DB::raw('i.kode as kode'), DB::raw('i.nama as nama'), DB::raw('bu.kode as satuan'),
                DB::raw('SUM(l.qty_base) as qty'), DB::raw('SUM(l.subtotal) as nilai')]);
            $cols = [['key' => 'kode', 'label' => 'Kode Item', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Item', 'type' => 'text'], ['key' => 'satuan', 'label' => 'Satuan', 'type' => 'text']];
            $order = ['kode' => 'i.kode', 'nama' => 'i.nama'];
            $q->orderByRaw("COALESCE(sup.nama, '(Tanpa Supplier)') asc");
        }

        match ($f['urut'] ?? 'jumlah') {
            'nilai' => $q->orderByRaw("SUM(l.subtotal) {$dir}"),
            'kode', 'nama' => $q->orderBy($order[$f['urut']], $dir),
            default => $q->orderByRaw("SUM(l.qty_base) {$dir}"),
        };

        $rows = $q->get($select)->map(function ($r) {
            $a = $this->castRow($r);
            $a['grp'] = $a['sup_kode'].' - '.$a['sup_nama'];

            return $a;
        })->all();
        $cols[] = ['key' => 'qty', 'label' => 'Jumlah', 'type' => 'qty', 'sum' => true];
        $cols[] = ['key' => 'nilai', 'label' => 'Nilai Penjualan', 'type' => 'money', 'sum' => true];

        return ReportResult::table($cols, $rows, $global ? null : 'grp');
    }
}
