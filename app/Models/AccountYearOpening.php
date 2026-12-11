<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Saldo awal tahun buku hasil Proses Tahunan (carry-forward akun riil). */
class AccountYearOpening extends Model
{
    protected $guarded = [];

    protected $casts = ['debit' => 'float', 'kredit' => 'float'];
}
