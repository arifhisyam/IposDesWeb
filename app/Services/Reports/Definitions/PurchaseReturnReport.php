<?php

namespace App\Services\Reports\Definitions;

class PurchaseReturnReport extends DocumentReport
{
    protected string $table = 'purchase_returns';
    protected string $itemTable = 'purchase_return_items';
    protected string $fk = 'purchase_return_id';
    protected string $partyTable = 'suppliers';
    protected string $partyFk = 'supplier_id';
    protected string $partyLabel = 'Supplier';
    protected string $partySource = 'suppliers';
    protected array $amounts = ['total' => 'Total'];

    public function key(): string { return 'retur-beli'; }
    public function title(): string { return 'Laporan Retur Beli'; }
    public function variants(): array
    {
        return ['rekap' => 'Laporan Retur Beli Rekap', 'detail' => 'Laporan Retur Beli Detail'];
    }
}
