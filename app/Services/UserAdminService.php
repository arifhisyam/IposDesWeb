<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Daftar User (Fase 8A, Pengaturan/02): CRUD user dengan pengaman agar sistem tidak kehilangan administrator. */
class UserAdminService
{
    public function create(array $d): User
    {
        return User::query()->create([
            'username' => trim($d['username']),
            'name' => trim($d['name']),
            'email' => null,
            'location_code' => strtoupper(trim($d['location_code'])),
            'user_group_id' => $d['user_group_id'],
            'is_active' => (bool) $d['is_active'],
            'password' => $d['password'], // cast 'hashed' pada model
        ]);
    }

    public function update(User $user, array $d, User $actor): User
    {
        $active = (bool) $d['is_active'];
        $groupId = (int) $d['user_group_id'];

        if ($user->id === $actor->id && ! $active) {
            throw ValidationException::withMessages(['is_active' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }
        if ((! $active || $groupId !== (int) $user->user_group_id) && $this->isLastActiveAdmin($user)) {
            throw ValidationException::withMessages(['user_group_id' => 'Minimal harus ada satu user Administrator yang aktif.']);
        }

        return DB::transaction(function () use ($user, $d, $active, $groupId) {
            $user->fill([
                'username' => trim($d['username']),
                'name' => trim($d['name']),
                'location_code' => strtoupper(trim($d['location_code'])),
                'user_group_id' => $groupId,
                'is_active' => $active,
            ]);
            if (! empty($d['password'])) {
                $user->password = $d['password'];
            }
            $user->save();
            if (! $active) {
                // Cabut sesi lama user yang dinonaktifkan agar tidak bisa lanjut memakai sistem.
                $user->forceFill(['remember_token' => null])->save();
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            return $user;
        });
    }

    public function resetPassword(User $user, string $password): void
    {
        $user->forceFill(['password' => $password, 'remember_token' => null])->save();
    }

    public function delete(User $user, User $actor): void
    {
        if ($user->id === $actor->id) {
            throw ValidationException::withMessages(['user' => 'Anda tidak dapat menghapus akun Anda sendiri.']);
        }
        if ($this->isLastActiveAdmin($user)) {
            throw ValidationException::withMessages(['user' => 'Minimal harus ada satu user Administrator yang aktif.']);
        }
        try {
            $user->delete();
        } catch (QueryException) {
            throw ValidationException::withMessages(['user' => 'User sudah dipakai pada transaksi. Nonaktifkan saja, jangan dihapus.']);
        }
    }

    private function isLastActiveAdmin(User $user): bool
    {
        $isAdmin = $user->is_active && UserGroup::query()->whereKey($user->user_group_id)->where('is_super_admin', true)->exists();
        if (! $isAdmin) {
            return false;
        }

        return ! User::query()->where('is_active', true)->where('id', '!=', $user->id)
            ->whereIn('user_group_id', UserGroup::query()->where('is_super_admin', true)->select('id'))->exists();
    }
}
