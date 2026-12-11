<?php

namespace App\Http\Controllers\Penjualan;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Services\SalesService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SaleController extends Controller
{
    use SalesConcerns;

    public function index(Request $r)
    {
        $q = Sale::with(['customer:id,kode,nama', 'salesperson:id,kode,nama', 'creator:id,username', 'updater:id,username'])
            ->where('channel', 'BACKOFFICE');

        $rows = $this->listQuery($q, $r, ['no_transaksi', 'no_faktur_pajak', 'keterangan'], ['no_transaksi', 'tanggal', 'total'])->get();

        return Inertia::render('Penjualan/Jual/Index', [
            'rows' => $rows,
            'filters' => $r->all(),
            'warehouses' => $this->lookups()['warehouses'],
        ]);
    }

    public function create(Request $r)
    {
        return Inertia::render('Penjualan/Jual/Form', [
            'doc' => null,
            'nextNo' => $this->nextNo('JL', $r),
        ] + $this->lookups());
    }

    public function store(Request $r, SalesService $svc)
    {
        $d = $this->validateSale($r);
        $sale = $svc->createSale($d + ['kantor' => $this->kantor($r), 'channel' => 'BACKOFFICE'], $r->user()?->id);

        return redirect()->route('penjualan.jual.edit', $sale)->with('success', "Faktur Penjualan {$sale->no_transaksi} disimpan.");
    }

    public function edit(Sale $sale)
    {
        return Inertia::render('Penjualan/Jual/Form', [
            'doc' => $sale->load('items.item:id,kode,nama,is_serial,base_unit_id', 'items.unit:id,kode'),
        ] + $this->lookups());
    }

    public function update(Request $r, Sale $sale, SalesService $svc)
    {
        $d = $this->validateSale($r);
        $updated = $svc->updateSale($sale, $d + ['kantor' => $this->kantor($r), 'channel' => $sale->channel], $r->user()?->id);

        return redirect()->route('penjualan.jual.edit', $updated)->with('success', "Faktur Penjualan {$updated->no_transaksi} diperbarui.");
    }

    public function destroy(Sale $sale, SalesService $svc)
    {
        $no = $sale->no_transaksi;
        $svc->deleteSale($sale);

        return back()->with('success', "Faktur Penjualan {$no} dihapus.");
    }

    public function print(Sale $sale)
    {
        return Inertia::render('Penjualan/Print', [
            'title' => 'FAKTUR PENJUALAN',
            'doc' => $sale->load('customer', 'salesperson', 'warehouse', 'items.item:id,kode,nama', 'items.unit:id,kode'),
        ]);
    }

    private function validateSale(Request $r): array
    {
        return $r->validate([
            'tanggal' => ['required', 'date'],
            'customer_id' => ['required', 'exists:customers,id'],
            'salesperson_id' => ['nullable', 'exists:salespeople,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'sales_order_id' => ['nullable', 'exists:sales_orders,id'],
            'no_faktur_pajak' => ['nullable', 'string', 'max:60'],
            'keterangan' => ['nullable', 'string'],
            'cara_bayar' => ['required', Rule::in(['TUNAI', 'KREDIT', 'TRANSFER', 'EMONEY', 'BG_CEK'])],
            'tempo_hari' => ['nullable', 'integer', 'min:0'],
            'bayar' => ['nullable', 'numeric', 'min:0'],
            'bank_id' => ['nullable', 'exists:banks,id'],
            'e_money_id' => ['nullable', 'exists:e_moneys,id'],
            'no_bg' => ['nullable', 'string', 'max:80'],
            'tgl_jatuh_tempo_bg' => ['nullable', 'date'],
            'potongan' => ['nullable', 'numeric', 'min:0'],
            'pajak_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'biaya_lain' => ['nullable', 'numeric', 'min:0'],
        ] + $this->lineRules());
    }
}
