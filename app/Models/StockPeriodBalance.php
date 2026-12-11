<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockPeriodBalance extends Model
{
    protected $fillable = [
        'item_id',
        'warehouse_id',
        'periode',
        'qty_awal',
        'nilai_awal',
        'qty_masuk',
        'nilai_masuk',
        'qty_keluar',
        'nilai_keluar',
        'qty_akhir',
        'nilai_akhir',
    ];

    protected $casts = [
        'qty_awal' => 'decimal:2',
        'nilai_awal' => 'decimal:2',
        'qty_masuk' => 'decimal:2',
        'nilai_masuk' => 'decimal:2',
        'qty_keluar' => 'decimal:2',
        'nilai_keluar' => 'decimal:2',
        'qty_akhir' => 'decimal:2',
        'nilai_akhir' => 'decimal:2',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
