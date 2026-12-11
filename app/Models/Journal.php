<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Journal extends Model
{
    protected $guarded = [];

    protected $casts = ['tanggal' => 'date', 'total' => 'float'];

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }
}
