<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Penjualan per Wilayah Pelanggan (Laporan/16) dan versi Format Jenis Merek (Laporan/17).
 * Wilayah/Sub Wilayah diambil dari master pelanggan.
 */
class SaleRegionReport extends ReportDefinition
{
    public function __construct(private readonly bool $jenisMerek = false) {}

    public function key(): string { return $this->jenisMerek ? 'penjualan-wilayah-jenis-merek' : 'penjualan-wilayah'; }

    public function title(): string
    {
        return $this->jenisMerek ? 'Laporan Penjualan per Wilayah (Format Jenis Merek)' : 'Laporan Penjualan per Wilayah Pelanggan';
    }

    public function variants(): array
    {
        $s = $this->jenisMerek ? ' per Jenis Merek' : '';

        return [
            'rekap_wilayah' => "Laporan Penjualan Rekap per Wilayah{$s}",
            'detail_wilayah' => "Laporan Penjualan Detail per Wilayah{$s}",
            'rekap_sub' => "Laporan Penjualan Rekap per Sub Wilayah{$s}",
            'detail_sub' => "Laporan Penjualan Detail per Sub Wilayah{$s}",
        ];
    }

    public function fields(): array
    {
        return array_merge(self::periodeFields(), [
            ['name' => 'pelanggan_dari', 'label' => 'Pelanggan', 'type' => 'select', 'source' => 'customers', 'blank' => '(Semua)'],
            ['name' => 'pelanggan_sampai', 'label' => 's/d', 'type' => 'select', 'source' => 'customers', 'blank' => '(Semua)', 'hidden_label' => true],
            ['name' => 'sales', 'label' => 'Sales', 'type' => 'select', 'source' => 'salespeople_id', 'blank' => '(Semua)'],
            ['name' => 'wilayah', 'label' => 'Wilayah', 'type' => 'select', 'source' => 'regions', 'blank' => '(Semua)'],
            ['name' => 'subwilayah', 'label' => 'Sub Wil', 'type' => 'select', 'source' => 'subregions', 'blank' => '(Semua)'],
        ]);
    }

    private function base(array $f, bool $withLines): Builder
    {
        $q = DB::table('sales as d')
            ->join('customers as p', 'p.id', '=', 'd.customer_id')
            ->leftJoin('regions as r', 'r.id', '=', 'p.region_id')
            ->leftJoin('regions as sr', 'sr.id', '=', 'p.sub_region_id');
        $this->periode($q, 'd.tanggal', $f);
        $this->rentang($q, 'p.kode', $f['pelanggan_dari'] ?? null, $f['pelanggan_sampai'] ?? null);
        if (! empty($f['wilayah'])) {
            $q->where('p.region_id', (int) $f['wilayah']);
        }
        if (! empty($f['subwilayah'])) {
            $q->where('p.sub_region_id', (int) $f['subwilayah']);
        }
        if (! empty($f['sales'])) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('sale_salespeople as ss')->whereColumn('ss.sale_id', 'd.id')->where('ss.salesperson_id', (int) $f['sales']));
        }
        if ($withLines) {
            $q->join('sale_items as l', 'l.sale_id', '=', 'd.id')->join('items as i', 'i.id', '=', 'l.item_id')
                ->leftJoin('item_types as t', 't.id', '=', 'i.item_type_id')->leftJoin('brands as b', 'b.id', '=', 'i.brand_id');
        }

        return $q;
    }

    public function build(array $f, string $variant): ReportResult
    {
        $sub = str_ends_with($variant, 'sub');
        $detail = str_starts_with($variant, 'detail');
        $wil = DB::raw("COALESCE(r.nama, '(Tanpa Wilayah)') as wilayah");
        $subw = DB::raw("COALESCE(sr.nama, '(Tanpa Sub Wilayah)') as sub_wilayah");
        $title = fn ($r) => $sub ? "{$r['wilayah']}  /  {$r['sub_wilayah']}" : $r['wilayah'];
        $groupCols = $sub ? ['r.id', 'r.nama', 'sr.id', 'sr.nama'] : ['r.id', 'r.nama'];
        $order = $sub ? ['r.nama', 'sr.nama'] : ['r.nama'];

        if ($this->jenisMerek) {
            $q = $this->base($f, true);
            foreach ($order as $o) {
                $q->orderBy($o);
            }
            if ($detail) {
                $q->orderBy('i.kode')->groupBy(array_merge($groupCols, ['i.id', 'i.kode', 'i.nama', 't.nama', 'b.nama']));
                $rows = $q->get(array_filter([$wil, $sub ? $subw : null, 'i.kode', 'i.nama as nama', 't.nama as jenis', 'b.nama as merek',
                    DB::raw('SUM(l.qty_base) as qty'), DB::raw('SUM(l.subtotal) as nilai')]))->map(fn ($r) => $this->castRow($r))->all();
                $cols = [['key' => 'kode', 'label' => 'Kode Item', 'type' => 'text'], ['key' => 'nama', 'label' => 'Nama Item', 'type' => 'text'],
                    ['key' => 'jenis', 'label' => 'Jenis', 'type' => 'text'], ['key' => 'merek', 'label' => 'Merek', 'type' => 'text']];
            } else {
                $q->orderBy('t.nama')->orderBy('b.nama')->groupBy(array_merge($groupCols, ['t.id', 't.nama', 'b.id', 'b.nama']));
                $rows = $q->get(array_filter([$wil, $sub ? $subw : null, DB::raw("COALESCE(t.nama, '(Tanpa Jenis)') as jenis"), DB::raw("COALESCE(b.nama, '(Tanpa Merek)') as merek"),
                    DB::raw('SUM(l.qty_base) as qty'), DB::raw('SUM(l.subtotal) as nilai')]))->map(fn ($r) => $this->castRow($r))->all();
                $cols = [['key' => 'jenis', 'label' => 'Jenis', 'type' => 'text'], ['key' => 'merek', 'label' => 'Merek', 'type' => 'text']];
            }
            $cols[] = ['key' => 'qty', 'label' => 'Jumlah', 'type' => 'qty', 'sum' => true];
            $cols[] = ['key' => 'nilai', 'label' => 'Nilai Penjualan', 'type' => 'money', 'sum' => true];

            return ReportResult::table($cols, $rows, 'wilayah', $title);
        }

        $q = $this->base($f, false);
        foreach ($order as $o) {
            $q->orderBy($o);
        }
        if ($detail) {
            $rows = $q->orderBy('d.tanggal')->orderBy('d.no_transaksi')
                ->get(array_filter([$wil, $sub ? $subw : null, 'd.no_transaksi', 'd.tanggal', 'p.nama as pelanggan', 'd.subtotal', 'd.potongan', 'd.pajak_nominal', 'd.total']))
                ->map(fn ($r) => $this->castRow($r))->all();

            return ReportResult::table([
                ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'], ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
                ['key' => 'pelanggan', 'label' => 'Pelanggan', 'type' => 'text'],
                ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money', 'sum' => true], ['key' => 'potongan', 'label' => 'Potongan', 'type' => 'money', 'sum' => true],
                ['key' => 'pajak_nominal', 'label' => 'Pajak', 'type' => 'money', 'sum' => true], ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'sum' => true],
            ], $rows, 'wilayah', $title);
        }

        $q->groupBy($groupCols);
        $rows = $q->get(array_filter([$wil, $sub ? $subw : null, DB::raw('COUNT(*) as jumlah'), DB::raw('SUM(d.subtotal) as subtotal'),
            DB::raw('SUM(d.potongan) as potongan'), DB::raw('SUM(d.pajak_nominal) as pajak_nominal'), DB::raw('SUM(d.total) as total')]))
            ->map(fn ($r) => $this->castRow($r))->all();
        $cols = array_merge([['key' => 'wilayah', 'label' => 'Wilayah', 'type' => 'text']], $sub ? [['key' => 'sub_wilayah', 'label' => 'Sub Wilayah', 'type' => 'text']] : [], [
            ['key' => 'jumlah', 'label' => 'Jumlah Transaksi', 'type' => 'int', 'sum' => true],
            ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money', 'sum' => true], ['key' => 'potongan', 'label' => 'Potongan', 'type' => 'money', 'sum' => true],
            ['key' => 'pajak_nominal', 'label' => 'Pajak', 'type' => 'money', 'sum' => true], ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'sum' => true],
        ]);

        return ReportResult::table($cols, $rows);
    }
}
