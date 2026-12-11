<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashTransaction extends Model
{
    public const MASUK = 'MASUK';
    public const KELUAR = 'KELUAR';
    public const TRANSFER = 'TRANSFER';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date', 'total' => 'float'];

    public function lines(): HasMany
    {
        return $this->hasMany(CashTransactionLine::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_kode', 'kode');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_tujuan', 'kode');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
