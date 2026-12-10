<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerGroup extends Model
{
    protected $fillable = [
        'kode',
        'nama',
        'potongan_persen',
        'level_harga',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'potongan_persen' => 'float',
            'level_harga' => 'integer',
        ];
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }
}
