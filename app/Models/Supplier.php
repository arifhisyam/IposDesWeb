<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    protected $fillable = [
        'kode',
        'mata_uang',
        'nama',
        'alamat',
        'kota',
        'provinsi',
        'negara',
        'kode_pos',
        'telepon',
        'fax',
        'kontak',
        'email',
        'no_rek',
        'pemilik_rek',
        'bank',
        'npwp',
        'jatuh_tempo_hari',
        'saldo_hutang',
        'keterangan',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'jatuh_tempo_hari' => 'integer',
            'saldo_hutang' => 'float',
            'is_active' => 'boolean',
        ];
    }
}
