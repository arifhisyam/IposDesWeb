<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date', 'tgl_kirim' => 'date'];
    public function items() { return $this->hasMany(PurchaseOrderItem::class); }
    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
}
