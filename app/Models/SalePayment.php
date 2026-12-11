<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalePayment extends Model
{
    protected $guarded = ['id'];

    public function sale() { return $this->belongsTo(Sale::class); }
    public function bank() { return $this->belongsTo(Bank::class); }
    public function eMoney() { return $this->belongsTo(EMoney::class, 'e_money_id'); }
}
