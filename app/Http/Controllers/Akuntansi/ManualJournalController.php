<?php

namespace App\Http\Controllers\Akuntansi;

use App\Services\AccountAccessService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Akuntansi\ManualJournalRequest;
use App\Models\Account;
use App\Models\Journal;
use App\Services\DocumentNumberService;
use App\Services\JournalPostingService;
use App\Services\ManualJournalService;
use Illuminate\Support\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Daftar Jurnal (semua jurnal manual dan otomatis, filter sumber) + Form Jurnal Umum manual.
 * Hanya jurnal manual (source_type = manual) yang dapat diubah/dihapus di sini.
 */
class ManualJournalController extends Controller
{
    private const BASE = '/akuntansi/jurnal';

    public function __construct(
        private readonly ManualJournalService $service,
        private readonly DocumentNumberService $numbers,
        private readonly AccountAccessService $access,
    ) {}

    public function index(Request $request): Response
    {
        $dari = $this->date($request->query('dari'), now()->startOfMonth());
        $sampai = $this->date($request->query('sampai'), now()->endOfMonth());
        $q = trim((string) $request->query('q'));
        $sumber = $request->query('sumber', '');

        $journals = Journal::query()
            ->with(['lines.account:kode,nama'])
            ->where('tanggal', '>=', $dari->toDateString())
            ->where('tanggal', '<', $sampai->copy()->addDay()->toDateString())
            ->when($sumber === 'manual', fn ($w) => $w->where('source_type', JournalPostingService::SRC_MANUAL))
            ->when($sumber === 'otomatis', fn ($w) => $w->where('source_type', '!=', JournalPostingService::SRC_MANUAL))
            ->when(! in_array($sumber, ['', 'manual', 'otomatis'], true), fn ($w) => $w->where('source_type', $sumber))
            ->when(($boleh = $this->access->allowedCodes($request->user())) !== null, fn ($w) => $w->whereHas('lines', fn ($l) => $l->whereIn('account_kode', $boleh)))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('no_transaksi', 'like', "%{$q}%")
                ->orWhere('keterangan', 'like', "%{$q}%")
                ->orWhereHas('lines', fn ($l) => $l->where('account_kode', 'like', "%{$q}%")->orWhere('keterangan', 'like', "%{$q}%"))))
            ->orderBy('tanggal')->orderBy('id')
            ->paginate(25)->withQueryString()
            ->through(fn (Journal $j) => [
                'id' => $j->id,
                'no_transaksi' => $j->no_transaksi,
                'tanggal' => $j->tanggal?->format('d/m/Y'),
                'jenis' => $j->jenis,
                'source_type' => $j->source_type,
                'manual' => $j->source_type === JournalPostingService::SRC_MANUAL,
                'keterangan' => $j->keterangan,
                'total' => $j->total,
                'lines' => $j->lines->map(fn ($l) => [
                    'kode' => $l->account_kode, 'nama' => $l->account?->nama, 'keterangan' => $l->keterangan,
                    'debit' => $l->debit, 'kredit' => $l->kredit,
                ])->values(),
            ]);

        return Inertia::render('Akuntansi/Jurnal/Index', [
            'rows' => $journals,
            'filters' => ['dari' => $dari->toDateString(), 'sampai' => $sampai->toDateString(), 'q' => $q, 'sumber' => $sumber],
            'sources' => DB::table('journals')->distinct()->orderBy('source_type')->pluck('source_type')->values(),
            'can' => $this->can($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, Journal $journal): Response
    {
        $this->service->assertManual($journal);
        $this->access->abortUnlessAllowed($request->user(), $journal->lines()->pluck('account_kode'));

        return $this->form($request, $journal->load('lines'));
    }

    public function store(ManualJournalRequest $request): RedirectResponse
    {
        $journal = $this->service->create($request->validated(), $request->user());

        return redirect(self::BASE."/{$journal->id}/edit")->with('success', "Jurnal {$journal->no_transaksi} berhasil disimpan.");
    }

    public function update(ManualJournalRequest $request, Journal $journal): RedirectResponse
    {
        $saved = $this->service->update($journal, $request->validated(), $request->user());

        return redirect(self::BASE."/{$saved->id}/edit")->with('success', "Jurnal {$saved->no_transaksi} berhasil diperbarui.");
    }

    public function destroy(Request $request, Journal $journal): RedirectResponse
    {
        $no = $journal->no_transaksi;
        $this->access->abortUnlessAllowed($request->user(), $journal->lines()->pluck('account_kode'));
        $this->service->delete($journal);

        return redirect($request->input('from') === 'form' ? self::BASE.'/baru' : self::BASE)->with('success', "Jurnal {$no} berhasil dihapus.");
    }

    private function form(Request $request, ?Journal $j): Response
    {
        return Inertia::render('Akuntansi/Jurnal/Form', [
            'base' => self::BASE,
            'journal' => $j ? [
                'id' => $j->id, 'no_transaksi' => $j->no_transaksi, 'tanggal' => $j->tanggal->toDateString(), 'keterangan' => $j->keterangan,
                'lines' => $j->lines->map(fn ($l) => ['account_kode' => $l->account_kode, 'keterangan' => $l->keterangan, 'debit' => $l->debit, 'kredit' => $l->kredit])->values(),
            ] : null,
            'nextNumber' => $j ? null : $this->numbers->peek(ManualJournalService::PREFIX, $request->user()?->location_code, Carbon::today()),
            'accounts' => Account::query()->detail()->orderBy('kode')
                ->when(($boleh = $this->access->allowedCodes($request->user())) !== null, fn ($q) => $q->whereIn('kode', $boleh))->get(['kode', 'nama']),
            'currentUser' => ['name' => $request->user()?->username, 'dept' => $request->user()?->location_code ?: 'UTM'],
            'can' => $this->can($request),
        ]);
    }

    private function can(Request $request): array
    {
        $u = $request->user();

        return [
            'create' => (bool) $u?->hasPermission('akuntansi.jurnal', 'create'),
            'edit' => (bool) $u?->hasPermission('akuntansi.jurnal', 'edit'),
            'delete' => (bool) $u?->hasPermission('akuntansi.jurnal', 'delete'),
        ];
    }

    private function date(mixed $v, Carbon $fallback): Carbon
    {
        try {
            return $v ? Carbon::parse($v)->startOfDay() : $fallback->copy()->startOfDay();
        } catch (\Throwable) {
            return $fallback->copy()->startOfDay();
        }
    }
}
