<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Analisa Laba Jual: Laba per Item (Laporan/65) dan Laba per Penjualan (Laporan/66). Laba kotor, tidak termasuk retur dan pajak. */
class GrossProfitReport extends ReportDefinition
{
    public const ITEM = 'item';
    public const PENJUALAN = 'penjualan';

    public function __construct(public readonly string $mode) {}

    public function key(): string { return $this->mode === self::ITEM ? 'laba-per-item' : 'laba-per-penjualan'; }
    public function title(): string { return $this->mode === self::ITEM ? 'Analisa Laba Per Item' : 'Laporan Laba Per Penjualan'; }
    public function permission(): string { return 'laporan.keuangan'; }
    public function variants(): array { return [$this->mode === self::ITEM ? 'item' : 'rekap' => $this->mode === self::ITEM ? 'Analisa Laba Per Item' : 'Laporan Laba Kotor Jual Rekap']; }

    public function fields(): array
    {
        $f = array_merge(self::periodeFields(), [
            ['name' => 'no_dari', 'label' => 'No Transaksi', 'type' => 'text'],
            ['name' => 'no_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true],
        ]);
        if ($this->mode === self::ITEM) {
            return array_merge($f, [['name' => 'item_dari', 'label' => 'Kode Item', 'type' => 'text'], ['name' => 'item_sampai', 'label' => 's/d', 'type' => 'text', 'hidden_label' => true]]);
        }

        return array_merge($f, [
            ['name' => 'pihak_dari', 'label' => 'Pelanggan', 'type' => 'select', 'source' => 'customers', 'blank' => '(Semua)'],
            ['name' => 'pihak_sampai', 'label' => 's/d', 'type' => 'select', 'source' => 'customers', 'blank' => '(Semua)', 'hidden_label' => true],
            ['name' => 'sales_dari', 'label' => 'Sales 1', 'type' => 'select', 'source' => 'salespeople', 'blank' => '(Semua)'],
            ['name' => 'sales_sampai', 'label' => 's/d', 'type' => 'select', 'source' => 'salespeople', 'blank' => '(Semua)', 'hidden_label' => true],
            ['name' => 'wilayah', 'label' => 'Wilayah', 'type' => 'select', 'source' => 'regions', 'blank' => '(Semua)'],
            ['name' => 'subwilayah', 'label' => 'Sub Wil', 'type' => 'select', 'source' => 'subregions', 'blank' => '(Semua)'],
            ['name' => 'gudang', 'label' => 'Gudang', 'type' => 'select', 'source' => 'warehouses', 'blank' => '(Semua)'],
            ['name' => 'user', 'label' => 'User', 'type' => 'select', 'source' => 'users', 'blank' => '(Semua)'],
            ['name' => 'modul', 'label' => 'Modul', 'type' => 'select', 'default' => 'semua',
                'options' => [['semua', 'Semua'], ['BACKOFFICE', 'Penjualan (Back Office)'], ['KASIR', 'Kasir']]],
            ['name' => 'info', 'label' => '', 'type' => 'info', 'text' => 'Laporan ini hanya untuk laba kotor pada penjualan tidak termasuk retur. Laporan tidak harus sama dengan laporan Laba/Rugi pada akuntansi karena kemungkinan ada pengaruh pada jurnal. Anda perlu analisa kembali pada Buku Besar.'],
        ]);
    }

    private function sales(array $f): Builder
    {
        $q = DB::table('sales as d')->join('customers as p', 'p.id', '=', 'd.customer_id');
        $this->periode($q, 'd.tanggal', $f);
        $this->rentang($q, 'd.no_transaksi', $f['no_dari'] ?? null, $f['no_sampai'] ?? null);

        return $q;
    }

    public function build(array $f, string $variant): ReportResult
    {
        return $this->mode === self::ITEM ? $this->perItem($f) : $this->perSale($f);
    }

    private function perItem(array $f): ReportResult
    {
        $q = $this->sales($f)->join('sale_items as x', 'x.sale_id', '=', 'd.id')->join('items as i', 'i.id', '=', 'x.item_id');
        $this->rentang($q, 'i.kode', $f['item_dari'] ?? null, $f['item_sampai'] ?? null);
        $rows = $q->orderBy('d.tanggal')->orderBy('d.no_transaksi')->orderBy('x.id')
            ->get(['d.no_transaksi', 'd.tanggal', 'i.kode as item_kode', 'i.nama as item_nama', 'x.subtotal as total',
                DB::raw('COALESCE(x.hpp_total, x.harga_pokok_saat_jual * x.qty_base) as pokok')])
            ->map(function ($r) {
                $a = $this->castRow($r);
                $a['laba'] = round($a['total'] - $a['pokok'], 2);
                $a['persen'] = $a['total'] != 0 ? round($a['laba'] / $a['total'] * 100, 2) : 0.0;

                return $a;
            })->all();

        $res = ReportResult::table([
            ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'], ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'item_kode', 'label' => 'Kode Item', 'type' => 'text'], ['key' => 'item_nama', 'label' => 'Nama Item', 'type' => 'text'],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'sum' => true], ['key' => 'pokok', 'label' => 'Pokok', 'type' => 'money', 'sum' => true],
            ['key' => 'laba', 'label' => 'Laba Kotor', 'type' => 'money', 'sum' => true], ['key' => 'persen', 'label' => 'Proc. Laba (%)', 'type' => 'pct'],
        ], $rows);
        if ($res->grand && $res->grand['total'] != 0) {
            $res->grand['persen'] = round($res->grand['laba'] / $res->grand['total'] * 100, 2);
        }

        return $res;
    }

    private function perSale(array $f): ReportResult
    {
        $q = $this->sales($f)->leftJoin('warehouses as w', 'w.id', '=', 'd.warehouse_id')
            ->leftJoin('sale_salespeople as s1', fn ($j) => $j->on('s1.sale_id', '=', 'd.id')->where('s1.urutan', 1))
            ->leftJoin('salespeople as sp', 'sp.id', '=', 's1.salesperson_id');
        $this->rentang($q, 'p.kode', $f['pihak_dari'] ?? null, $f['pihak_sampai'] ?? null);
        $this->rentang($q, 'sp.kode', $f['sales_dari'] ?? null, $f['sales_sampai'] ?? null);
        foreach (['wilayah' => 'p.region_id', 'subwilayah' => 'p.sub_region_id', 'gudang' => 'd.warehouse_id', 'user' => 'd.created_by'] as $name => $col) {
            if (($f[$name] ?? '') !== '') {
                $q->where($col, (int) $f[$name]);
            }
        }
        if (($f['modul'] ?? 'semua') !== 'semua') {
            $q->where('d.channel', $f['modul']);
        }

        $rows = $q->orderBy('d.tanggal')->orderBy('d.no_transaksi')
            ->get(['d.no_transaksi', 'd.tanggal', 'p.nama as pelanggan', 'sp.nama as sales', 'w.kode as gudang',
                DB::raw('(d.total - d.pajak_nominal - d.biaya_lain) as penjualan'), 'd.total_hpp as pokok'])
            ->map(function ($r) {
                $a = $this->castRow($r);
                $a['laba'] = round($a['penjualan'] - $a['pokok'], 2);
                $a['persen'] = $a['penjualan'] != 0 ? round($a['laba'] / $a['penjualan'] * 100, 2) : 0.0;

                return $a;
            })->all();

        $res = ReportResult::table([
            ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'], ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'pelanggan', 'label' => 'Pelanggan', 'type' => 'text'], ['key' => 'sales', 'label' => 'Sales 1', 'type' => 'text'], ['key' => 'gudang', 'label' => 'Gudang', 'type' => 'text'],
            ['key' => 'penjualan', 'label' => 'Penjualan', 'type' => 'money', 'sum' => true], ['key' => 'pokok', 'label' => 'Pokok', 'type' => 'money', 'sum' => true],
            ['key' => 'laba', 'label' => 'Laba Kotor', 'type' => 'money', 'sum' => true], ['key' => 'persen', 'label' => 'Proc. Laba (%)', 'type' => 'pct'],
        ], $rows);
        if ($res->grand && $res->grand['penjualan'] != 0) {
            $res->grand['persen'] = round($res->grand['laba'] / $res->grand['penjualan'] * 100, 2);
        }

        return $res;
    }
}
