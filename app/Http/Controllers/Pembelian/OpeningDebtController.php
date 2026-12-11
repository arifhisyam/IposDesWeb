<?php

namespace App\Http\Controllers\Pembelian;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Services\PurchasingService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Saldo Awal Hutang: hutang supplier sebelum memakai aplikasi, dicatat per faktur
 * supaya bisa dilunasi (sebagian/lunas, tunai/transfer/BG) di Pembayaran Hutang.
 */
class OpeningDebtController extends Controller
{
    use Concerns;

    public function __construct(private PurchasingService $svc) {}

    public function index(Request $r)
    {
        $q = Purchase::with('supplier:id,kode,nama')->where('is_saldo_awal', true);
        if ($k = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('no_transaksi', 'like', "%{$k}%")->orWhere('no_faktur_supplier', 'like', "%{$k}%")
                ->orWhere('keterangan', 'like', "%{$k}%")
                ->orWhereHas('supplier', fn ($s) => $s->where('nama', 'like', "%{$k}%")->orWhere('kode', 'like', "%{$k}%")));
        }
        if ($r->filled('supplier_id')) {
            $q->where('supplier_id', $r->query('supplier_id'));
        }

        return Inertia::render('Pembelian/SaldoAwalHutang', [
            'rows' => $q->orderBy('tanggal')->orderBy('id')->limit(1000)->get(),
            'filters' => $r->only('q', 'supplier_id'),
            'nextNo' => $this->nextNo('SH', $r),
        ] + $this->lookups());
    }

    public function store(Request $r)
    {
        $p = $this->svc->saveOpeningDebt($this->validated($r), $r->user()?->id);

        return back()->with('success', "Saldo awal hutang {$p->no_transaksi} tersimpan.");
    }

    public function update(Request $r, Purchase $purchase)
    {
        $p = $this->svc->saveOpeningDebt($this->validated($r), $r->user()?->id, $purchase);

        return back()->with('success', "Saldo awal hutang {$p->no_transaksi} diperbarui.");
    }

    public function destroy(Purchase $purchase)
    {
        $this->svc->deleteOpeningDebt($purchase);

        return back()->with('success', 'Saldo awal hutang dihapus.');
    }

    private function validated(Request $r): array
    {
        return $r->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'], 'tanggal' => ['required', 'date'],
            'jatuh_tempo' => ['nullable', 'date', 'after_or_equal:tanggal'], 'no_faktur_supplier' => ['nullable', 'string', 'max:40'],
            'total' => ['required', 'numeric', 'gt:0'], 'keterangan' => ['nullable', 'string', 'max:255'],
        ]) + ['kantor' => $this->kantor($r)];
    }
}
