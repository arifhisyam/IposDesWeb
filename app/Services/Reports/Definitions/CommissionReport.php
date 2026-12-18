<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportResult;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Laporan Komisi Sales (Laporan/18): komisi yang tersimpan pada tim sales tiap faktur penjualan. */
class CommissionReport extends ReportDefinition
{
    public function key(): string { return 'komisi-sales'; }
    public function title(): string { return 'Laporan Komisi Sales'; }

    public function variants(): array
    {
        return ['rekap' => 'Laporan Komisi Sales Rekap', 'detail' => 'Laporan Komisi Sales Detail'];
    }

    public function fields(): array
    {
        $f = array_merge(self::periodeFields(), [
            ['name' => 'sales', 'label' => 'Sales', 'type' => 'checks', 'source' => 'salespeople_id', 'default' => []],
        ]);
        foreach ([1, 2, 3, 4] as $i) { // kompatibilitas filter lama (tidak ditampilkan)
            $f[] = ['name' => "sales_{$i}", 'label' => "Sales {$i}", 'type' => 'hidden', 'default' => ''];
        }

        return $f;
    }

    private function base(array $f): Builder
    {
        $q = DB::table('sale_salespeople as ss')
            ->join('sales as d', 'd.id', '=', 'ss.sale_id')
            ->join('salespeople as sp', 'sp.id', '=', 'ss.salesperson_id')
            ->join('customers as p', 'p.id', '=', 'd.customer_id');
        $this->periode($q, 'd.tanggal', $f);
        $ids = array_merge(
            array_values(array_filter(array_map(fn ($i) => $f["sales_{$i}"] ?? null, [1, 2, 3, 4]))),
            array_values(array_filter((array) ($f['sales'] ?? []))),
        );
        if ($ids) {
            $q->whereIn('ss.salesperson_id', array_map('intval', $ids));
        }

        return $q;
    }

    public function build(array $f, string $variant): ReportResult
    {
        $q = $this->base($f);
        if ($variant === 'rekap') {
            $rows = $q->groupBy('sp.id', 'sp.kode', 'sp.nama')->orderBy('sp.nama')
                ->get(['sp.kode as sales_kode', 'sp.nama as sales_nama', DB::raw('COUNT(DISTINCT d.id) as jumlah'),
                    DB::raw('SUM(d.total * ss.porsi_persen / 100.0) as penjualan'), DB::raw('SUM(ss.komisi) as komisi')])
                ->map(fn ($r) => $this->castRow($r))->all();

            return ReportResult::table([
                ['key' => 'sales_kode', 'label' => 'Kode', 'type' => 'text'], ['key' => 'sales_nama', 'label' => 'Sales', 'type' => 'text'],
                ['key' => 'jumlah', 'label' => 'Jumlah Faktur', 'type' => 'int', 'sum' => true],
                ['key' => 'penjualan', 'label' => 'Penjualan (porsi)', 'type' => 'money', 'sum' => true],
                ['key' => 'komisi', 'label' => 'Komisi', 'type' => 'money', 'sum' => true],
            ], $rows);
        }

        $rows = $q->orderBy('sp.nama')->orderBy('d.tanggal')->orderBy('d.no_transaksi')
            ->get(['sp.nama as sales_nama', 'd.no_transaksi', 'd.tanggal', 'p.nama as pelanggan', 'ss.porsi_persen',
                DB::raw('d.total * ss.porsi_persen / 100.0 as penjualan'), 'ss.komisi'])
            ->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table([
            ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'], ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'pelanggan', 'label' => 'Pelanggan', 'type' => 'text'], ['key' => 'porsi_persen', 'label' => 'Porsi %', 'type' => 'pct'],
            ['key' => 'penjualan', 'label' => 'Penjualan (porsi)', 'type' => 'money', 'sum' => true], ['key' => 'komisi', 'label' => 'Komisi', 'type' => 'money', 'sum' => true],
        ], $rows, 'sales_nama');
    }
}
