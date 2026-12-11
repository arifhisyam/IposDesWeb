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
        $q = Sale::with(['customer:id,kode,nama', 'salesperson:id,kode,nama', 'salesTeam.salesperson:id,kode,nama', 'creator:id,username', 'updater:id,username'])
            ->where('channel', 'BACKOFFICE')
            ->where('is_saldo_awal', false);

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
        abort_if($sale->is_saldo_awal, 404);
        return Inertia::render('Penjualan/Jual/Form', [
            'doc' => $sale->load(
                'items.item:id,kode,nama,is_serial,base_unit_id,image_path,tipe', 'items.unit:id,kode',
                'salesTeam:id,sale_id,salesperson_id,urutan,porsi_persen,komisi', 'salesOrder:id,no_transaksi,dp,dp_terpakai',
            ),
        ] + $this->lookups());
    }

    public function update(Request $r, Sale $sale, SalesService $svc)
    {
        abort_if($sale->is_saldo_awal, 404);
        $d = $this->validateSale($r);
        $updated = $svc->updateSale($sale, $d + ['kantor' => $this->kantor($r), 'channel' => $sale->channel], $r->user()?->id);

        return redirect()->route('penjualan.jual.edit', $updated)->with('success', "Faktur Penjualan {$updated->no_transaksi} diperbarui.");
    }

    public function destroy(Sale $sale, SalesService $svc)
    {
        abort_if($sale->is_saldo_awal, 404);
        $no = $sale->no_transaksi;
        $svc->deleteSale($sale);

        return back()->with('success', "Faktur Penjualan {$no} dihapus.");
    }

    public function print(Sale $sale)
    {
        return Inertia::render('Penjualan/Print', [
            'title' => 'FAKTUR PENJUALAN',
            'doc' => $sale->load('customer', 'salesperson', 'warehouse', 'salesTeam.salesperson:id,kode,nama', 'salesOrder:id,no_transaksi', 'items.item:id,kode,nama', 'items.unit:id,kode'),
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
            'dp_so' => ['nullable', 'numeric', 'min:0'],
            'sales' => ['nullable', 'array', 'max:'.SalesService::MAX_SALES],
            'sales.*.salesperson_id' => ['nullable', 'integer', 'exists:salespeople,id'],
            'sales.*.porsi_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ] + $this->notaRules() + $this->lineRules());
    }
}
