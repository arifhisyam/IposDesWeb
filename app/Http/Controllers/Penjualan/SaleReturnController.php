<?php

namespace App\Http\Controllers\Penjualan;

use App\Http\Controllers\Controller;
use App\Models\SaleReturn;
use App\Services\SalesService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SaleReturnController extends Controller
{
    use SalesConcerns;

    public function index(Request $r)
    {
        $q = SaleReturn::with(['customer:id,kode,nama', 'creator:id,username', 'updater:id,username']);
        $rows = $this->listQuery($q, $r, ['no_transaksi', 'keterangan'], ['no_transaksi', 'tanggal', 'total'])->get();

        return Inertia::render('Penjualan/Retur/Index', [
            'rows' => $rows,
            'filters' => $r->all(),
            'warehouses' => $this->lookups()['warehouses'],
        ]);
    }

    public function create(Request $r)
    {
        return Inertia::render('Penjualan/Retur/Form', [
            'doc' => null,
            'nextNo' => $this->nextNo('RJ', $r),
        ] + $this->lookups());
    }

    public function store(Request $r, SalesService $svc)
    {
        $d = $r->validate([
            'tanggal' => ['required', 'date'],
            'customer_id' => ['required', 'exists:customers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'sale_id' => ['nullable', 'exists:sales,id'],
            'cara_refund' => ['nullable', 'in:TUNAI,TRANSFER,EMONEY'],
            'bank_id' => ['nullable', 'exists:banks,id'],
            'e_money_id' => ['nullable', 'exists:e_moneys,id'],
            'keterangan' => ['nullable', 'string'],
        ] + $this->lineRules());

        $ret = $svc->createReturn($d + ['kantor' => $this->kantor($r)], $r->user()?->id);

        return redirect()->route('penjualan.retur.edit', $ret)->with('success', "Retur Penjualan {$ret->no_transaksi} disimpan.");
    }

    public function edit(SaleReturn $retur)
    {
        return Inertia::render('Penjualan/Retur/Form', [
            'doc' => $retur->load('items.item:id,kode,nama,is_serial,base_unit_id', 'items.unit:id,kode'),
        ] + $this->lookups());
    }

    public function update(Request $r, SaleReturn $retur, SalesService $svc)
    {
        $d = $r->validate([
            'tanggal' => ['required', 'date'],
            'customer_id' => ['required', 'exists:customers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'sale_id' => ['nullable', 'exists:sales,id'],
            'cara_refund' => ['nullable', 'in:TUNAI,TRANSFER,EMONEY'],
            'bank_id' => ['nullable', 'exists:banks,id'],
            'e_money_id' => ['nullable', 'exists:e_moneys,id'],
            'keterangan' => ['nullable', 'string'],
        ] + $this->lineRules());

        $updated = $svc->updateReturn($retur, $d + ['kantor' => $this->kantor($r)], $r->user()?->id);

        return redirect()->route('penjualan.retur.edit', $updated)->with('success', "Retur Penjualan {$updated->no_transaksi} diperbarui.");
    }

    public function destroy(SaleReturn $retur, SalesService $svc)
    {
        $no = $retur->no_transaksi;
        $svc->deleteReturn($retur);

        return back()->with('success', "Retur Penjualan {$no} dihapus.");
    }

    public function print(SaleReturn $retur)
    {
        return Inertia::render('Penjualan/Print', [
            'title' => 'RETUR PENJUALAN',
            'doc' => $retur->load('customer', 'warehouse', 'items.item:id,kode,nama', 'items.unit:id,kode'),
        ]);
    }
}
