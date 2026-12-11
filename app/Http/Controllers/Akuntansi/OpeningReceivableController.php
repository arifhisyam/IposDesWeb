<?php

namespace App\Http\Controllers\Akuntansi;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Sale;
use App\Services\DocumentNumberService;
use App\Services\SalesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Saldo Awal Piutang: piutang pelanggan sebelum memakai aplikasi, dicatat per faktur
 * (nomor SP) supaya bisa dilunasi lewat Pembayaran Piutang (tunai/transfer/BG).
 */
class OpeningReceivableController extends Controller
{
    public function __construct(private readonly SalesService $svc) {}

    public function index(Request $r): Response
    {
        $q = Sale::query()->with('customer:id,kode,nama')->where('is_saldo_awal', true);
        if ($k = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('no_transaksi', 'like', "%{$k}%")->orWhere('no_faktur_ref', 'like', "%{$k}%")
                ->orWhere('keterangan', 'like', "%{$k}%")
                ->orWhereHas('customer', fn ($c) => $c->where('nama', 'like', "%{$k}%")->orWhere('kode', 'like', "%{$k}%")));
        }
        if ($r->filled('customer_id')) {
            $q->where('customer_id', $r->query('customer_id'));
        }

        $user = $r->user();

        return Inertia::render('Akuntansi/SaldoAwalPiutang', [
            'rows' => $q->orderBy('tanggal')->orderBy('id')->limit(1000)->get(),
            'filters' => $r->only('q', 'customer_id'),
            'nextNo' => app(DocumentNumberService::class)->peek('SP', $this->kantor($r)),
            'customers' => Customer::query()->orderBy('kode')->get(['id', 'kode', 'nama', 'jatuh_tempo_hari']),
            'can' => [
                'create' => (bool) $user?->hasPermission('akuntansi.saldo_awal', 'create'),
                'edit' => (bool) $user?->hasPermission('akuntansi.saldo_awal', 'edit'),
                'delete' => (bool) $user?->hasPermission('akuntansi.saldo_awal', 'delete'),
            ],
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        $s = $this->svc->saveOpeningReceivable($this->validated($r), $r->user()?->id);

        return back()->with('success', "Saldo awal piutang {$s->no_transaksi} tersimpan.");
    }

    public function update(Request $r, Sale $sale): RedirectResponse
    {
        $s = $this->svc->saveOpeningReceivable($this->validated($r), $r->user()?->id, $sale);

        return back()->with('success', "Saldo awal piutang {$s->no_transaksi} diperbarui.");
    }

    public function destroy(Sale $sale): RedirectResponse
    {
        $this->svc->deleteOpeningReceivable($sale);

        return back()->with('success', 'Saldo awal piutang dihapus.');
    }

    private function kantor(Request $r): string
    {
        return $r->user()?->location_code ?: 'UTM';
    }

    private function validated(Request $r): array
    {
        return $r->validate([
            'customer_id' => ['required', 'exists:customers,id'], 'tanggal' => ['required', 'date'],
            'jatuh_tempo' => ['nullable', 'date', 'after_or_equal:tanggal'], 'no_faktur_ref' => ['nullable', 'string', 'max:40'],
            'total' => ['required', 'numeric', 'gt:0'], 'keterangan' => ['nullable', 'string', 'max:255'],
        ]) + ['kantor' => $this->kantor($r)];
    }
}
