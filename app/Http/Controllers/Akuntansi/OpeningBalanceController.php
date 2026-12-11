<?php

namespace App\Http\Controllers\Akuntansi;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Services\JournalPostingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Saldo Awal Perkiraan: neraca awal per akun detail (Total Debit harus sama dengan Total Kredit).
 *
 * Akun Persediaan, Hutang Usaha dan Piutang Usaha tidak diisi di sini; saldo awalnya berasal dari
 * Saldo Awal Item, Saldo Awal Hutang dan Saldo Awal Piutang (ditampilkan sebagai informasi).
 */
class OpeningBalanceController extends Controller
{
    public function __construct(private readonly JournalPostingService $journal) {}

    /** Kunci pemetaan akun yang saldo awalnya dikelola modul lain. */
    private function subLedgerAccounts(): array
    {
        return [
            $this->journal->account('persediaan') => 'Saldo Awal Item',
            $this->journal->account('hutang_usaha') => 'Saldo Awal Hutang',
            $this->journal->account('piutang_usaha') => 'Saldo Awal Piutang',
        ];
    }

    public function index(Request $request): Response
    {
        $saved = DB::table('account_opening_balances')->get()->keyBy('account_kode');
        $sub = $this->subLedgerAccounts();

        $subTotals = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->whereIn('journals.jenis', ['SALDO_AWAL_ITEM', 'SALDO_AWAL_HUTANG', 'SALDO_AWAL_PIUTANG'])
            ->whereIn('journal_lines.account_kode', array_keys($sub))
            ->groupBy('journal_lines.account_kode')
            ->selectRaw('journal_lines.account_kode, SUM(journal_lines.debit) as d, SUM(journal_lines.kredit) as k')
            ->get()->keyBy('account_kode');

        $rows = Account::query()->where('is_header', false)->orderBy('kode')->get()->map(function (Account $a) use ($saved, $sub, $subTotals) {
            $s = $saved[$a->kode] ?? null;
            $t = $subTotals[$a->kode] ?? null;

            return [
                'kode' => $a->kode,
                'nama' => $a->nama,
                'kelompok' => $a->kelompok,
                'saldo_normal' => $a->saldo_normal,
                'is_active' => $a->is_active,
                'debit' => isset($sub[$a->kode]) ? (float) ($t->d ?? 0) : (float) ($s->debit ?? 0),
                'kredit' => isset($sub[$a->kode]) ? (float) ($t->k ?? 0) : (float) ($s->kredit ?? 0),
                'locked' => $sub[$a->kode] ?? null,
            ];
        })->values();

        return Inertia::render('Akuntansi/SaldoAwalPerkiraan', [
            'rows' => $rows,
            'tanggal' => DB::table('account_opening_balances')->value('tanggal') ?? now()->startOfYear()->toDateString(),
            'groups' => collect(Account::KELOMPOK)->map(fn ($g, $k) => ['key' => $k, 'label' => $g[0]])->values(),
            'can' => ['edit' => (bool) $request->user()?->hasPermission('akuntansi.saldo_awal', 'edit')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'rows' => ['present', 'array'],
            'rows.*.kode' => ['required', 'string', 'exists:accounts,kode'],
            'rows.*.debit' => ['nullable', 'numeric', 'min:0'],
            'rows.*.kredit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $sub = $this->subLedgerAccounts();
        $rows = [];
        foreach ($data['rows'] as $r) {
            $d = round((float) ($r['debit'] ?? 0), 2);
            $k = round((float) ($r['kredit'] ?? 0), 2);
            if ($d == 0.0 && $k == 0.0) {
                continue;
            }
            if (isset($sub[$r['kode']])) {
                throw ValidationException::withMessages(['rows' => "Saldo awal akun {$r['kode']} diisi melalui menu {$sub[$r['kode']]}."]);
            }
            if ($d > 0 && $k > 0) {
                throw ValidationException::withMessages(['rows' => "Akun {$r['kode']} hanya boleh diisi di sisi Debit atau Kredit."]);
            }
            $rows[$r['kode']] = ['account_kode' => $r['kode'], 'debit' => $d, 'kredit' => $k];
        }

        $totalD = round(array_sum(array_column($rows, 'debit')), 2);
        $totalK = round(array_sum(array_column($rows, 'kredit')), 2);
        if (abs($totalD - $totalK) >= 0.005) {
            throw ValidationException::withMessages([
                'rows' => 'Total Debit ('.number_format($totalD, 2, ',', '.').') harus sama dengan Total Kredit ('.number_format($totalK, 2, ',', '.').').',
            ]);
        }

        $headers = Account::query()->whereIn('kode', array_keys($rows))->where('is_header', true)->pluck('kode')->all();
        if ($headers) {
            throw ValidationException::withMessages(['rows' => 'Saldo awal hanya untuk akun detail: '.implode(', ', $headers).'.']);
        }

        DB::transaction(function () use ($rows, $data, $request) {
            DB::table('account_opening_balances')->delete();
            $now = now();
            foreach ($rows as $r) {
                DB::table('account_opening_balances')->insert($r + ['tanggal' => $data['tanggal'], 'created_at' => $now, 'updated_at' => $now]);
            }
            if ($rows) {
                $this->journal->postOpeningBalances($data['tanggal'], array_values($rows), $request->user()?->id);
            } else {
                $this->journal->remove(JournalPostingService::SRC_OPENING_BALANCE, 1);
            }
        });

        return back()->with('success', 'Saldo awal perkiraan tersimpan (Total Debit = Total Kredit = '.number_format($totalD, 2, ',', '.').').');
    }
}
