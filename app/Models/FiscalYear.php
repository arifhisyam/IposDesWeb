<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FiscalYear extends Model
{
    public const CLOSED = 'CLOSED';
    public const OPEN = 'OPEN';

    protected $guarded = [];

    protected $casts = ['closed_at' => 'datetime', 'reopened_at' => 'datetime', 'laba_bersih' => 'float'];
}
