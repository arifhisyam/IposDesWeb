<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['username', 'name', 'email', 'location_code', 'user_group_id', 'is_active', 'login_gudang_mode', 'login_shift', 'last_login_at', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function userGroup(): BelongsTo
    {
        return $this->belongsTo(UserGroup::class);
    }

    /**
     * Check whether the user holds a given permission action (view, create, edit, delete, print).
     */
    public function hasPermission(string $key, string $action = 'view'): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $group = $this->userGroup;
        if (! $group) {
            return false;
        }

        if ($group->is_super_admin) {
            return true;
        }

        $column = match ($action) {
            'create' => 'can_create',
            'edit' => 'can_edit',
            'delete' => 'can_delete',
            'print' => 'can_print',
            'lock' => 'can_lock',
            default => 'can_view',
        };

        $permission = $group->permissions()->where('key', $key)->first();

        return (bool) ($permission?->pivot?->{$column} ?? false);
    }

    /**
     * Export permission map keyed by permission key for Inertia shared props.
     *
     * @return array<string, array<string, bool>>
     */
    public function permissionMap(): array
    {
        $group = $this->userGroup;
        if (! $group) {
            return [];
        }

        if ($group->is_super_admin) {
            return Permission::query()
                ->pluck('key')
                ->mapWithKeys(fn (string $key) => [
                    $key => [
                        'view' => true,
                        'create' => true,
                        'edit' => true,
                        'delete' => true,
                        'print' => true,
                        'lock' => true,
                    ],
                ])
                ->all();
        }

        return $group->permissions()
            ->get()
            ->mapWithKeys(fn (Permission $perm) => [
                $perm->key => [
                    'view' => (bool) $perm->pivot->can_view,
                    'create' => (bool) $perm->pivot->can_create,
                    'edit' => (bool) $perm->pivot->can_edit,
                    'delete' => (bool) $perm->pivot->can_delete,
                    'print' => (bool) $perm->pivot->can_print,
                    'lock' => (bool) $perm->pivot->can_lock,
                ],
            ])
            ->all();
    }
}
