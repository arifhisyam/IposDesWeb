<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PointSetting extends Model
{
    protected $fillable = [
        'mode',
        'nominal_per_point',
        'periode_dari',
        'periode_sampai',
        'non_member_kode',
        'non_member_dapat_point',
        'tukar_dari',
        'tukar_sampai',
        'keterangan_hadiah',
        'nilai_tukar_per_point',
        'masa_berlaku_hari',
        'keterangan_potongan',
    ];

    protected function casts(): array
    {
        return [
            'nominal_per_point' => 'float',
            'periode_dari' => 'date:Y-m-d',
            'periode_sampai' => 'date:Y-m-d',
            'non_member_dapat_point' => 'boolean',
            'tukar_dari' => 'date:Y-m-d',
            'tukar_sampai' => 'date:Y-m-d',
            'nilai_tukar_per_point' => 'float',
            'masa_berlaku_hari' => 'integer',
        ];
    }
}
