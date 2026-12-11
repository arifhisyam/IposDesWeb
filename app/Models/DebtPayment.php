<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DebtPayment extends Model
{
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date', 'tgl_jatuh_tempo_bg' => 'date', 'tgl_cair' => 'date'];
    public function items() { return $this->hasMany(DebtPaymentItem::class); }
    public function supplier() { return $this->belongsTo(Supplier::class); }
}
