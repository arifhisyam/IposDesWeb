<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceCipher extends Model
{
    protected $fillable = ['digit', 'huruf', 'keterangan'];

    protected function casts(): array
    {
        return [
            'digit' => 'integer',
        ];
    }
}
