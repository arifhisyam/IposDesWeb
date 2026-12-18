<?php

namespace App\Http\Controllers\Penjualan;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PosHold;
use App\Models\Sale;
use App\Services\PointService;
use App\Services\SalesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PosController extends Controller
{
    use SalesConcerns;

    public function index(Request $r)
    {
        $q = Sale::with(['customer:id,kode,nama', 'salesperson:id,kode,nama', 'salesTeam.salesperson:id,kode,nama', 'creator:id,username', 'updater:id,username'])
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
            'kasir' => $r->user()?->username,
            'toko' => \App\Models\CompanyProfile::current()->letterhead()['nama'],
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
            // Pembayaran multi-metode (split payment) - atau cara_bayar tunggal lama.
            'payments' => ['nullable', 'array', 'max:8'],
            'payments.*.metode' => ['required_with:payments', Rule::in(['TUNAI', 'DEBIT', 'KREDIT', 'EMONEY', 'TRANSFER'])],
            'payments.*.jumlah' => ['required_with:payments', 'numeric', 'min:0'],
            'payments.*.bank_id' => ['nullable', 'exists:banks,id'],
            'payments.*.e_money_id' => ['nullable', 'exists:e_moneys,id'],
            'payments.*.no_ref' => ['nullable', 'string', 'max:80'],
            'cara_bayar' => ['nullable', Rule::in(['TUNAI', 'TRANSFER', 'EMONEY', 'BG_CEK'])],
            'bayar' => ['nullable', 'numeric', 'min:0'],
            'bank_id' => ['nullable', 'exists:banks,id'],
            'e_money_id' => ['nullable', 'exists:e_moneys,id'],
            'no_bg' => ['nullable', 'string', 'max:80'],
            'tgl_jatuh_tempo_bg' => ['nullable', 'date'],
            'sales' => ['nullable', 'array', 'max:'.SalesService::MAX_SALES],
            'sales.*.salesperson_id' => ['nullable', 'integer', 'exists:salespeople,id'],
            'sales.*.porsi_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'kredit' => ['nullable', 'numeric', 'min:0'],
            'cetak' => ['nullable', 'boolean'],
            'tukar_poin' => ['nullable', 'numeric', 'min:0'],
            'hold_id' => ['nullable', 'integer'],
            'lines.*.tukar_poin' => ['nullable', 'boolean'],
        ] + $this->notaRules() + $this->lineRules());

        // Tanpa payments maupun cara_bayar = tidak ada uang diterima (bukan "uang pas"): wajib lunas dari poin/DP, selain itu ditolak.
        if (! isset($d['payments']) && empty($d['cara_bayar'])) {
            $d['payments'] = [];
        }

        $sale = DB::transaction(function () use ($svc, $d, $r) {
            $sale = $svc->createSale($d + ['kantor' => $this->kantor($r), 'channel' => 'KASIR'], $r->user()?->id);
            if (! empty($d['hold_id'])) {
                PosHold::whereKey($d['hold_id'])->delete();
            }

            return $sale;
        });

        return redirect()->route('penjualan.kasir.receipt', ['sale' => $sale, 'auto' => ($d['cetak'] ?? true) ? 1 : 0])
            ->with('success', "Transaksi Kasir {$sale->no_transaksi} selesai.");
    }

    public function destroy(Sale $sale, SalesService $svc)
    {
        abort_unless($sale->channel === 'KASIR', 404);
        $no = $sale->no_transaksi;
        $svc->deleteSale($sale);

        return back()->with('success', "Transaksi Kasir {$no} dihapus.");
    }

    /** Pengaturan Mini Printer & Kasir (Fase 8B) untuk struk. */
    private function printerSettings(): array
    {
        $s = app(\App\Services\AppSettingService::class);
        $path = $s->get('printer_logo_path');

        return [
            'lebar' => (int) $s->get('printer_lebar'), 'header' => $s->get('printer_header'), 'footer' => $s->get('printer_footer'),
            'catatan' => $s->get('printer_catatan'), 'copies' => (int) $s->get('printer_copies'), 'autoCut' => (bool) $s->get('printer_auto_cut'),
            'cashdrawer' => (bool) $s->get('printer_cashdrawer'), 'barisKosong' => (int) $s->get('printer_baris_kosong'),
            'labelPembulatan' => $s->get('printer_label_pembulatan'),
            'logo' => $path ? \Illuminate\Support\Facades\Storage::disk('public')->url($path) : null,
        ];
    }

    public function receipt(Request $r, Sale $sale)
    {
        return Inertia::render('Penjualan/Kasir/Receipt', [
            'doc' => $sale->load(
                'customer:id,kode,nama,total_poin', 'salesperson:id,kode,nama', 'salesTeam.salesperson:id,kode,nama',
                'warehouse', 'creator:id,username', 'items.item:id,kode,nama', 'items.unit:id,kode',
                'payments.bank:id,kode,nama_bank', 'payments.eMoney:id,kode',
            ),
            'toko' => \App\Models\CompanyProfile::current()->letterhead()['nama'],
            'printer' => $this->printerSettings(),
            'auto' => $r->boolean('auto'),
        ]);
    }

    // ------------------------------------------------------------------ Hold / Recall (pending cart)

    public function holdIndex()
    {
        return PosHold::with('customer:id,kode,nama', 'user:id,username')
            ->orderByDesc('id')->limit(50)
            ->get(['id', 'kode', 'user_id', 'customer_id', 'label', 'total', 'jumlah_item', 'created_at']);
    }

    public function holdStore(Request $r)
    {
        $d = $r->validate([
            'label' => ['nullable', 'string', 'max:120'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'total' => ['nullable', 'numeric', 'min:0'],
            'payload' => ['required', 'array'],
            'payload.cart' => ['required', 'array', 'min:1', 'max:300'],
        ]);
        $payload = $r->input('payload'); // seluruh isi keranjang apa adanya (pelanggan, sales, diskon, dll.)
        if (strlen(json_encode($payload)) > 200000) {
            abort(422, 'Transaksi pending terlalu besar.');
        }

        $hold = PosHold::create([
            'kode' => 'HLD-'.now()->format('ymdHis').'-'.random_int(100, 999),
            'user_id' => $r->user()?->id,
            'customer_id' => $d['customer_id'] ?? null,
            'warehouse_id' => $d['warehouse_id'] ?? null,
            'label' => $d['label'] ?? null,
            'total' => $d['total'] ?? 0,
            'jumlah_item' => count($payload['cart']),
            'payload' => $payload,
        ]);

        return response()->json(['id' => $hold->id, 'kode' => $hold->kode]);
    }

    /** Panggil kembali: payload dikembalikan lalu pending dihapus (atomik, aman bila dua kasir memanggil bersamaan). */
    public function holdRecall(PosHold $hold)
    {
        return DB::transaction(function () use ($hold) {
            $h = PosHold::lockForUpdate()->find($hold->id);
            abort_unless($h, 404, 'Transaksi pending sudah dipanggil atau dihapus.');
            $payload = $h->payload;
            $h->delete();

            return response()->json(['kode' => $h->kode, 'label' => $h->label, 'payload' => $payload]);
        });
    }

    public function holdDestroy(PosHold $hold)
    {
        $hold->delete();

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ Point pelanggan di kasir

    public function pointInfo(Customer $customer, PointService $points)
    {
        return $points->info($customer->refresh());
    }

    // ------------------------------------------------------------------ Customer Display (layar kedua)

    public function customerDisplay(Request $r)
    {
        return Inertia::render('Penjualan/Kasir/CustomerDisplay', [
            'terminal' => $this->terminalId($r),
            'toko' => \App\Models\CompanyProfile::current()->letterhead()['nama'],
        ]);
    }

    /** Fallback sinkronisasi lintas komputer: kasir menaruh state terakhir, layar kedua polling. */
    public function displayState(Request $r)
    {
        return response()->json(Cache::get($this->displayKey($r)) ?? ['stage' => 'idle', 'ts' => 0]);
    }

    public function displayPush(Request $r)
    {
        $state = $r->validate(['state' => ['required', 'array']])['state'];
        if (strlen(json_encode($state)) > 30000) {
            abort(422, 'State customer display terlalu besar.');
        }
        $state['ts'] = (int) round(microtime(true) * 1000);
        Cache::put($this->displayKey($r), $state, now()->addHours(12));

        return response()->json(['ts' => $state['ts']]);
    }

    private function terminalId(Request $r): string
    {
        $t = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $r->input('terminal', $r->query('terminal', 'KASIR1')));

        return substr($t ?: 'KASIR1', 0, 30);
    }

    private function displayKey(Request $r): string
    {
        return 'pos:display:'.$this->terminalId($r);
    }
}
