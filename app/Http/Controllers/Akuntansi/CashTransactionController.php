<?php

namespace App\Http\Controllers\Akuntansi;

use App\Services\AccountAccessService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Akuntansi\CashTransactionRequest;
use App\Models\Account;
use App\Models\CashTransaction;
use App\Services\CashTransactionService;
use App\Services\DocumentNumberService;
use Illuminate\Support\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Daftar & Form Kas Masuk / Kas Keluar / Kas Transfer (satu controller, dibedakan oleh `jenis`). */
class CashTransactionController extends Controller
{
    private const META = [
        CashTransaction::MASUK => ['title' => 'Daftar Kas Masuk', 'form' => 'Kas Masuk', 'akun' => 'Masuk ke Akun', 'base' => '/akuntansi/kas-masuk'],
        CashTransaction::KELUAR => ['title' => 'Daftar Kas Keluar', 'form' => 'Kas Keluar', 'akun' => 'Keluar dari Akun', 'base' => '/akuntansi/kas-keluar'],
        CashTransaction::TRANSFER => ['title' => 'Daftar Kas Transfer', 'form' => 'Kas Transfer', 'akun' => 'Trf dari Akun', 'base' => '/akuntansi/kas-transfer'],
    ];

    public function __construct(
        private readonly CashTransactionService $service,
        private readonly DocumentNumberService $numbers,
        private readonly AccountAccessService $access,
    ) {}

    private function meta(string $jenis): array
    {
        return self::META[$jenis] ?? abort(404);
    }

    private function can(Request $request): array
    {
        $u = $request->user();

        return [
            'create' => (bool) $u?->hasPermission('akuntansi.kas', 'create'),
            'edit' => (bool) $u?->hasPermission('akuntansi.kas', 'edit'),
            'delete' => (bool) $u?->hasPermission('akuntansi.kas', 'delete'),
        ];
    }

    public function index(Request $request, string $jenis): Response
    {
        $meta = $this->meta($jenis);
        $hari = $request->has('hari') ? (int) $request->query('hari') : 7;
        $urut = in_array($request->query('urut'), ['tanggal', 'no_transaksi'], true) ? $request->query('urut') : 'tanggal';
        $arah = $request->query('arah') === 'asc' ? 'asc' : 'desc';
        $q = trim((string) $request->query('q'));

        $rows = CashTransaction::query()->where('jenis', $jenis)
            ->with(['account:kode,nama', 'creator:id,username', 'updater:id,username'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('no_transaksi', 'like', "%{$q}%")
                ->orWhere('keterangan', 'like', "%{$q}%")->orWhere('account_kode', 'like', "%{$q}%")))
            ->when(($boleh = $this->access->allowedCodes($request->user())) !== null, fn ($w) => $w->whereIn('account_kode', $boleh))
            ->when($hari > 0, fn ($w) => $w->where('tanggal', '>=', now()->subDays($hari)->toDateString()))
            ->orderBy($urut, $arah)->orderByDesc('id')
            ->paginate(50)->withQueryString()
            ->through(fn (CashTransaction $t) => [
                'id' => $t->id,
                'no_transaksi' => $t->no_transaksi,
                'tanggal' => $t->tanggal?->format('d/m/Y'),
                'akun' => $t->account_kode.' - '.($t->account?->nama ?? ''),
                'keterangan' => $t->keterangan,
                'mata_uang' => $t->mata_uang,
                'jumlah' => number_format($t->total, 2, ',', '.'),
                'user_buat' => $t->creator?->username,
                'user_ubah' => $t->updater?->username,
            ]);

        return Inertia::render('Akuntansi/Kas/Index', [
            'jenis' => $jenis, 'title' => $meta['title'], 'akunLabel' => $meta['akun'], 'base' => $meta['base'],
            'rows' => $rows,
            'filters' => ['q' => $q, 'hari' => $hari, 'urut' => $urut, 'arah' => $arah],
            'can' => $this->can($request),
        ]);
    }

    public function create(Request $request, string $jenis): Response
    {
        return $this->form($request, $jenis, null);
    }

    public function edit(Request $request, CashTransaction $transaction, string $jenis): Response
    {
        abort_unless($transaction->jenis === $jenis, 404);

        return $this->form($request, $jenis, $transaction->load(['lines']));
    }

    public function store(CashTransactionRequest $request, string $jenis): RedirectResponse
    {
        $meta = $this->meta($jenis);
        $tx = $this->service->save($jenis, $request->validated(), $request->user());

        return redirect("{$meta['base']}/{$tx->id}/edit")->with('success', "{$meta['form']} {$tx->no_transaksi} berhasil disimpan.");
    }

    public function update(CashTransactionRequest $request, CashTransaction $transaction, string $jenis): RedirectResponse
    {
        $meta = $this->meta($jenis);
        abort_unless($transaction->jenis === $jenis, 404);
        $tx = $this->service->save($jenis, $request->validated(), $request->user(), $transaction);

        return redirect("{$meta['base']}/{$tx->id}/edit")->with('success', "{$meta['form']} {$tx->no_transaksi} berhasil diperbarui.");
    }

    public function destroy(Request $request, CashTransaction $transaction, string $jenis): RedirectResponse
    {
        $meta = $this->meta($jenis);
        abort_unless($transaction->jenis === $jenis, 404);
        $no = $transaction->no_transaksi;
        $this->access->abortUnlessAllowed($request->user(), array_filter([$transaction->account_kode, $transaction->account_tujuan]));
        $this->service->delete($transaction);

        $target = $request->input('from') === 'form' ? "{$meta['base']}/baru" : $meta['base'];

        return redirect($target)->with('success', "{$meta['form']} {$no} berhasil dihapus.");
    }

    private function form(Request $request, string $jenis, ?CashTransaction $tx): Response
    {
        $meta = $this->meta($jenis);
        $names = Account::query()->detail()->orderBy('kode')->pluck('nama', 'kode');
        if ($tx) {
            $this->access->abortUnlessAllowed($request->user(), array_filter([$tx->account_kode, $tx->account_tujuan]));
        }
        $boleh = $this->access->allowedCodes($request->user());
        $names = $boleh === null ? $names : $names->only($boleh);
        $cash = collect($this->service->cashAccountCodes())->filter(fn ($k) => $boleh === null || in_array($k, $boleh, true))->map(fn ($k) => ['kode' => $k, 'nama' => $names[$k] ?? ''])->values();

        return Inertia::render('Akuntansi/Kas/Form', [
            'jenis' => $jenis, 'title' => $meta['form'], 'listTitle' => $meta['title'], 'base' => $meta['base'],
            'transaction' => $tx ? [
                'id' => $tx->id, 'no_transaksi' => $tx->no_transaksi, 'tanggal' => $tx->tanggal->toDateString(),
                'account_kode' => $tx->account_kode, 'account_tujuan' => $tx->account_tujuan, 'keterangan' => $tx->keterangan,
                'mata_uang' => $tx->mata_uang, 'total' => $tx->total,
                'lines' => $tx->lines->map(fn ($l) => ['account_kode' => $l->account_kode, 'keterangan' => $l->keterangan, 'jumlah' => $l->jumlah])->values(),
            ] : null,
            'nextNumber' => $tx ? null : $this->numbers->peek(CashTransactionService::PREFIX[$jenis], $request->user()?->location_code, Carbon::today()),
            'cashAccounts' => $cash,
            'accounts' => $names->map(fn ($n, $k) => ['kode' => $k, 'nama' => $n])->values(),
            'currentUser' => ['name' => $request->user()?->username, 'dept' => $request->user()?->location_code ?: 'UTM'],
            'can' => $this->can($request),
        ]);
    }
}
