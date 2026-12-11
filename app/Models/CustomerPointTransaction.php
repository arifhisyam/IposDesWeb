<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerPointTransaction extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
    ];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function sale() { return $this->belongsTo(Sale::class); }
}
