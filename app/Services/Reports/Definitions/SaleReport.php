<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\ReportResult;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SaleReport extends DocumentReport
{
    protected string $table = 'sales';
    protected string $itemTable = 'sale_items';
    protected string $fk = 'sale_id';
    protected string $partyTable = 'customers';
    protected string $partyFk = 'customer_id';
    protected string $partyLabel = 'Pelanggan';
    protected string $partySource = 'customers';
    protected bool $hasSales = true;

    /** Porsi sales; faktur tanpa sales dihitung 100% pada "(Tanpa Sales)". */
    private const PORSI = 'COALESCE(ssp.porsi_persen, 100) / 100.0';

    public function key(): string { return 'penjualan'; }
    public function title(): string { return 'Laporan Penjualan'; }
    public function variants(): array
    {
        return [
            'rekap' => 'Laporan Penjualan Rekap',
            'detail' => 'Laporan Penjualan Detail',
            'harian' => 'Laporan Penjualan Harian',
            'pelanggan_detail' => 'Laporan Jual Per Pelanggan Detail',
            'pelanggan_rekap' => 'Laporan Jual Per Pelanggan Rekap',
            'sales_detail' => 'Laporan Jual Per Sales Detail',
            'sales_rekap' => 'Laporan Jual Per Sales Rekap',
            'sales_pelanggan' => 'Laporan Jual Per Sales Per Pelanggan',
        ];
    }

    protected function extraFields(): array
    {
        return [
            ['name' => 'pajak', 'label' => 'Pajak', 'type' => 'check', 'text' => 'Hanya Tampil yang kena Pajak'],
            ['name' => 'modul', 'label' => 'Modul', 'type' => 'select', 'default' => 'semua',
                'options' => [['semua', 'Semua'], ['BACKOFFICE', 'Penjualan (Back Office)'], ['KASIR', 'Kasir']]],
        ];
    }

    protected function extraFilter(Builder $q, array $f): void
    {
        if (! empty($f['pajak'])) {
            $q->where('d.pajak_nominal', '>', 0);
        }
        if (($f['modul'] ?? 'semua') !== 'semua') {
            $q->where('d.channel', $f['modul']);
        }
    }

    public function build(array $f, string $variant): ReportResult
    {
        return match ($variant) {
            'pelanggan_detail' => $this->perPelangganDetail($f),
            'pelanggan_rekap' => $this->perPelangganRekap($f),
            'sales_detail' => $this->perSalesDetail($f),
            'sales_rekap' => $this->perSalesRekap($f),
            'sales_pelanggan' => $this->perSalesPelanggan($f),
            default => parent::build($f, $variant),
        };
    }

    private function docCols(): array
    {
        return [
            ['key' => 'no_transaksi', 'label' => 'No Transaksi', 'type' => 'text'],
            ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'],
            ['key' => 'gudang', 'label' => 'Gudang', 'type' => 'text'],
            ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money', 'sum' => true],
            ['key' => 'potongan', 'label' => 'Potongan', 'type' => 'money', 'sum' => true],
            ['key' => 'pajak_nominal', 'label' => 'Pajak', 'type' => 'money', 'sum' => true],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'sum' => true],
        ];
    }

    private function sumCols(string $labelKey, string $label, bool $withKode = true): array
    {
        return array_merge($withKode ? [['key' => $labelKey === 'pihak_nama' ? 'pihak_kode' : 'sales_kode', 'label' => 'Kode', 'type' => 'text']] : [], [
            ['key' => $labelKey, 'label' => $label, 'type' => 'text'],
            ['key' => 'jumlah', 'label' => 'Jumlah Transaksi', 'type' => 'int', 'sum' => true],
            ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money', 'sum' => true],
            ['key' => 'potongan', 'label' => 'Potongan', 'type' => 'money', 'sum' => true],
            ['key' => 'pajak_nominal', 'label' => 'Pajak', 'type' => 'money', 'sum' => true],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'sum' => true],
        ]);
    }

    private function perPelangganDetail(array $f): ReportResult
    {
        $rows = $this->docs($f)->orderBy('p.nama')->orderBy('d.tanggal')->orderBy('d.no_transaksi')
            ->get(['d.no_transaksi', 'd.tanggal', 'p.kode as pihak_kode', 'p.nama as pihak_nama', 'w.kode as gudang', 'd.subtotal', 'd.potongan', 'd.pajak_nominal', 'd.total'])
            ->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table($this->docCols(), $rows, 'pihak_nama', fn ($r) => "{$r['pihak_kode']}  |  {$r['pihak_nama']}");
    }

    private function perPelangganRekap(array $f): ReportResult
    {
        $rows = $this->docs($f)->groupBy('p.id', 'p.kode', 'p.nama')->orderBy('p.nama')
            ->get(['p.kode as pihak_kode', 'p.nama as pihak_nama', DB::raw('COUNT(*) as jumlah'),
                DB::raw('SUM(d.subtotal) as subtotal'), DB::raw('SUM(d.potongan) as potongan'),
                DB::raw('SUM(d.pajak_nominal) as pajak_nominal'), DB::raw('SUM(d.total) as total')])
            ->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table($this->sumCols('pihak_nama', 'Pelanggan'), $rows);
    }

    private function salesQuery(array $f): Builder
    {
        return $this->docs($f)
            ->leftJoin('sale_salespeople as ssp', 'ssp.sale_id', '=', 'd.id')
            ->leftJoin('salespeople as sp', 'sp.id', '=', 'ssp.salesperson_id');
    }

    private function perSalesDetail(array $f): ReportResult
    {
        $p = self::PORSI;
        $rows = $this->salesQuery($f)->orderBy('sp.nama')->orderBy('d.tanggal')->orderBy('d.no_transaksi')
            ->get([DB::raw("COALESCE(sp.nama, '(Tanpa Sales)') as sales_nama"), 'd.no_transaksi', 'd.tanggal', 'p.nama as pihak_nama', 'w.kode as gudang',
                DB::raw("d.subtotal * {$p} as subtotal"), DB::raw("d.potongan * {$p} as potongan"),
                DB::raw("d.pajak_nominal * {$p} as pajak_nominal"), DB::raw("d.total * {$p} as total")])
            ->map(fn ($r) => $this->castRow($r))->all();
        $cols = $this->docCols();
        array_splice($cols, 2, 0, [['key' => 'pihak_nama', 'label' => 'Pelanggan', 'type' => 'text']]);

        return ReportResult::table($cols, $rows, 'sales_nama');
    }

    private function perSalesRekap(array $f): ReportResult
    {
        $p = self::PORSI;
        $rows = $this->salesQuery($f)->groupBy('sp.id', 'sp.kode', 'sp.nama')->orderBy('sp.nama')
            ->get([DB::raw("COALESCE(sp.kode, '-') as sales_kode"), DB::raw("COALESCE(sp.nama, '(Tanpa Sales)') as sales_nama"),
                DB::raw('COUNT(DISTINCT d.id) as jumlah'), DB::raw("SUM(d.subtotal * {$p}) as subtotal"),
                DB::raw("SUM(d.potongan * {$p}) as potongan"), DB::raw("SUM(d.pajak_nominal * {$p}) as pajak_nominal"),
                DB::raw("SUM(d.total * {$p}) as total")])
            ->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table($this->sumCols('sales_nama', 'Sales', true), $rows);
    }

    private function perSalesPelanggan(array $f): ReportResult
    {
        $p = self::PORSI;
        $rows = $this->salesQuery($f)->groupBy('sp.id', 'sp.nama', 'p.id', 'p.kode', 'p.nama')->orderBy('sp.nama')->orderBy('p.nama')
            ->get([DB::raw("COALESCE(sp.nama, '(Tanpa Sales)') as sales_nama"), 'p.kode as pihak_kode', 'p.nama as pihak_nama',
                DB::raw('COUNT(DISTINCT d.id) as jumlah'), DB::raw("SUM(d.subtotal * {$p}) as subtotal"),
                DB::raw("SUM(d.total * {$p}) as total")])
            ->map(fn ($r) => $this->castRow($r))->all();

        return ReportResult::table([
            ['key' => 'pihak_kode', 'label' => 'Kode', 'type' => 'text'],
            ['key' => 'pihak_nama', 'label' => 'Pelanggan', 'type' => 'text'],
            ['key' => 'jumlah', 'label' => 'Jumlah Transaksi', 'type' => 'int', 'sum' => true],
            ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money', 'sum' => true],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'sum' => true],
        ], $rows, 'sales_nama');
    }
}
