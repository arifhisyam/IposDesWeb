<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleSalesperson extends Model
{
    protected $table = 'sale_salespeople';

    protected $guarded = ['id'];

    protected $casts = [
        'porsi_persen' => 'float',
        'komisi' => 'float',
    ];

    public function sale() { return $this->belongsTo(Sale::class); }
    public function salesperson() { return $this->belongsTo(Salesperson::class); }
}
