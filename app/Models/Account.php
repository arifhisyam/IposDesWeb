<?php

namespace App\Models;

use Database\Seeders\AccountSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    protected $guarded = [];

    protected $casts = ['is_header' => 'boolean', 'is_active' => 'boolean'];

    public const KELOMPOK = AccountSeeder::GROUPS;

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_kode', 'kode');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_kode', 'kode');
    }

    /** Akun detail aktif (boleh dipakai di jurnal). */
    public function scopeDetail(Builder $q): Builder
    {
        return $q->where('is_header', false)->where('is_active', true);
    }

    /** Daftar akun detail untuk pilihan dropdown: [kode => "kode - nama"]. */
    public static function options(?array $kelompok = null): array
    {
        return static::query()->detail()
            ->when($kelompok, fn ($q) => $q->whereIn('kelompok', $kelompok))
            ->orderBy('kode')->get(['kode', 'nama'])
            ->mapWithKeys(fn ($a) => [$a->kode => $a->nama])->all();
    }
}
