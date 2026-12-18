<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Customer extends Model
{
    protected $fillable = [
        'kode',
        'mata_uang',
        'nama',
        'customer_group_id',
        'region_id',
        'sub_region_id',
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
        'nik',
        'paspor',
        'dokumen_pembeli',
        'nitku',
        'limit_piutang',
        'jatuh_tempo_hari',
        'total_poin',
        'saldo_piutang',
        'keterangan',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'limit_piutang' => 'float',
            'jatuh_tempo_hari' => 'integer',
            'total_poin' => 'float',
            'saldo_piutang' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    public function subRegion(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'sub_region_id');
    }
}
