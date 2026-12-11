<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseReturn extends Model
{
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date'];
    public function items() { return $this->hasMany(PurchaseReturnItem::class); }
    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function purchase() { return $this->belongsTo(Purchase::class); }
}
