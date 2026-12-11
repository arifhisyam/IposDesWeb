<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EMoney extends Model
{
    protected $table = 'e_moneys';

    protected $fillable = [
        'kode',
        'keterangan',
        'biaya_admin',
        'account_kode',
    ];

    protected function casts(): array
    {
        return [
            'biaya_admin' => 'float',
        ];
    }
}
