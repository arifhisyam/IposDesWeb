<?php

namespace App\Services\Reports\Definitions;

use Illuminate\Database\Query\Builder;

class SaleReturnReport extends DocumentReport
{
    protected string $table = 'sale_returns';
    protected string $itemTable = 'sale_return_items';
    protected string $fk = 'sale_return_id';
    protected string $partyTable = 'customers';
    protected string $partyFk = 'customer_id';
    protected string $partyLabel = 'Pelanggan';
    protected string $partySource = 'customers';
    protected array $amounts = ['total' => 'Total'];

    public function key(): string { return 'retur-penjualan'; }
    public function title(): string { return 'Laporan Retur Penjualan'; }
    public function variants(): array
    {
        return ['rekap' => 'Laporan Retur Jual Rekap', 'detail' => 'Laporan Retur Jual Detail'];
    }

    public function fields(): array
    {
        $f = parent::fields();
        // Sales 1-4 pada retur mengikuti sales faktur asal.
        foreach ([1, 2, 3, 4] as $i) {
            $f[] = ['name' => "sales_{$i}", 'label' => "Sales {$i}", 'type' => 'select', 'source' => 'salespeople_id', 'blank' => '(Semua)'];
        }

        return $f;
    }

    protected function extraFilter(Builder $q, array $f): void
    {
        foreach ([1, 2, 3, 4] as $i) {
            if (! empty($f["sales_{$i}"])) {
                $q->whereExists(fn ($s) => $s->selectRaw('1')->from('sale_salespeople as ss')
                    ->whereColumn('ss.sale_id', 'd.sale_id')->where('ss.urutan', $i)->where('ss.salesperson_id', (int) $f["sales_{$i}"]));
            }
        }
    }
}
