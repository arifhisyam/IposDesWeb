<?php

namespace App\Http\Controllers\Pembelian;

use App\Http\Controllers\Controller;
use App\Models\DebtPayment;
use App\Services\PurchasingService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DebtPaymentController extends Controller
{
    use Concerns;

    public function __construct(private PurchasingService $svc) {}

    public function index(Request $r)
    {
        $q = DebtPayment::with('supplier:id,kode,nama');
        if ($k = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('no_transaksi', 'like', "%{$k}%")->orWhere('no_bg', 'like', "%{$k}%")->orWhere('keterangan', 'like', "%{$k}%")
                ->orWhereHas('supplier', fn ($s) => $s->where('nama', 'like', "%{$k}%")));
        }
        if ((int) $r->query('hari', 7) > 0) {
            $q->whereDate('tanggal', '>=', now()->subDays((int) $r->query('hari', 7))->toDateString());
        }
        $sort = in_array($r->query('urut'), ['tanggal', 'no_transaksi', 'total'], true) ? $r->query('urut') : 'tanggal';

        return Inertia::render('Pembelian/Hutang/Index', [
            'rows' => $q->orderBy($sort, $r->query('arah') === 'asc' ? 'asc' : 'desc')->orderByDesc('id')->paginate(50)->withQueryString(),
            'filters' => $r->only('q', 'hari', 'urut', 'arah') + ['hari' => $r->query('hari', 7)],
        ]);
    }

    public function create(Request $r)
    {
        return Inertia::render('Pembelian/Hutang/Form', ['doc' => null, 'nextNo' => $this->nextNo('BH', $r), 'kantor' => $this->kantor($r)] + $this->lookups());
    }

    public function store(Request $r)
    {
        $this->svc->makePayment($this->validated($r), $r->user()?->id);

        return redirect()->route('pembelian.hutang.index')->with('success', 'Pembayaran hutang tersimpan.');
    }

    public function edit(DebtPayment $payment)
    {
        abort_if($payment->source_purchase_id, 403, 'Pembayaran otomatis dari faktur diubah melalui faktur pembelian.');

        return Inertia::render('Pembelian/Hutang/Form', [
            'doc' => $payment->load('items.purchase:id,no_transaksi,tanggal,total'), 'nextNo' => $payment->no_transaksi, 'kantor' => $payment->kantor,
        ] + $this->lookups());
    }

    public function update(Request $r, DebtPayment $payment)
    {
        abort_if($payment->source_purchase_id, 403);
        $this->svc->updatePayment($payment, $this->validated($r), $r->user()?->id);

        return redirect()->route('pembelian.hutang.index')->with('success', 'Pembayaran hutang diperbarui.');
    }

    public function destroy(DebtPayment $payment)
    {
        abort_if($payment->source_purchase_id, 403, 'Pembayaran otomatis dari faktur dihapus melalui faktur pembelian.');
        $this->svc->deletePayment($payment);

        return back()->with('success', 'Pembayaran hutang dihapus.');
    }

    public function print(DebtPayment $payment)
    {
        return Inertia::render('Pembelian/Print', [
            'title' => 'PEMBAYARAN HUTANG', 'doc' => $payment->load('supplier', 'items.purchase:id,no_transaksi,tanggal,total'),
        ]);
    }

    // ---- Status BG/Cek Hutang
    public function bgStatus(Request $r)
    {
        $q = DebtPayment::with('supplier:id,kode,nama')->where('cara_bayar', 'BG_CEK');
        if ($r->filled('supplier_id')) {
            $q->where('supplier_id', $r->query('supplier_id'));
        }
        if ($r->filled('nomor')) {
            $q->where(fn ($w) => $w->where('no_bg', 'like', '%'.$r->query('nomor').'%')->orWhere('no_transaksi', 'like', '%'.$r->query('nomor').'%'));
        }
        if ($r->query('status') === 'Jatuh Tempo') {
            $q->where('status', 'Pending')->whereDate('tgl_jatuh_tempo_bg', '<=', now()->toDateString());
        } elseif ($r->filled('status')) {
            $q->where('status', $r->query('status'));
        }

        return Inertia::render('Pembelian/Hutang/StatusBg', [
            'rows' => $q->orderByRaw("CASE status WHEN 'Pending' THEN 0 ELSE 1 END")->orderByDesc('tanggal')->limit(500)->get(),
            'filters' => $r->only('supplier_id', 'nomor', 'status'),
        ] + $this->lookups());
    }

    public function updateBgStatus(Request $r, DebtPayment $payment)
    {
        $d = $r->validate(['status' => ['required', 'in:Cair,Tolak,Batal'], 'tgl_cair' => ['nullable', 'date']]);
        $this->svc->setBgStatus($payment, $d['status'], $d['tgl_cair'] ?? null, $r->user()?->id);

        return back()->with('success', "BG/Cek {$payment->no_bg} ditandai {$d['status']}.");
    }

    /** Simpan perubahan status beberapa BG/Cek sekaligus (tombol Simpan di layar Status BG/Cek). */
    public function updateBgBatch(Request $r)
    {
        $d = $r->validate([
            'updates' => ['required', 'array', 'min:1'],
            'updates.*.id' => ['required', 'integer', 'exists:debt_payments,id'],
            'updates.*.status' => ['required', 'in:Cair,Tolak,Batal'],
            'updates.*.tgl_cair' => ['nullable', 'date'],
        ]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($d, $r) {
            foreach ($d['updates'] as $u) {
                $this->svc->setBgStatus(DebtPayment::findOrFail($u['id']), $u['status'], $u['tgl_cair'] ?? null, $r->user()?->id);
            }
        });

        return back()->with('success', count($d['updates']).' status BG/Cek tersimpan.');
    }

    private function validated(Request $r): array
    {
        return $r->validate([
            'tanggal' => ['required', 'date'], 'supplier_id' => ['required', 'exists:suppliers,id'],
            'cara_bayar' => ['required', 'in:TUNAI,TRANSFER,EMONEY,BG_CEK'],
            'bank_id' => ['nullable', 'required_if:cara_bayar,TRANSFER,BG_CEK', 'exists:banks,id'],
            'e_money_id' => ['nullable', 'required_if:cara_bayar,EMONEY', 'exists:e_moneys,id'],
            'no_bg' => ['nullable', 'required_if:cara_bayar,BG_CEK', 'string', 'max:40'], 'tgl_jatuh_tempo_bg' => ['nullable', 'date'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.purchase_id' => ['required', 'exists:purchases,id'], 'allocations.*.jumlah' => ['required', 'numeric', 'min:0'],
        ]) + ['kantor' => $this->kantor($r)];
    }
}
