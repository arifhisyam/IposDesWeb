<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryDocument extends Model
{
    public const PREFIXES = [
        'SALDO_AWAL' => 'SA',
        'MASUK' => 'PN',
        'KELUAR' => 'PG',
        'OPNAME' => 'OP',
        'TRANSFER' => 'TF',
    ];

    public const LABELS = [
        'SALDO_AWAL' => 'Saldo Awal',
        'MASUK' => 'Item Masuk',
        'KELUAR' => 'Item Keluar',
        'OPNAME' => 'Opname Stok',
        'TRANSFER' => 'Transfer Item',
    ];

    /** Daftar akun sementara; diganti tabel akun di Fase 5. */
    public const ACCOUNTS = [
        '5-2200' => 'PENGATURAN PERSEDIAAN',
        '5-2201' => 'ITEM MASUK',
        '5-2202' => 'ITEM KELUAR',
    ];

    /** Kode akun bawaan per tipe dokumen. */
    public const DEFAULT_ACCOUNT = [
        'SALDO_AWAL' => '5-2200',
        'OPNAME' => '5-2200',
        'MASUK' => '5-2201',
        'KELUAR' => '5-2202',
        'TRANSFER' => '5-2200',
    ];

    protected $fillable = [
        'no_transaksi',
        'tipe',
        'tanggal',
        'kantor',
        'warehouse_id',
        'warehouse_to_id',
        'akun_kode',
        'keterangan',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'tanggal' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(InventoryDocumentLine::class, 'document_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function warehouseTo(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_to_id');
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
