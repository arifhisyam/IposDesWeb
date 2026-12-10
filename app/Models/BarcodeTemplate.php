<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BarcodeTemplate extends Model
{
    protected $fillable = [
        'nama',
        'width_mm',
        'height_mm',
        'columns',
        'show_price',
        'show_name',
    ];

    protected $casts = [
        'width_mm' => 'decimal:2',
        'height_mm' => 'decimal:2',
        'columns' => 'integer',
        'show_price' => 'boolean',
        'show_name' => 'boolean',
    ];
}
