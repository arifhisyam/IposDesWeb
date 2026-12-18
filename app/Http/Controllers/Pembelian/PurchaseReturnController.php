<?php

namespace App\Http\Controllers\Pembelian;

use App\Http\Controllers\Controller;
use App\Models\PurchaseReturn;
use App\Services\PurchasingService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PurchaseReturnController extends Controller
{
    use Concerns;

    public function __construct(private PurchasingService $svc) {}

    public function index(Request $r)
    {
        $q = PurchaseReturn::with('supplier:id,kode,nama');

        return Inertia::render('Pembelian/Retur/Index', [
            'rows' => $this->listQuery($q, $r, ['no_transaksi', 'keterangan'], ['tanggal', 'no_transaksi', 'total'])->paginate(50)->withQueryString(),
            'filters' => $r->only('q', 'hari', 'gudang', 'urut', 'arah') + ['hari' => $r->query('hari', 7)],
        ] + $this->lookups());
    }

    public function create(Request $r)
    {
        return Inertia::render('Pembelian/Retur/Form', ['doc' => null, 'nextNo' => $this->nextNo('RB', $r), 'kantor' => $this->kantor($r)] + $this->lookups());
    }

    public function store(Request $r)
    {
        $this->svc->createReturn($this->validated($r), $r->user()?->id);

        return redirect()->route('pembelian.retur.index')->with('success', 'Retur pembelian tersimpan.');
    }

    public function edit(PurchaseReturn $retur)
    {
        return Inertia::render('Pembelian/Retur/Form', [
            'doc' => $retur->load('items.item:id,kode,nama,is_serial,base_unit_id', 'items.unit:id,kode'),
            'nextNo' => $retur->no_transaksi, 'kantor' => $retur->kantor,
        ] + $this->lookups());
    }

    public function update(Request $r, PurchaseReturn $retur)
    {
        $this->svc->updateReturn($retur, $this->validated($r), $r->user()?->id);

        return redirect()->route('pembelian.retur.index')->with('success', 'Retur pembelian diperbarui.');
    }

    public function destroy(PurchaseReturn $retur)
    {
        $this->svc->deleteReturn($retur);

        return back()->with('success', 'Retur pembelian dihapus.');
    }

    public function print(PurchaseReturn $retur)
    {
        return Inertia::render('Pembelian/Print', [
            'title' => 'RETUR PEMBELIAN', 'doc' => $retur->load('supplier', 'warehouse', 'items.item:id,kode,nama', 'items.unit:id,kode'),
        ]);
    }

    private function validated(Request $r): array
    {
        return $r->validate([
            'tanggal' => ['required', 'date'], 'supplier_id' => ['required', 'exists:suppliers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'], 'purchase_id' => ['nullable', 'exists:purchases,id'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'potongan' => ['nullable', 'numeric', 'min:0'], 'pajak_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'biaya_lain' => ['nullable', 'numeric', 'min:0'],
            'cara_pengembalian' => ['nullable', 'in:HUTANG,TUNAI,TRANSFER'],
            'bank_id' => ['nullable', 'required_if:cara_pengembalian,TRANSFER', 'exists:banks,id'],
        ] + $this->lineRules()) + ['kantor' => $this->kantor($r)];
    }
}
