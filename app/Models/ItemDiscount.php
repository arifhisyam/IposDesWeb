<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemDiscount extends Model
{
    protected $fillable = [
        'item_id',
        'customer_group_id',
        'pot_1',
        'pot_2',
        'pot_3',
        'pot_4',
    ];

    protected $casts = [
        'pot_1' => 'decimal:2',
        'pot_2' => 'decimal:2',
        'pot_3' => 'decimal:2',
        'pot_4' => 'decimal:2',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class);
    }
}
