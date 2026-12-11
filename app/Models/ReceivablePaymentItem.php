<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReceivablePaymentItem extends Model
{
    protected $guarded = ['id'];

    public function payment() { return $this->belongsTo(ReceivablePayment::class, 'receivable_payment_id'); }
    public function sale() { return $this->belongsTo(Sale::class); }
}
