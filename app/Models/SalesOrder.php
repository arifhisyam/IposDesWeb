<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesOrder extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'tgl_kirim' => 'date:Y-m-d',
        'berlaku_sampai' => 'date:Y-m-d',
    ];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function salesperson() { return $this->belongsTo(Salesperson::class); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function items() { return $this->hasMany(SalesOrderItem::class); }
    public function sales() { return $this->hasMany(Sale::class); }
    public function bank() { return $this->belongsTo(Bank::class, 'dp_bank_id'); }
    public function eMoney() { return $this->belongsTo(EMoney::class, 'dp_e_money_id'); }

    /** Sisa DP yang belum dipotongkan ke faktur penjualan. */
    public function getDpSisaAttribute(): float
    {
        return max(0, round((float) $this->dp - (float) $this->dp_terpakai, 2));
    }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function updater() { return $this->belongsTo(User::class, 'updated_by'); }
}
