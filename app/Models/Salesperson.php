<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Salesperson extends Model
{
    protected $table = 'salespeople';

    protected $fillable = [
        'kode',
        'mata_uang',
        'nama',
        'region_id',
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
        'komisi_persen',
        'komisi_nominal',
        'keterangan',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'komisi_persen' => 'float',
            'komisi_nominal' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }
}
