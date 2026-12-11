<?php

namespace App\Services\Reports\Definitions;

class SaleItemReport extends LineItemReport
{
    protected string $docTable = 'sales';
    protected string $lineTable = 'sale_items';
    protected string $fk = 'sale_id';
    protected string $partyTable = 'customers';
    protected string $partyFk = 'customer_id';
    protected string $partyLabel = 'Pelanggan';
    protected string $partySource = 'customers';
    protected bool $hasSales = true;
    protected bool $hasBrand = true;
    protected string $valueLabel = 'Nilai Penjualan';

    public function key(): string { return 'penjualan-per-item'; }
    public function title(): string { return 'Laporan Penjualan per Item'; }
    public function variants(): array
    {
        return [
            'item' => 'Laporan Jual Per Item',
            'jenis' => 'Laporan Jual Per Item Per Jenis',
            'merek' => 'Laporan Jual Per Item Per Merek',
            'pelanggan' => 'Laporan Jual Per Item Per Pelanggan',
            'hari' => 'Laporan Jual Per Item Per Hari',
            'sales' => 'Laporan Jual Per Item Per Sales',
            'sales_supplier' => 'Laporan Jual Per Sales Per Suplier',
            'sales_pelanggan' => 'Laporan Jual Per Sales Per Pelanggan',
        ];
    }

    protected function variantConfig(): array
    {
        return [
            'item' => ['group' => null, 'row' => 'item'],
            'jenis' => ['group' => 'jenis', 'row' => 'item'],
            'merek' => ['group' => 'merek', 'row' => 'item'],
            'pelanggan' => ['group' => 'pihak', 'row' => 'item'],
            'hari' => ['group' => 'hari', 'row' => 'item'],
            'sales' => ['group' => 'sales', 'row' => 'item'],
            'sales_supplier' => ['group' => 'sales', 'row' => 'supplier'],
            'sales_pelanggan' => ['group' => 'sales', 'row' => 'pihak'],
        ];
    }
}
