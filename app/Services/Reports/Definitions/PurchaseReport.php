<?php

namespace App\Services\Reports\Definitions;

class PurchaseReport extends DocumentReport
{
    protected string $table = 'purchases';
    protected string $itemTable = 'purchase_items';
    protected string $fk = 'purchase_id';
    protected string $partyTable = 'suppliers';
    protected string $partyFk = 'supplier_id';
    protected string $partyLabel = 'Supplier';
    protected string $partySource = 'suppliers';

    public function key(): string { return 'pembelian'; }
    public function title(): string { return 'Laporan Pembelian'; }
    public function variants(): array
    {
        return ['rekap' => 'Laporan Pembelian Rekap', 'detail' => 'Laporan Pembelian Detail', 'harian' => 'Laporan Pembelian Harian'];
    }
}
