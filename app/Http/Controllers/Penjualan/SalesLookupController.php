<?php

namespace App\Http\Controllers\Penjualan;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesOrder;
use App\Services\ItemPricingService;
use App\Services\SalesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalesLookupController extends Controller
{
    public function item(Request $r, ItemPricingService $pricing)
    {
        $k = trim((string) $r->query('q'));
        $customerGroupId = $r->filled('customer_group_id') ? (int) $r->query('customer_group_id') : null;

        $items = Item::where('is_active', true)
            ->where(fn ($w) => $w->where('kode', 'like', "%{$k}%")->orWhere('barcode', 'like', "%{$k}%")->orWhere('nama', 'like', "%{$k}%"))
            ->orderBy('kode')
            ->limit(20)
            ->get(['id', 'kode', 'barcode', 'nama', 'tipe', 'base_unit_id', 'harga_jual_default', 'tiered_discount', 'is_serial']);

        return $items->map(function ($i) use ($pricing, $customerGroupId) {
            $units = DB::table('item_units')
                ->join('units', 'units.id', '=', 'item_units.unit_id')
                ->where('item_units.item_id', $i->id)
                ->get(['units.id as unit_id', 'units.kode as nama', 'item_units.konversi']);
            $base = DB::table('units')->where('id', $i->base_unit_id)->first(['id', 'kode as nama']);
            $all = collect([['unit_id' => $base?->id, 'nama' => $base?->nama, 'konversi' => 1]])
                ->merge($units->reject(fn ($u) => $u->unit_id == $base?->id)->map(fn ($u) => (array) $u))
                ->values();

            $resolved = $pricing->resolveSellingPrice($i, 1, $i->base_unit_id, $customerGroupId);

            return $i->toArray() + [
                'units' => $all,
                'resolved_price' => $resolved['gross_price'],
                'resolved_discount' => implode('+', $resolved['discount_steps']),
            ];
        });
    }

    public function soList(Request $r)
    {
        return SalesOrder::whereIn('status', ['Open', 'Sebagian'])
            ->where('customer_id', $r->query('customer_id'))
            ->orderByDesc('tanggal')
            ->get(['id', 'no_transaksi', 'tanggal', 'total', 'status']);
    }

    public function soDetail(SalesOrder $so)
    {
        $lines = $so->items()->with('item:id,kode,nama,is_serial,base_unit_id', 'unit:id,kode')->get()->map(function ($i) {
            $rem = (float) $i->qty_base - (float) $i->qty_terkirim_base;
            $ratio = (float) $i->qty > 0 ? (float) $i->qty_base / (float) $i->qty : 1;

            return [
                'ref_id' => $i->id,
                'item_id' => $i->item_id,
                'unit_id' => $i->unit_id,
                'kode' => $i->item->kode,
                'nama' => $i->item->nama,
                'unit_nama' => $i->unit?->kode,
                'is_serial' => (bool) $i->item->is_serial,
                'qty' => round($rem / $ratio, 4),
                'harga' => $i->harga,
                'diskon' => $i->diskon,
                'serials' => [],
            ];
        })->filter(fn ($l) => $l['qty'] > 0)->values();

        return [
            'so' => $so->only('id', 'no_transaksi', 'customer_id', 'salesperson_id', 'warehouse_id', 'potongan', 'pajak_persen', 'biaya_lain'),
            'lines' => $lines,
        ];
    }

    public function saleList(Request $r, SalesService $svc)
    {
        $q = Sale::where('customer_id', $r->query('customer_id'))->orderBy('tanggal');
        if ($r->boolean('piutang')) {
            $q->where('sisa_piutang', '>', 0);
        }

        return $q->get(['id', 'no_transaksi', 'tanggal', 'jatuh_tempo', 'total', 'retur_total', 'terbayar', 'sisa_piutang'])
            ->map(fn ($s) => $s->toArray() + ['bisa_dibayar' => $svc->allocatable($s)])
            ->when($r->boolean('piutang'), fn ($c) => $c->filter(fn ($s) => $s['bisa_dibayar'] > 0)->values());
    }

    public function saleDetail(Sale $sale)
    {
        $lines = $sale->items()->with('item:id,kode,nama,is_serial', 'unit:id,kode')->get()->map(function (SaleItem $i) {
            $rem = (float) $i->qty_base - (float) $i->qty_retur_base;
            $ratio = (float) $i->qty > 0 ? (float) $i->qty_base / (float) $i->qty : 1;

            return [
                'ref_id' => $i->id,
                'item_id' => $i->item_id,
                'unit_id' => $i->unit_id,
                'kode' => $i->item->kode,
                'nama' => $i->item->nama,
                'unit_nama' => $i->unit?->kode,
                'is_serial' => (bool) $i->item->is_serial,
                'qty' => round($rem / $ratio, 4),
                'harga' => $i->harga,
                'diskon' => $i->diskon,
                'serials' => [],
                'serial_pool' => $i->serials ?? [],
            ];
        })->filter(fn ($l) => $l['qty'] > 0)->values();

        return [
            'sale' => $sale->only('id', 'no_transaksi', 'customer_id', 'warehouse_id'),
            'lines' => $lines,
        ];
    }
}
