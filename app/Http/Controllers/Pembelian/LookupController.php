<?php

namespace App\Http\Controllers\Pembelian;

use App\Http\Controllers\Controller;
use App\Models\{Item, ItemSerial, Purchase, PurchaseItem, PurchaseOrder, Warehouse};
use App\Services\PurchasingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LookupController extends Controller
{
    public function item(Request $r)
    {
        $k = trim((string) $r->query('q'));
        $items = Item::where(fn ($w) => $w->where('kode', 'like', "%{$k}%")->orWhere('barcode', 'like', "%{$k}%")->orWhere('nama', 'like', "%{$k}%"))
            ->orderBy('kode')->limit(15)->get(['id', 'kode', 'nama', 'base_unit_id', 'harga_pokok', 'is_serial', 'image_path']);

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
            ->orderByDesc('tanggal')->get(['id', 'no_transaksi', 'tanggal', 'total', 'status', 'dp', 'dp_terpakai']);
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

        return ['po' => $po->only('id', 'no_transaksi', 'supplier_id', 'warehouse_id', 'potongan', 'pajak_persen', 'biaya_lain', 'dp', 'dp_terpakai')
            + ['dp_sisa' => app(\App\Services\PurchasingService::class)->poDpRemaining($po)], 'lines' => $lines];
    }

    /** Faktur per supplier. $r->hutang=1 => hanya yang masih punya sisa hutang. */
    public function purchaseList(Request $r, PurchasingService $svc)
    {
        $q = Purchase::where('supplier_id', $r->query('supplier_id'))->orderBy('tanggal');
        if ($r->boolean('hutang')) {
            $q->where('sisa_hutang', '>', 0); // termasuk faktur saldo awal hutang
        } else {
            $q->where('is_saldo_awal', false); // retur hanya dari faktur yang memiliki barang
        }

        return $q->get(['id', 'no_transaksi', 'tanggal', 'jatuh_tempo', 'total', 'dp_po', 'retur_total', 'terbayar', 'sisa_hutang', 'is_saldo_awal', 'no_faktur_supplier'])
            ->map(fn ($p) => $p->toArray() + ['bisa_dibayar' => $svc->allocatable($p)])
            ->when($r->boolean('hutang'), fn ($c) => $c->filter(fn ($p) => $p['bisa_dibayar'] > 0)->values());
    }

    /** Nomor serial yang tersedia di gudang (untuk dipilih saat retur). */
    public function serials(Request $r)
    {
        return ItemSerial::where('item_id', $r->query('item_id'))->where('status', 'available')
            ->when($r->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $r->query('warehouse_id')))
            ->orderBy('serial_number')->limit(500)->pluck('serial_number');
    }

    /** Detail Item untuk dialog di form pembelian: harga, satuan, stok per gudang, gambar. */
    public function itemDetail(Item $item)
    {
        $item->load('baseUnit:id,kode');
        $stok = DB::table('stock_movements')->where('item_id', $item->id)->groupBy('warehouse_id')
            ->selectRaw('warehouse_id, COALESCE(SUM(qty_masuk),0) - COALESCE(SUM(qty_keluar),0) as stok')->pluck('stok', 'warehouse_id');
        $last = DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchase_items.item_id', $item->id)->orderByDesc('purchases.tanggal')->orderByDesc('purchase_items.id')
            ->first(['purchases.tanggal', 'purchases.no_transaksi', 'purchase_items.harga', 'purchase_items.diskon']);

        return [
            'item' => $item->only('id', 'kode', 'nama', 'tipe', 'rak', 'harga_pokok', 'harga_jual_default', 'margin_persen', 'price_mode', 'image_url')
                + ['satuan' => $item->baseUnit?->kode],
            'stok' => Warehouse::orderBy('kode')->get(['id', 'kode'])->map(fn ($w) => ['gudang' => $w->kode, 'stok' => (float) ($stok[$w->id] ?? 0)]),
            'beli_terakhir' => $last,
        ];
    }

    /** Ubah Harga Jual (harga jual default) langsung dari form pembelian. */
    public function updateSellingPrice(Request $r, Item $item)
    {
        $d = $r->validate(['harga_jual' => ['required', 'numeric', 'min:0']]);
        $hpp = (float) $item->harga_pokok;
        $item->forceFill([
            'harga_jual_default' => $d['harga_jual'],
            'margin_persen' => $hpp > 0 ? round(($d['harga_jual'] - $hpp) / $hpp * 100, 2) : 0,
        ])->save();
        DB::table('item_prices')->where('item_id', $item->id)->where('mode', 'single')->update(['harga_jual' => $d['harga_jual'], 'updated_at' => now()]);

        return ['ok' => true, 'harga_jual_default' => (float) $item->harga_jual_default, 'margin_persen' => (float) $item->margin_persen];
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
