<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountingPeriod extends Model
{
    public const LOCKED = 'LOCKED';
    public const OPEN = 'OPEN';

    protected $guarded = [];

    protected $casts = ['locked_at' => 'datetime', 'unlocked_at' => 'datetime'];
}
