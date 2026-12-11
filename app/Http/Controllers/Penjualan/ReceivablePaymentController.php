<?php

namespace App\Http\Controllers\Penjualan;

use App\Http\Controllers\Controller;
use App\Models\ReceivablePayment;
use App\Services\SalesService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ReceivablePaymentController extends Controller
{
    use SalesConcerns;

    public function index(Request $r)
    {
        $q = ReceivablePayment::with(['customer:id,kode,nama', 'creator:id,username', 'updater:id,username']);
        $rows = $this->listQuery($q, $r, ['no_transaksi', 'no_bg', 'keterangan'], ['no_transaksi', 'tanggal', 'total'])->get();

        return Inertia::render('Penjualan/Piutang/Index', [
            'rows' => $rows,
            'filters' => $r->all(),
        ]);
    }

    public function create(Request $r)
    {
        return Inertia::render('Penjualan/Piutang/Form', [
            'doc' => null,
            'nextNo' => $this->nextNo('PP', $r),
        ] + $this->lookups());
    }

    public function store(Request $r, SalesService $svc)
    {
        $d = $this->validatePayment($r);
        $pay = $svc->makePayment($d + ['kantor' => $this->kantor($r)], $r->user()?->id);

        return redirect()->route('penjualan.piutang.edit', $pay)->with('success', "Pembayaran Piutang {$pay->no_transaksi} disimpan.");
    }

    public function edit(ReceivablePayment $payment)
    {
        return Inertia::render('Penjualan/Piutang/Form', [
            'doc' => $payment->load('items.sale:id,no_transaksi,tanggal,jatuh_tempo,total,retur_total,terbayar,sisa_piutang'),
        ] + $this->lookups());
    }

    public function update(Request $r, ReceivablePayment $payment, SalesService $svc)
    {
        $d = $this->validatePayment($r);
        $svc->makePayment($d + ['kantor' => $this->kantor($r)], $r->user()?->id, $payment);

        return back()->with('success', "Pembayaran Piutang {$payment->no_transaksi} diperbarui.");
    }

    public function destroy(ReceivablePayment $payment, SalesService $svc)
    {
        $no = $payment->no_transaksi;
        $svc->deletePayment($payment);

        return back()->with('success', "Pembayaran Piutang {$no} dihapus.");
    }

    public function print(ReceivablePayment $payment)
    {
        return Inertia::render('Penjualan/Print', [
            'title' => 'BUKTI PEMBAYARAN PIUTANG',
            'doc' => $payment->load('customer', 'items.sale:id,no_transaksi,tanggal,total'),
        ]);
    }

    public function bgStatus(Request $r)
    {
        $q = ReceivablePayment::with('customer:id,kode,nama')
            ->where('cara_bayar', 'BG_CEK')
            ->orderByDesc('tanggal');

        if ($r->filled('customer_id')) {
            $q->where('customer_id', $r->query('customer_id'));
        }
        if ($r->filled('nomor')) {
            $q->where('no_bg', 'like', '%'.$r->query('nomor').'%');
        }

        $today = now()->toDateString();
        $rows = $q->get()->map(function ($p) use ($today) {
            // "Jatuh Tempo": BG/Cek belum diproses (Pending) yang tanggal jatuh temponya sudah tiba.
            $p->status_tampil = $p->status === 'Pending' && $p->tgl_jatuh_tempo_bg && $p->tgl_jatuh_tempo_bg->toDateString() <= $today
                ? 'Jatuh Tempo' : $p->status;

            return $p;
        });
        if ($r->filled('status')) {
            $rows = $rows->where('status_tampil', $r->query('status'))->values();
        }

        return Inertia::render('Penjualan/Piutang/StatusBg', [
            'rows' => $rows,
            'filters' => $r->all(),
            'customers' => $this->lookups()['customers'],
        ]);
    }

    public function updateBgStatus(Request $r, ReceivablePayment $payment, SalesService $svc)
    {
        $d = $r->validate([
            'status' => ['required', Rule::in(['Cair', 'Tolak'])],
            'tgl_cair' => ['nullable', 'date'],
        ]);
        $svc->setBgStatus($payment, $d['status'], $d['tgl_cair'] ?? null);

        return back()->with('success', "Status BG/Cek {$payment->no_bg} diubah menjadi {$d['status']}.");
    }

    private function validatePayment(Request $r): array
    {
        return $r->validate([
            'tanggal' => ['required', 'date'],
            'customer_id' => ['required', 'exists:customers,id'],
            'cara_bayar' => ['required', Rule::in(['TUNAI', 'TRANSFER', 'EMONEY', 'BG_CEK'])],
            'bank_id' => ['nullable', 'exists:banks,id'],
            'e_money_id' => ['nullable', 'exists:e_moneys,id'],
            'no_bg' => ['nullable', 'string', 'max:80'],
            'tgl_jatuh_tempo_bg' => ['nullable', 'date'],
            'keterangan' => ['nullable', 'string'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.sale_id' => ['required', 'exists:sales,id'],
            'allocations.*.jumlah' => ['required', 'numeric', 'min:0'],
        ]);
    }
}
