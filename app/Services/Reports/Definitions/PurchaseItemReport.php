<?php

namespace App\Services\Reports\Definitions;

class PurchaseItemReport extends LineItemReport
{
    protected string $docTable = 'purchases';
    protected string $lineTable = 'purchase_items';
    protected string $fk = 'purchase_id';
    protected string $partyTable = 'suppliers';
    protected string $partyFk = 'supplier_id';
    protected string $partyLabel = 'Supplier';
    protected string $partySource = 'suppliers';
    protected string $valueLabel = 'Nilai Pembelian';

    public function key(): string { return 'pembelian-per-item'; }
    public function title(): string { return 'Laporan Pembelian per Item'; }
    public function variants(): array
    {
        return ['item' => 'Laporan Beli Per Item', 'jenis' => 'Laporan Beli Per Item Per Jenis', 'supplier' => 'Laporan Beli Per Item Per Supplier'];
    }

    protected function variantConfig(): array
    {
        return [
            'item' => ['group' => null, 'row' => 'item'],
            'jenis' => ['group' => 'jenis', 'row' => 'item'],
            'supplier' => ['group' => 'pihak', 'row' => 'item'],
        ];
    }
}
