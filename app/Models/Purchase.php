<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Purchase extends Model
{
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date', 'jatuh_tempo' => 'date', 'is_saldo_awal' => 'boolean'];
    public function items() { return $this->hasMany(PurchaseItem::class); }
    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
    public function returns() { return $this->hasMany(PurchaseReturn::class); }
    public function paymentItems() { return $this->hasMany(DebtPaymentItem::class); }
}
