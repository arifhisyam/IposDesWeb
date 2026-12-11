<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserGroup;
use App\Models\UserGroupAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Kelompok Akses User (Fase 8A): matrix permission granular + Akses Akun Buku Besar. */
class AccessGroupService
{
    private const ACTIONS = ['view', 'create', 'edit', 'delete', 'print', 'lock'];

    public function __construct(private readonly AccountAccessService $accountAccess) {}

    public static function tabs(): array
    {
        return config('access_matrix.tabs');
    }

    /** Matrix siap tampil: tab => baris => flag per kolom. */
    public function matrix(UserGroup $group): array
    {
        $pivot = $group->permissions()->get()->keyBy('key');
        $out = [];
        foreach (self::tabs() as $tab => $def) {
            $rows = [];
            foreach ($def['rows'] as $key => $label) {
                $p = $pivot->get($key)?->pivot;
                $flags = [];
                foreach (array_keys($def['columns']) as $col) {
                    $flags[$col] = (bool) ($group->is_super_admin || ($p?->{'can_'.$col} ?? false));
                }
                $rows[] = ['key' => $key, 'label' => $label, 'flags' => $flags];
            }
            $out[$tab] = ['label' => $def['label'], 'columns' => $def['columns'], 'flag_only' => array_keys($def['columns']) === ['view'], 'rows' => $rows];
        }

        return $out;
    }

    public function ledger(UserGroup $group): array
    {
        $slots = (int) config('access_matrix.ledger_slots', 4);
        $kodes = $group->ledgerAccounts()->pluck('account_kode', 'slot')->all();
        $list = [];
        for ($i = 1; $i <= $slots; $i++) {
            $list[] = $kodes[$i] ?? '';
        }

        return ['all' => (bool) $group->all_ledger_accounts, 'accounts' => $list];
    }

    public function create(array $data): UserGroup
    {
        return UserGroup::query()->create([
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'description' => $data['description'] ?? null,
            'is_super_admin' => false,
            'all_ledger_accounts' => false,
        ]);
    }

    /**
     * @param  array{name?:string,description?:?string,permissions?:array,all_ledger_accounts?:bool,ledger_accounts?:array}  $data
     */
    public function save(UserGroup $group, array $data, ?User $actor = null): UserGroup
    {
        if ($group->is_super_admin) {
            throw ValidationException::withMessages(['group' => 'Hak akses grup Administrator (super admin) tidak dapat diubah.']);
        }
        $perms = $data['permissions'] ?? [];
        $this->guardSelfLockout($group, $perms, $actor);

        return DB::transaction(function () use ($group, $data, $perms) {
            $group->update(array_filter([
                'name' => isset($data['name']) ? trim($data['name']) : null,
            ], fn ($v) => $v !== null) + ['description' => $data['description'] ?? $group->description]);

            $this->savePermissions($group, $perms);
            $this->saveLedger($group, (bool) ($data['all_ledger_accounts'] ?? false), $data['ledger_accounts'] ?? []);
            $this->accountAccess->flush();

            return $group->fresh();
        });
    }

    public function delete(UserGroup $group): void
    {
        if ($group->is_super_admin) {
            throw ValidationException::withMessages(['group' => 'Grup Administrator tidak dapat dihapus.']);
        }
        if ($group->users()->exists()) {
            throw ValidationException::withMessages(['group' => 'Grup masih dipakai user. Pindahkan user ke grup lain terlebih dahulu.']);
        }
        $group->delete();
    }

    private function savePermissions(UserGroup $group, array $input): void
    {
        $ids = Permission::query()->pluck('id', 'key');
        $existing = $group->permissions()->get()->keyBy('key');
        $sync = [];
        foreach (self::tabs() as $def) {
            $flagOnly = array_keys($def['columns']) === ['view'];
            foreach (array_keys($def['rows']) as $key) {
                if (! isset($ids[$key]) || ! array_key_exists($key, $input)) {
                    continue;
                }
                $in = (array) $input[$key];
                $row = [];
                foreach (self::ACTIONS as $a) {
                    if ($flagOnly) {
                        // Baris tipe "Akses": satu centang memberi seluruh aksi pada fitur tersebut.
                        $row['can_'.$a] = filter_var($in['view'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    } elseif (isset($def['columns'][$a])) {
                        $row['can_'.$a] = filter_var($in[$a] ?? false, FILTER_VALIDATE_BOOLEAN);
                    } else {
                        $row['can_'.$a] = (bool) ($existing->get($key)?->pivot?->{'can_'.$a} ?? false);
                    }
                }
                // Aksi tulis tanpa hak "Buka" tidak berguna: jadikan konsisten.
                if (! $row['can_view']) {
                    $row = array_map(fn () => false, $row);
                }
                $sync[$ids[$key]] = $row;
            }
        }
        $group->permissions()->syncWithoutDetaching($sync);
    }

    private function saveLedger(UserGroup $group, bool $all, array $accounts): void
    {
        $slots = (int) config('access_matrix.ledger_slots', 4);
        $kodes = collect($accounts)->map(fn ($k) => trim((string) $k))->filter()->unique()->take($slots)->values();
        if ($kodes->isNotEmpty()) {
            $known = Account::query()->whereIn('kode', $kodes)->pluck('kode')->all();
            $unknown = $kodes->diff($known);
            if ($unknown->isNotEmpty()) {
                throw ValidationException::withMessages(['ledger_accounts' => 'Akun tidak ditemukan: '.$unknown->implode(', ').'.']);
            }
        }
        $group->update(['all_ledger_accounts' => $all]);
        UserGroupAccount::query()->where('user_group_id', $group->id)->delete();
        foreach ($kodes as $i => $kode) {
            UserGroupAccount::query()->create(['user_group_id' => $group->id, 'account_kode' => $kode, 'slot' => $i + 1]);
        }
    }

    /** Admin tidak boleh mencabut hak mengelola user dari grupnya sendiri (mencegah terkunci). */
    private function guardSelfLockout(UserGroup $group, array $perms, ?User $actor): void
    {
        if ($actor && $actor->user_group_id === $group->id && array_key_exists('pengaturan.user', $perms)
            && ! filter_var(((array) $perms['pengaturan.user'])['view'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw ValidationException::withMessages(['group' => 'Anda tidak dapat mencabut akses User Manajemen dari grup Anda sendiri.']);
        }
    }
}
