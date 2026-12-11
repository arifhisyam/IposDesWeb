<?php

namespace App\Http\Controllers\Pembelian;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Services\PurchasingService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PurchaseOrderController extends Controller
{
    use Concerns;

    public function __construct(private PurchasingService $svc) {}

    public function index(Request $r)
    {
        $q = PurchaseOrder::with('supplier:id,kode,nama')->withSum('items as jumlah_pesan', 'qty_base')->withSum('items as jumlah_terima', 'qty_diterima_base');

        return Inertia::render('Pembelian/PO/Index', [
            'rows' => $this->listQuery($q, $r, ['no_transaksi', 'keterangan'], ['tanggal', 'no_transaksi', 'total', 'status'])->paginate(50)->withQueryString(),
            'filters' => $r->only('q', 'hari', 'gudang', 'urut', 'arah') + ['hari' => $r->query('hari', 7)],
        ] + $this->lookups());
    }

    public function create(Request $r)
    {
        return Inertia::render('Pembelian/PO/Form', ['doc' => null, 'nextNo' => $this->nextNo('PO', $r), 'kantor' => $this->kantor($r)] + $this->lookups());
    }

    public function store(Request $r)
    {
        $this->svc->savePO($this->validated($r), $r->user()?->id);

        return redirect()->route('pembelian.po.index')->with('success', 'Pesanan pembelian tersimpan.');
    }

    public function edit(Request $r, PurchaseOrder $po)
    {
        return Inertia::render('Pembelian/PO/Form', [
            'doc' => $po->load('items.item:id,kode,nama,is_serial,base_unit_id', 'items.unit:id,kode'),
            'nextNo' => $po->no_transaksi, 'kantor' => $po->kantor,
        ] + $this->lookups());
    }

    public function update(Request $r, PurchaseOrder $po)
    {
        $this->svc->savePO($this->validated($r), $r->user()?->id, $po);

        return redirect()->route('pembelian.po.index')->with('success', 'Pesanan pembelian diperbarui.');
    }

    public function destroy(PurchaseOrder $po)
    {
        $this->svc->cancelPO($po);

        return back()->with('success', 'Pesanan pembelian dibatalkan.');
    }

    public function print(PurchaseOrder $po)
    {
        return Inertia::render('Pembelian/Print', [
            'title' => 'PESANAN PEMBELIAN', 'doc' => $po->load('supplier', 'warehouse', 'items.item:id,kode,nama', 'items.unit:id,kode'),
        ]);
    }

    private function validated(Request $r): array
    {
        return $r->validate([
            'tanggal' => ['required', 'date'], 'tgl_kirim' => ['nullable', 'date'],
            'supplier_id' => ['required', 'exists:suppliers,id'], 'warehouse_id' => ['required', 'exists:warehouses,id'],
            'keterangan' => ['nullable', 'string', 'max:255'], 'potongan' => ['nullable', 'numeric', 'min:0'],
            'pajak_persen' => ['nullable', 'numeric', 'between:0,100'], 'biaya_lain' => ['nullable', 'numeric', 'min:0'],
        ] + $this->lineRules()) + ['kantor' => $this->kantor($r)];
    }
}
