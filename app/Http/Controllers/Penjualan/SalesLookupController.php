<?php

namespace App\Http\Controllers\Penjualan;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesOrder;
use App\Services\ItemPricingService;
use App\Services\SalesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalesLookupController extends Controller
{
    public function item(Request $r, ItemPricingService $pricing, SalesService $svc)
    {
        $k = trim((string) $r->query('q'));
        $customerGroupId = $r->filled('customer_group_id') ? (int) $r->query('customer_group_id') : null;
        $customer = $r->filled('customer_id') ? Customer::with('customerGroup')->find($r->query('customer_id')) : null;
        $warehouseId = $r->filled('warehouse_id') ? (int) $r->query('warehouse_id') : null;

        $items = Item::where('is_active', true)
            ->where(fn ($w) => $w->where('kode', 'like', "%{$k}%")->orWhere('barcode', 'like', "%{$k}%")->orWhere('nama', 'like', "%{$k}%"))
            ->orderBy('kode')
            ->limit(20)
            ->get(['id', 'kode', 'barcode', 'nama', 'tipe', 'base_unit_id', 'harga_jual_default', 'tiered_discount', 'is_serial', 'image_path', 'price_mode', 'poin_tukar', 'harga_pokok']);

        return $items->map(function ($i) use ($pricing, $customerGroupId, $customer, $svc, $warehouseId) {
            $units = DB::table('item_units')
                ->join('units', 'units.id', '=', 'item_units.unit_id')
                ->where('item_units.item_id', $i->id)
                ->get(['units.id as unit_id', 'units.kode as nama', 'item_units.konversi']);
            $base = DB::table('units')->where('id', $i->base_unit_id)->first(['id', 'kode as nama']);
            $all = collect([['unit_id' => $base?->id, 'nama' => $base?->nama, 'konversi' => 1]])
                ->merge($units->reject(fn ($u) => $u->unit_id == $base?->id)->map(fn ($u) => (array) $u))
                ->values();

            if ($customer) {
                $auto = $svc->resolvePrice($i, (int) $i->base_unit_id, 1, $customer);
                $resolved = ['gross_price' => $auto['harga'], 'discount_steps' => $auto['diskon'] ? explode('+', $auto['diskon']) : [], 'sumber' => $auto['sumber']];
            } else {
                $resolved = $pricing->resolveSellingPrice($i, 1, $i->base_unit_id, $customerGroupId) + ['sumber' => 'DEFAULT'];
            }

            return $i->toArray() + [
                'units' => $all,
                'resolved_price' => $resolved['gross_price'],
                'resolved_discount' => implode('+', $resolved['discount_steps']),
                'sumber_harga' => $resolved['sumber'],
                'stok' => $warehouseId && in_array($i->tipe, ['barang'], true) ? $svc->onHand($i->id, $warehouseId) : null,
            ];
        });
    }

    /**
     * Multi Harga Jual: harga otomatis per item + satuan + qty + pelanggan (level/grup).
     * Dipanggil form setiap kali qty/satuan/pelanggan berubah.
     */
    public function price(Request $r, SalesService $svc)
    {
        $d = $r->validate([
            'item_id' => ['required', 'exists:items,id'],
            'unit_id' => ['required', 'exists:units,id'],
            'qty' => ['nullable', 'numeric', 'min:0'],
            'customer_id' => ['nullable', 'exists:customers,id'],
        ]);
        $item = Item::findOrFail($d['item_id']);
        $customer = ! empty($d['customer_id']) ? Customer::with('customerGroup')->find($d['customer_id']) : null;

        return $svc->resolvePrice($item, (int) $d['unit_id'], max((float) ($d['qty'] ?? 1), 0.0001), $customer);
    }

    /** Daftar nomor serial yang tersedia (status available) untuk dipilih keluar. */
    public function serials(Request $r)
    {
        return ItemSerial::where('item_id', $r->query('item_id'))
            ->where('status', 'available')
            ->when($r->filled('warehouse_id'), fn ($q) => $q->where(fn ($w) => $w->whereNull('warehouse_id')->orWhere('warehouse_id', $r->query('warehouse_id'))))
            ->orderBy('serial_number')
            ->limit(500)
            ->pluck('serial_number');
    }

    public function soList(Request $r)
    {
        return SalesOrder::whereIn('status', ['Open', 'Sebagian'])
            ->where('customer_id', $r->query('customer_id'))
            ->orderByDesc('tanggal')
            ->get(['id', 'no_transaksi', 'tanggal', 'total', 'status', 'dp', 'dp_terpakai'])
            ->map(fn ($so) => $so->toArray() + ['dp_sisa' => $so->dp_sisa]);
    }

    public function soDetail(SalesOrder $so)
    {
        $lines = $so->items()->with('item:id,kode,nama,is_serial,base_unit_id,image_path,tipe', 'unit:id,kode')->get()->map(function ($i) {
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
                'tipe' => $i->item->tipe,
                'image_url' => $i->item->image_url,
                'qty' => round($rem / $ratio, 4),
                'harga' => $i->harga,
                'sumber_harga' => 'SO',
                'diskon' => $i->diskon,
                'serials' => [],
            ];
        })->filter(fn ($l) => $l['qty'] > 0)->values();

        return [
            'so' => $so->only('id', 'no_transaksi', 'customer_id', 'salesperson_id', 'warehouse_id', 'potongan', 'diskon_nota', 'pajak_persen', 'biaya_lain', 'dp')
                + ['dp_sisa' => $so->dp_sisa],
            'lines' => $lines,
        ];
    }

    public function saleList(Request $r, SalesService $svc)
    {
        $q = Sale::where('customer_id', $r->query('customer_id'))->orderBy('tanggal');
        if ($r->boolean('piutang')) {
            $q->where('sisa_piutang', '>', 0); // termasuk faktur saldo awal piutang
        } else {
            $q->where('is_saldo_awal', false); // retur hanya dari faktur yang memiliki barang
        }

        return $q->get(['id', 'no_transaksi', 'tanggal', 'jatuh_tempo', 'total', 'retur_total', 'terbayar', 'sisa_piutang', 'is_saldo_awal', 'no_faktur_ref'])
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
