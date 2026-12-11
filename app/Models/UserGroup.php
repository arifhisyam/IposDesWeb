<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserGroup extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'is_super_admin',
        'all_ledger_accounts',
    ];

    protected function casts(): array
    {
        return [
            'is_super_admin' => 'boolean',
            'all_ledger_accounts' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function ledgerAccounts(): HasMany
    {
        return $this->hasMany(UserGroupAccount::class)->orderBy('slot');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'user_group_permissions')
            ->withPivot(['can_view', 'can_create', 'can_edit', 'can_delete', 'can_print', 'can_lock'])
            ->withTimestamps();
    }
}
