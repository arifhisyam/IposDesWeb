<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DebtPaymentItem extends Model
{
    protected $guarded = [];
    public function payment() { return $this->belongsTo(DebtPayment::class, 'debt_payment_id'); }
    public function purchase() { return $this->belongsTo(Purchase::class); }
}
