<?php

namespace App\Http\Controllers\Pembelian;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class PriceHistoryController extends Controller
{
    private const SORTS = ['Supplier' => 'suppliers.nama', 'No Transaksi' => 'purchases.no_transaksi', 'Tanggal' => 'purchases.tanggal',
        'Kode Item' => 'items.kode', 'Nama Item' => 'items.nama', 'Harga' => 'purchase_items.harga'];

    public function index(Request $r)
    {
        $rows = [];
        if ($r->boolean('proses')) {
            $q = DB::table('purchase_items')
                ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
                ->join('items', 'items.id', '=', 'purchase_items.item_id')
                ->join('units', 'units.id', '=', 'purchase_items.unit_id')
                // tanggal disimpan sebagai "Y-m-d 00:00:00": bandingkan per tanggal agar hari terakhir ikut
                ->whereDate('purchases.tanggal', '>=', $r->query('dari', now()->startOfMonth()->toDateString()))
                ->whereDate('purchases.tanggal', '<=', $r->query('sampai', now()->toDateString()));
            if ($r->filled('item_dari')) {
                $q->where('items.kode', '>=', $r->query('item_dari'));
            }
            if ($r->filled('item_sampai')) {
                $q->where('items.kode', '<=', $r->query('item_sampai'));
            }
            if ($r->filled('supplier_id')) {
                $q->where('purchases.supplier_id', $r->query('supplier_id'));
            }
            foreach ([1, 2, 3] as $n) {
                $col = self::SORTS[$r->query("urut{$n}")] ?? null;
                if ($col) {
                    $q->orderBy($col, $r->query("arah{$n}") === 'desc' ? 'desc' : 'asc');
                }
            }
            $rows = $q->limit(2000)->get([
                'suppliers.nama as supplier', 'purchases.no_transaksi', 'purchases.tanggal', 'items.kode as kode_item',
                'items.nama as nama_item', 'units.kode as satuan', 'purchase_items.harga', 'purchase_items.diskon as potongan',
            ]);
        }

        return Inertia::render('Pembelian/HistoryHarga', [
            'rows' => $rows, 'filters' => $r->all(),
            'suppliers' => \App\Models\Supplier::orderBy('nama')->get(['id', 'kode', 'nama']),
        ]);
    }
}
