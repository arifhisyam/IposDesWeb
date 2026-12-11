<?php

namespace App\Services\Reports\Definitions;

use Illuminate\Database\Query\Builder;

class SalesOrderReport extends DocumentReport
{
    protected string $table = 'sales_orders';
    protected string $itemTable = 'sales_order_items';
    protected string $fk = 'sales_order_id';
    protected string $partyTable = 'customers';
    protected string $partyFk = 'customer_id';
    protected string $partyLabel = 'Pelanggan';
    protected string $partySource = 'customers';
    protected array $amounts = ['subtotal' => 'Subtotal', 'potongan' => 'Potongan', 'pajak_nominal' => 'Pajak', 'biaya_lain' => 'Biaya Lain', 'total' => 'Total', 'dp' => 'DP'];

    public function key(): string { return 'pesanan-penjualan'; }
    public function title(): string { return 'Laporan Pesanan Penjualan'; }
    public function variants(): array
    {
        return [
            'rekap' => 'Laporan Pesanan Jual Rekap',
            'detail' => 'Laporan Pesanan Jual Detail',
            'rekap_kirim' => 'Pesanan Jual Rekap Urut Tgl Kirim',
            'detail_kirim' => 'Pesanan Jual Detail Urut Tgl Kirim',
        ];
    }

    public function fields(): array
    {
        $f = parent::fields();
        $f[] = ['name' => 'sales', 'label' => 'Sales', 'type' => 'select', 'source' => 'salespeople_id', 'blank' => '(Semua)'];
        $f[] = ['name' => 'kode_item', 'label' => 'Kode Item', 'type' => 'text'];
        $f[] = ['name' => 'tgl_kirim_dari', 'label' => 'Tgl Kirim', 'type' => 'date', 'optional' => true];
        $f[] = ['name' => 'tgl_kirim_sampai', 'label' => 's/d', 'type' => 'date', 'optional' => true, 'hidden_label' => true];
        $f[] = ['name' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'];

        return $f;
    }

    protected function extraFilter(Builder $q, array $f): void
    {
        if (! empty($f['sales'])) {
            $q->where('d.salesperson_id', (int) $f['sales']);
        }
        if (! empty($f['kode_item'])) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('sales_order_items as x')->join('items as xi', 'xi.id', '=', 'x.item_id')
                ->whereColumn('x.sales_order_id', 'd.id')->where('xi.kode', $f['kode_item']));
        }
        if (! empty($f['tgl_kirim_dari'])) {
            $q->whereDate('d.tgl_kirim', '>=', $f['tgl_kirim_dari']);
        }
        if (! empty($f['tgl_kirim_sampai'])) {
            $q->whereDate('d.tgl_kirim', '<=', $f['tgl_kirim_sampai']);
        }
        if (! empty($f['keterangan'])) {
            $q->where('d.keterangan', 'like', '%'.$f['keterangan'].'%');
        }
    }

    protected function rekapOrder(Builder $q, string $variant): void
    {
        $variant === 'rekap_kirim' ? $q->orderBy('d.tgl_kirim')->orderBy('d.no_transaksi') : parent::rekapOrder($q, $variant);
    }

    protected function detailOrder(Builder $q, string $variant): void
    {
        $variant === 'detail_kirim' ? $q->orderBy('d.tgl_kirim')->orderBy('d.no_transaksi')->orderBy('l.id') : parent::detailOrder($q, $variant);
    }
}
