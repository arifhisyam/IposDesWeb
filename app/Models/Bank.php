<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Bank extends Model
{
    protected $fillable = [
        'kode',
        'nama_bank',
        'no_rekening',
        'atas_nama',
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
