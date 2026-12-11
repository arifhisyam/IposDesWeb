<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryDocumentLine extends Model
{
    protected $fillable = [
        'document_id',
        'item_id',
        'warehouse_id',
        'unit_id',
        'qty',
        'qty_base',
        'harga',
        'total',
        'buku',
        'fisik',
        'selisih',
        'keterangan',
    ];

    protected $casts = [
        'qty' => 'decimal:2',
        'qty_base' => 'decimal:2',
        'harga' => 'decimal:2',
        'total' => 'decimal:2',
        'buku' => 'decimal:2',
        'fisik' => 'decimal:2',
        'selisih' => 'decimal:2',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(InventoryDocument::class, 'document_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function serials(): HasMany
    {
        return $this->hasMany(InventoryLineSerial::class, 'line_id');
    }
}
