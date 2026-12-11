<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryLineSerial extends Model
{
    protected $fillable = [
        'line_id',
        'serial_number',
    ];

    public function line(): BelongsTo
    {
        return $this->belongsTo(InventoryDocumentLine::class, 'line_id');
    }
}
