<?php

namespace App\Services\Reports\Definitions;

class SaleReturnItemReport extends LineItemReport
{
    protected string $docTable = 'sale_returns';
    protected string $lineTable = 'sale_return_items';
    protected string $fk = 'sale_return_id';
    protected string $partyTable = 'customers';
    protected string $partyFk = 'customer_id';
    protected string $partyLabel = 'Pelanggan';
    protected string $partySource = 'customers';
    protected bool $hasSales = true;
    protected string $saleKey = 'd.sale_id';
    protected string $valueLabel = 'Nilai Retur';

    public function key(): string { return 'retur-penjualan-per-item'; }
    public function title(): string { return 'Laporan Retur Penjualan per Item'; }
    public function variants(): array
    {
        return [
            'item' => 'Laporan Retur Jual Per Item',
            'jenis' => 'Laporan Retur Jual Per Item Per Jenis',
            'pelanggan' => 'Laporan Retur Jual Per Item Per Pelanggan',
            'sales' => 'Laporan Retur Jual Per Item Per Sales',
        ];
    }

    protected function variantConfig(): array
    {
        return [
            'item' => ['group' => null, 'row' => 'item'],
            'jenis' => ['group' => 'jenis', 'row' => 'item'],
            'pelanggan' => ['group' => 'pihak', 'row' => 'item'],
            'sales' => ['group' => 'sales', 'row' => 'item'],
        ];
    }
}
