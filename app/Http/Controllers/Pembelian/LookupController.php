<?php

namespace App\Http\Controllers\Pembelian;

use App\Http\Controllers\Controller;
use App\Models\{Item, Purchase, PurchaseItem, PurchaseOrder};
use App\Services\PurchasingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LookupController extends Controller
{
    public function item(Request $r)
    {
        $k = trim((string) $r->query('q'));
        $items = Item::where(fn ($w) => $w->where('kode', 'like', "%{$k}%")->orWhere('barcode', 'like', "%{$k}%")->orWhere('nama', 'like', "%{$k}%"))
            ->orderBy('kode')->limit(15)->get(['id', 'kode', 'nama', 'base_unit_id', 'harga_pokok', 'is_serial']);

        return $items->map(function ($i) {
            $units = DB::table('item_units')->join('units', 'units.id', '=', 'item_units.unit_id')->where('item_units.item_id', $i->id)
                ->get(['units.id as unit_id', 'units.kode as nama', 'item_units.konversi']);
            $base = DB::table('units')->where('id', $i->base_unit_id)->first(['id', 'kode as nama']);
            $all = collect([['unit_id' => $base?->id, 'nama' => $base?->nama, 'konversi' => 1]])
                ->merge($units->reject(fn ($u) => $u->unit_id == $base?->id)->map(fn ($u) => (array) $u))->values();

            return $i->toArray() + ['units' => $all];
        });
    }

    /** Daftar PO terbuka per supplier. */
    public function poList(Request $r)
    {
        return PurchaseOrder::whereIn('status', ['Open', 'Sebagian'])->where('supplier_id', $r->query('supplier_id'))
            ->orderByDesc('tanggal')->get(['id', 'no_transaksi', 'tanggal', 'total', 'status']);
    }

    /** Detail PO: sisa per baris dalam satuan pesan. */
    public function poDetail(PurchaseOrder $po)
    {
        $lines = $po->items()->with('item:id,kode,nama,is_serial,base_unit_id', 'unit:id,kode')->get()->map(function ($i) {
            $rem = (float) $i->qty_base - (float) $i->qty_diterima_base;
            $ratio = (float) $i->qty > 0 ? (float) $i->qty_base / (float) $i->qty : 1;

            return ['ref_id' => $i->id, 'item_id' => $i->item_id, 'unit_id' => $i->unit_id, 'kode' => $i->item->kode, 'nama' => $i->item->nama,
                'unit_nama' => $i->unit?->kode, 'is_serial' => (bool) $i->item->is_serial, 'qty' => round($rem / $ratio, 4),
                'harga' => $i->harga, 'diskon' => $i->diskon, 'serials' => []];
        })->filter(fn ($l) => $l['qty'] > 0)->values();

        return ['po' => $po->only('id', 'no_transaksi', 'supplier_id', 'warehouse_id', 'potongan', 'pajak_persen', 'biaya_lain'), 'lines' => $lines];
    }

    /** Faktur per supplier. $r->hutang=1 => hanya yang masih punya sisa hutang. */
    public function purchaseList(Request $r, PurchasingService $svc)
    {
        $q = Purchase::where('supplier_id', $r->query('supplier_id'))->orderBy('tanggal');
        if ($r->boolean('hutang')) {
            $q->where('sisa_hutang', '>', 0);
        }

        return $q->get(['id', 'no_transaksi', 'tanggal', 'jatuh_tempo', 'total', 'retur_total', 'terbayar', 'sisa_hutang'])
            ->map(fn ($p) => $p->toArray() + ['bisa_dibayar' => $svc->allocatable($p)])
            ->when($r->boolean('hutang'), fn ($c) => $c->filter(fn ($p) => $p['bisa_dibayar'] > 0)->values());
    }

    /** Detail faktur untuk retur: sisa yang dapat diretur per baris. */
    public function purchaseDetail(Purchase $purchase)
    {
        $lines = $purchase->items()->with('item:id,kode,nama,is_serial', 'unit:id,kode')->get()->map(function (PurchaseItem $i) {
            $rem = (float) $i->qty_base - (float) $i->qty_retur_base;
            $ratio = (float) $i->qty > 0 ? (float) $i->qty_base / (float) $i->qty : 1;

            return ['ref_id' => $i->id, 'item_id' => $i->item_id, 'unit_id' => $i->unit_id, 'kode' => $i->item->kode, 'nama' => $i->item->nama,
                'unit_nama' => $i->unit?->kode, 'is_serial' => (bool) $i->item->is_serial, 'qty' => round($rem / $ratio, 4),
                'harga' => $i->harga, 'diskon' => $i->diskon, 'serials' => [], 'serial_pool' => $i->serials ?? []];
        })->filter(fn ($l) => $l['qty'] > 0)->values();

        return ['purchase' => $purchase->only('id', 'no_transaksi', 'supplier_id', 'warehouse_id'), 'lines' => $lines];
    }
}
