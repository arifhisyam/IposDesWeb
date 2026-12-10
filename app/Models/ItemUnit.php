<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemUnit extends Model
{
    protected $fillable = [
        'item_id',
        'unit_id',
        'konversi',
        'barcode',
        'harga_pokok',
        'komisi_sales',
        'berat',
        'is_default_beli',
        'is_default_jual',
    ];

    protected $casts = [
        'konversi' => 'decimal:4',
        'harga_pokok' => 'decimal:2',
        'komisi_sales' => 'decimal:2',
        'berat' => 'decimal:4',
        'is_default_beli' => 'boolean',
        'is_default_jual' => 'boolean',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
