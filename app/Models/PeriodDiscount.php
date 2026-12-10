<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PeriodDiscount extends Model
{
    protected $fillable = [
        'kode',
        'nama',
        'tipe_periode',
        'tanggal_mulai',
        'tanggal_selesai',
        'hari_aktif',
        'jam_mulai',
        'jam_selesai',
        'pot_1',
        'pot_2',
        'pot_3',
        'pot_4',
        'prioritas',
        'is_active',
        'applies_to_all',
    ];

    protected $casts = [
        'tanggal_mulai' => 'date:Y-m-d',
        'tanggal_selesai' => 'date:Y-m-d',
        'hari_aktif' => 'array',
        'pot_1' => 'decimal:2',
        'pot_2' => 'decimal:2',
        'pot_3' => 'decimal:2',
        'pot_4' => 'decimal:2',
        'prioritas' => 'integer',
        'is_active' => 'boolean',
        'applies_to_all' => 'boolean',
    ];

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(Item::class, 'period_discount_items')->withTimestamps();
    }
}
