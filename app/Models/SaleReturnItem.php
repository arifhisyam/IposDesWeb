<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleReturnItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'serials' => 'array',
    ];

    public function saleReturn() { return $this->belongsTo(SaleReturn::class); }
    public function item() { return $this->belongsTo(Item::class); }
    public function unit() { return $this->belongsTo(Unit::class); }
}
