<?php

namespace App\Http\Controllers\Penjualan;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Services\SalesService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SalesOrderController extends Controller
{
    use SalesConcerns;

    public function index(Request $r)
    {
        $q = SalesOrder::with(['customer:id,kode,nama', 'creator:id,username', 'updater:id,username'])
            ->withSum('items as total_pesan', 'qty_base')
            ->withSum('items as total_kirim', 'qty_terkirim_base');

        $rows = $this->listQuery($q, $r, ['no_transaksi', 'keterangan'], ['no_transaksi', 'tanggal', 'total'])->get();

        return Inertia::render('Penjualan/SO/Index', [
            'rows' => $rows,
            'filters' => $r->all(),
            'warehouses' => $this->lookups()['warehouses'],
        ]);
    }

    public function create(Request $r)
    {
        return Inertia::render('Penjualan/SO/Form', [
            'doc' => null,
            'nextNo' => $this->nextNo('SO', $r),
        ] + $this->lookups());
    }

    public function store(Request $r, SalesService $svc)
    {
        $d = $r->validate([
            'tanggal' => ['required', 'date'],
            'tgl_kirim' => ['nullable', 'date'],
            'customer_id' => ['required', 'exists:customers,id'],
            'salesperson_id' => ['nullable', 'exists:salespeople,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'keterangan' => ['nullable', 'string'],
            'potongan' => ['nullable', 'numeric', 'min:0'],
            'pajak_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'biaya_lain' => ['nullable', 'numeric', 'min:0'],
        ] + $this->lineRules());

        $so = $svc->saveSO($d + ['kantor' => $this->kantor($r)], $r->user()?->id);

        return redirect()->route('penjualan.so.edit', $so)->with('success', "Pesanan Penjualan {$so->no_transaksi} disimpan.");
    }

    public function edit(SalesOrder $so)
    {
        return Inertia::render('Penjualan/SO/Form', [
            'doc' => $so->load('items.item:id,kode,nama,is_serial,base_unit_id', 'items.unit:id,kode'),
        ] + $this->lookups());
    }

    public function update(Request $r, SalesOrder $so, SalesService $svc)
    {
        $d = $r->validate([
            'tanggal' => ['required', 'date'],
            'tgl_kirim' => ['nullable', 'date'],
            'customer_id' => ['required', 'exists:customers,id'],
            'salesperson_id' => ['nullable', 'exists:salespeople,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'keterangan' => ['nullable', 'string'],
            'potongan' => ['nullable', 'numeric', 'min:0'],
            'pajak_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'biaya_lain' => ['nullable', 'numeric', 'min:0'],
        ] + $this->lineRules());

        $svc->saveSO($d + ['kantor' => $this->kantor($r)], $r->user()?->id, $so);

        return back()->with('success', "Pesanan Penjualan {$so->no_transaksi} diperbarui.");
    }

    public function destroy(SalesOrder $so, SalesService $svc)
    {
        $svc->cancelSO($so);

        return back()->with('success', "Pesanan Penjualan {$so->no_transaksi} dibatalkan.");
    }

    public function print(SalesOrder $so)
    {
        return Inertia::render('Penjualan/Print', [
            'title' => 'PESANAN PENJUALAN',
            'doc' => $so->load('customer', 'salesperson', 'warehouse', 'items.item:id,kode,nama', 'items.unit:id,kode'),
        ]);
    }
}
