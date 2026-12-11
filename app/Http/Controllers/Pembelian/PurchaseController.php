<?php

namespace App\Http\Controllers\Pembelian;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Services\PurchasingService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PurchaseController extends Controller
{
    use Concerns;

    public function __construct(private PurchasingService $svc) {}

    public function index(Request $r)
    {
        $q = Purchase::with('supplier:id,kode,nama')->where('is_saldo_awal', false);

        return Inertia::render('Pembelian/Beli/Index', [
            'rows' => $this->listQuery($q, $r, ['no_transaksi', 'keterangan'], ['tanggal', 'no_transaksi', 'total', 'sisa_hutang'])->paginate(50)->withQueryString(),
            'filters' => $r->only('q', 'hari', 'gudang', 'urut', 'arah') + ['hari' => $r->query('hari', 7)],
        ] + $this->lookups());
    }

    public function create(Request $r)
    {
        return Inertia::render('Pembelian/Beli/Form', [
            'doc' => null, 'nextNo' => $this->nextNo('BL', $r), 'kantor' => $this->kantor($r), 'fromPo' => $r->query('po'),
        ] + $this->lookups());
    }

    public function store(Request $r)
    {
        $this->svc->createPurchase($this->validated($r), $r->user()?->id);

        return redirect()->route('pembelian.beli.index')->with('success', 'Pembelian tersimpan.');
    }

    public function edit(Purchase $purchase)
    {
        abort_if($purchase->is_saldo_awal, 404);
        return Inertia::render('Pembelian/Beli/Form', [
            'doc' => $purchase->load('items.item:id,kode,nama,is_serial,base_unit_id', 'items.unit:id,kode'),
            'nextNo' => $purchase->no_transaksi, 'kantor' => $purchase->kantor, 'fromPo' => null,
        ] + $this->lookups());
    }

    public function update(Request $r, Purchase $purchase)
    {
        abort_if($purchase->is_saldo_awal, 404);
        $this->svc->updatePurchase($purchase, $this->validated($r), $r->user()?->id);

        return redirect()->route('pembelian.beli.index')->with('success', 'Pembelian diperbarui.');
    }

    public function destroy(Purchase $purchase)
    {
        abort_if($purchase->is_saldo_awal, 404);
        $this->svc->deletePurchase($purchase);

        return back()->with('success', 'Pembelian dihapus.');
    }

    public function print(Purchase $purchase)
    {
        return Inertia::render('Pembelian/Print', [
            'title' => 'FAKTUR PEMBELIAN', 'doc' => $purchase->load('supplier', 'warehouse', 'items.item:id,kode,nama', 'items.unit:id,kode'),
        ]);
    }

    private function validated(Request $r): array
    {
        return $r->validate([
            'tanggal' => ['required', 'date'], 'supplier_id' => ['required', 'exists:suppliers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'], 'purchase_order_id' => ['nullable', 'exists:purchase_orders,id'],
            'keterangan' => ['nullable', 'string', 'max:255'], 'tempo_hari' => ['nullable', 'integer', 'min:0'],
            'potongan' => ['nullable', 'numeric', 'min:0'], 'pajak_persen' => ['nullable', 'numeric', 'between:0,100'],
            'biaya_lain' => ['nullable', 'numeric', 'min:0'],
            'cara_bayar' => ['required', 'in:TUNAI,KREDIT,TRANSFER,EMONEY,BG_CEK'], 'bayar' => ['nullable', 'numeric', 'min:0'],
            'dp_po' => ['nullable', 'numeric', 'min:0'],
            'bank_id' => ['nullable', 'required_if:cara_bayar,TRANSFER,BG_CEK', 'exists:banks,id'],
            'e_money_id' => ['nullable', 'required_if:cara_bayar,EMONEY', 'exists:e_moneys,id'],
            'no_bg' => ['nullable', 'required_if:cara_bayar,BG_CEK', 'string', 'max:40'], 'tgl_jatuh_tempo_bg' => ['nullable', 'date'],
        ] + $this->lineRules()) + ['kantor' => $this->kantor($r)];
    }
}
