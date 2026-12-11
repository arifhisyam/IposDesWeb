<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'serials' => 'array',
        'tukar_poin' => 'boolean',
    ];

    public function sale() { return $this->belongsTo(Sale::class); }
    public function item() { return $this->belongsTo(Item::class); }
    public function unit() { return $this->belongsTo(Unit::class); }
}
