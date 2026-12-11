<?php

namespace App\Http\Controllers\Akuntansi;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Daftar Rekening Perkiraan (Chart of Accounts): tab per kelompok, hierarki Induk/Detail,
 * saldo normal, mata uang, status aktif dan saldo berjalan dari jurnal.
 */
class AccountController extends Controller
{
    public function index(Request $request): Response
    {
        $saldo = DB::table('journal_lines')
            ->groupBy('account_kode')
            ->selectRaw('account_kode, SUM(debit) as d, SUM(kredit) as k')
            ->get()->keyBy('account_kode');

        $accounts = Account::query()->orderBy('kode')->get();
        $byKode = $accounts->keyBy('kode');

        // saldo akun induk = jumlah saldo seluruh turunannya
        $balance = [];
        foreach ($accounts as $a) {
            $row = $saldo[$a->kode] ?? null;
            $net = $row ? (float) $row->d - (float) $row->k : 0.0;
            $amount = $a->saldo_normal === 'K' ? -$net : $net;
            $cur = $a;
            $guard = 0;
            while ($cur && $guard++ < 10) {
                $balance[$cur->kode] = ($balance[$cur->kode] ?? 0) + ($cur->saldo_normal === $a->saldo_normal ? $amount : -$amount);
                $cur = $cur->parent_kode ? ($byKode[$cur->parent_kode] ?? null) : null;
            }
        }

        $level = function (Account $a) use ($byKode) {
            $n = 0;
            $cur = $a;
            while ($cur->parent_kode && isset($byKode[$cur->parent_kode]) && $n < 10) {
                $cur = $byKode[$cur->parent_kode];
                $n++;
            }

            return $n;
        };

        $user = $request->user();

        return Inertia::render('Akuntansi/Perkiraan', [
            'accounts' => $accounts->map(fn (Account $a) => [
                'id' => $a->id,
                'kode' => $a->kode,
                'nama' => $a->nama,
                'kelompok' => $a->kelompok,
                'parent_kode' => $a->parent_kode,
                'is_header' => $a->is_header,
                'saldo_normal' => $a->saldo_normal,
                'mata_uang' => $a->mata_uang ?? 'IDR',
                'keterangan' => $a->keterangan,
                'is_active' => $a->is_active,
                'level' => $level($a),
                'saldo' => round($balance[$a->kode] ?? 0, 2),
            ])->values(),
            'groups' => collect(Account::KELOMPOK)->map(fn ($g, $k) => ['key' => $k, 'label' => $g[0], 'digit' => $g[1], 'saldo_normal' => $g[2]])->values(),
            'can' => [
                'create' => (bool) $user?->hasPermission('akuntansi.perkiraan', 'create'),
                'edit' => (bool) $user?->hasPermission('akuntansi.perkiraan', 'edit'),
                'delete' => (bool) $user?->hasPermission('akuntansi.perkiraan', 'delete'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        Account::query()->create($data);

        return back()->with('success', "Akun {$data['kode']} - {$data['nama']} tersimpan.");
    }

    public function update(Request $request, Account $account): RedirectResponse
    {
        $data = $this->validated($request, $account);

        if ($data['kode'] !== $account->kode && $this->isUsed($account->kode)) {
            throw ValidationException::withMessages(['kode' => 'Kode akun sudah dipakai transaksi/pengaturan sehingga tidak dapat diubah.']);
        }
        if ($data['is_header'] && ! $account->is_header && DB::table('journal_lines')->where('account_kode', $account->kode)->exists()) {
            throw ValidationException::withMessages(['is_header' => 'Akun yang sudah memiliki jurnal tidak dapat dijadikan akun induk.']);
        }
        if (! $data['is_header'] && $account->is_header && $account->children()->exists()) {
            throw ValidationException::withMessages(['is_header' => 'Akun induk yang masih memiliki sub akun tidak dapat dijadikan akun detail.']);
        }

        DB::transaction(function () use ($account, $data) {
            if ($data['kode'] !== $account->kode) {
                Account::query()->where('parent_kode', $account->kode)->update(['parent_kode' => $data['kode']]);
            }
            $account->update($data);
        });

        return back()->with('success', "Akun {$data['kode']} diperbarui.");
    }

    public function destroy(Account $account): RedirectResponse
    {
        if ($account->children()->exists()) {
            throw ValidationException::withMessages(['akun' => "Akun {$account->kode} masih memiliki sub akun."]);
        }
        if ($this->isUsed($account->kode)) {
            throw ValidationException::withMessages(['akun' => "Akun {$account->kode} sudah dipakai transaksi atau pengaturan akun sehingga tidak dapat dihapus. Nonaktifkan saja."]);
        }
        $account->delete();

        return back()->with('success', "Akun {$account->kode} dihapus.");
    }

    private function isUsed(string $kode): bool
    {
        return DB::table('journal_lines')->where('account_kode', $kode)->exists()
            || AccountLink::query()->where('account_kode', $kode)->exists()
            || DB::table('account_opening_balances')->where('account_kode', $kode)->exists()
            || DB::table('banks')->where('account_kode', $kode)->exists()
            || DB::table('e_moneys')->where('account_kode', $kode)->exists();
    }

    private function validated(Request $request, ?Account $account = null): array
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'regex:/^[0-9][0-9A-Za-z.\-]*$/', Rule::unique('accounts', 'kode')->ignore($account?->id)],
            'nama' => ['required', 'string', 'max:120'],
            'kelompok' => ['required', Rule::in(array_keys(Account::KELOMPOK))],
            'parent_kode' => ['nullable', 'string', 'max:30', 'exists:accounts,kode'],
            'is_header' => ['boolean'],
            'saldo_normal' => ['required', Rule::in(['D', 'K'])],
            'mata_uang' => ['nullable', 'string', 'max:5'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ], [
            'kode.regex' => 'Kode akun harus diawali angka (contoh 1-1101).',
        ]);

        $data['is_header'] = (bool) ($data['is_header'] ?? false);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        $data['mata_uang'] = strtoupper($data['mata_uang'] ?? 'IDR') ?: 'IDR';
        $data['parent_kode'] = ($data['parent_kode'] ?? null) ?: null;

        $digit = Account::KELOMPOK[$data['kelompok']][1];
        if (! str_starts_with($data['kode'], $digit)) {
            throw ValidationException::withMessages(['kode' => 'Kode akun kelompok '.Account::KELOMPOK[$data['kelompok']][0]." harus diawali angka {$digit}."]);
        }

        if ($data['parent_kode']) {
            $parent = Account::query()->where('kode', $data['parent_kode'])->first();
            if ($parent->kode === ($account?->kode ?? $data['kode']) || $parent->kode === $data['kode']) {
                throw ValidationException::withMessages(['parent_kode' => 'Akun induk tidak boleh akun itu sendiri.']);
            }
            if (! $parent->is_header) {
                throw ValidationException::withMessages(['parent_kode' => 'Akun induk harus berjenis Induk (header).']);
            }
            if ($parent->kelompok !== $data['kelompok']) {
                throw ValidationException::withMessages(['parent_kode' => 'Akun induk harus berada pada kelompok yang sama.']);
            }
            if ($account) {
                // cegah siklus: induk baru tidak boleh turunan akun ini
                $cur = $parent;
                $guard = 0;
                while ($cur && $guard++ < 20) {
                    if ($cur->kode === $account->kode) {
                        throw ValidationException::withMessages(['parent_kode' => 'Akun induk tidak boleh sub akun dari akun ini.']);
                    }
                    $cur = $cur->parent_kode ? Account::query()->where('kode', $cur->parent_kode)->first() : null;
                }
            }
        }

        return $data;
    }
}
