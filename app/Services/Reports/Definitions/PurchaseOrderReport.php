<?php

namespace App\Services\Reports\Definitions;

use Illuminate\Database\Query\Builder;

class PurchaseOrderReport extends DocumentReport
{
    protected string $table = 'purchase_orders';
    protected string $itemTable = 'purchase_order_items';
    protected string $fk = 'purchase_order_id';
    protected string $partyTable = 'suppliers';
    protected string $partyFk = 'supplier_id';
    protected string $partyLabel = 'Supplier';
    protected string $partySource = 'suppliers';

    public function key(): string { return 'pesanan-pembelian'; }
    public function title(): string { return 'Laporan Pesanan Pembelian'; }
    public function variants(): array
    {
        return ['rekap' => 'Laporan Pesanan Beli Rekap', 'detail' => 'Laporan Pesanan Beli Detail'];
    }

    protected function extraFields(): array
    {
        return [['name' => 'diterima', 'label' => 'Diterima', 'type' => 'select', 'default' => 'semua',
            'options' => [['semua', 'Semua Data'], ['belum', 'Belum Diterima (Open/Sebagian)'], ['selesai', 'Sudah Diterima (Selesai)'], ['batal', 'Batal']]]];
    }

    protected function extraFilter(Builder $q, array $f): void
    {
        match ($f['diterima'] ?? 'semua') {
            'belum' => $q->whereIn('d.status', ['Open', 'Sebagian']),
            'selesai' => $q->where('d.status', 'Selesai'),
            'batal' => $q->where('d.status', 'Batal'),
            default => null,
        };
    }
}
