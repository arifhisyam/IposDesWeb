<?php

namespace App\Http\Controllers\Penjualan;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Services\SalesService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PosController extends Controller
{
    use SalesConcerns;

    public function index(Request $r)
    {
        $q = Sale::with(['customer:id,kode,nama', 'salesperson:id,kode,nama', 'creator:id,username', 'updater:id,username'])
            ->where('channel', 'KASIR');

        if ($r->boolean('pending_only')) {
            $q->where('sisa_piutang', '>', 0);
        }

        $rows = $this->listQuery($q, $r, ['no_transaksi', 'keterangan'], ['no_transaksi', 'tanggal', 'total'])->get();

        return Inertia::render('Penjualan/Kasir/Index', [
            'rows' => $rows,
            'filters' => $r->all(),
            'warehouses' => $this->lookups()['warehouses'],
        ]);
    }

    public function terminal(Request $r)
    {
        return Inertia::render('Penjualan/Kasir/Terminal', [
            'nextNo' => $this->nextNo('KSR', $r),
        ] + $this->lookups());
    }

    public function store(Request $r, SalesService $svc)
    {
        $d = $r->validate([
            'tanggal' => ['required', 'date'],
            'customer_id' => ['required', 'exists:customers,id'],
            'salesperson_id' => ['nullable', 'exists:salespeople,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'keterangan' => ['nullable', 'string'],
            'cara_bayar' => ['required', Rule::in(['TUNAI', 'TRANSFER', 'EMONEY', 'BG_CEK'])],
            'bayar' => ['required', 'numeric', 'min:0'],
            'bank_id' => ['nullable', 'exists:banks,id'],
            'e_money_id' => ['nullable', 'exists:e_moneys,id'],
            'no_bg' => ['nullable', 'string', 'max:80'],
            'tgl_jatuh_tempo_bg' => ['nullable', 'date'],
            'potongan' => ['nullable', 'numeric', 'min:0'],
            'pajak_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'biaya_lain' => ['nullable', 'numeric', 'min:0'],
        ] + $this->lineRules());

        $sale = $svc->createSale($d + ['kantor' => $this->kantor($r), 'channel' => 'KASIR'], $r->user()?->id);

        return redirect()->route('penjualan.kasir.receipt', $sale)->with('success', "Transaksi Kasir {$sale->no_transaksi} selesai.");
    }

    public function receipt(Sale $sale)
    {
        return Inertia::render('Penjualan/Kasir/Receipt', [
            'doc' => $sale->load('customer', 'salesperson', 'warehouse', 'items.item:id,kode,nama', 'items.unit:id,kode'),
        ]);
    }
}
