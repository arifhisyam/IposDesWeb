<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'jatuh_tempo' => 'date:Y-m-d',
    ];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function salesperson() { return $this->belongsTo(Salesperson::class); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function salesOrder() { return $this->belongsTo(SalesOrder::class); }
    public function items() { return $this->hasMany(SaleItem::class); }
    public function returns() { return $this->hasMany(SaleReturn::class); }
    public function paymentAllocations() { return $this->hasMany(ReceivablePaymentItem::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function updater() { return $this->belongsTo(User::class, 'updated_by'); }
}
