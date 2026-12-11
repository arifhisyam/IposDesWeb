<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReceivablePayment extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'tgl_jatuh_tempo_bg' => 'date:Y-m-d',
        'tgl_cair' => 'date:Y-m-d',
    ];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function bank() { return $this->belongsTo(Bank::class); }
    public function eMoney() { return $this->belongsTo(EMoney::class); }
    public function items() { return $this->hasMany(ReceivablePaymentItem::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function updater() { return $this->belongsTo(User::class, 'updated_by'); }
}
