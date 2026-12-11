<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Snapshot saldo akun per bulan (nilai bertanda: debit positif, kredit negatif). */
class AccountPeriodBalance extends Model
{
    protected $guarded = [];

    protected $casts = ['saldo_awal' => 'float', 'mutasi_debit' => 'float', 'mutasi_kredit' => 'float', 'saldo_akhir' => 'float'];
}
