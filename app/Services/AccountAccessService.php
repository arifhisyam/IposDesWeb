<?php

namespace App\Services;

use App\Models\Account;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Akses Akun Buku Besar (Fase 8A, Pengaturan/16): membatasi akun yang boleh dilihat dan dipakai user.
 * Akun yang diizinkan = akun terpilih (Akun Akses 1-4) beserta seluruh akun turunannya.
 * Super admin dan grup bertanda "Bisa Akses Semua akun" tidak dibatasi.
 */
class AccountAccessService
{
    /** @var array<int,?array<int,string>> */
    private array $cache = [];

    /** @return ?array<int,string> null = tanpa batasan; array = daftar kode akun yang diizinkan */
    public function allowedCodes(?User $user): ?array
    {
        if (! $user) {
            return null; // konteks sistem (tanpa user login) tidak dibatasi
        }
        $user->loadMissing('userGroup');
        $group = $user->userGroup;
        if (! $group) {
            return [];
        }
        if ($group->is_super_admin || $group->all_ledger_accounts) {
            return null;
        }

        return $this->cache[$group->id] ??= $this->expand($group->ledgerAccounts()->pluck('account_kode')->all());
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    public function canAccess(?User $user, string $kode): bool
    {
        $allowed = $this->allowedCodes($user);

        return $allowed === null || in_array($kode, $allowed, true);
    }

    /** @param  iterable<string>  $kodes */
    public function assertAllowed(?User $user, iterable $kodes, string $field = 'akun'): void
    {
        $allowed = $this->allowedCodes($user);
        if ($allowed === null) {
            return;
        }
        $denied = collect($kodes)->filter()->unique()->reject(fn ($k) => in_array($k, $allowed, true))->values();
        if ($denied->isNotEmpty()) {
            throw ValidationException::withMessages([$field => 'Anda tidak memiliki akses ke akun buku besar: '.$denied->implode(', ').'.']);
        }
    }

    /** Untuk akses ke dokumen yang sudah ada: 403 bila menyentuh akun yang tidak boleh diakses. */
    public function abortUnlessAllowed(?User $user, iterable $kodes): void
    {
        $allowed = $this->allowedCodes($user);
        if ($allowed !== null && collect($kodes)->filter()->contains(fn ($k) => ! in_array($k, $allowed, true))) {
            abort(403, 'Anda tidak memiliki akses ke akun buku besar pada dokumen ini.');
        }
    }

    /** Saring koleksi/array akun [kode => ...] atau list objek menurut akses user. */
    public function filterCodes(?User $user, array $kodes): array
    {
        $allowed = $this->allowedCodes($user);

        return $allowed === null ? $kodes : array_values(array_intersect($kodes, $allowed));
    }

    /** @param  array<int,string>  $roots */
    private function expand(array $roots): array
    {
        if (! $roots) {
            return [];
        }
        $children = Account::query()->get(['kode', 'parent_kode'])->groupBy('parent_kode');
        $out = [];
        $stack = $roots;
        while ($stack) {
            $k = array_pop($stack);
            if (isset($out[$k])) {
                continue;
            }
            $out[$k] = true;
            foreach ($children->get($k, []) as $c) {
                $stack[] = $c->kode;
            }
        }

        return array_keys($out);
    }
}
