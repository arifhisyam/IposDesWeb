<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Item extends Model
{
    public const TYPES = [
        'barang' => 'Barang (INV)',
        'rakitan' => 'Rakitan (ASM)',
        'non_inventory' => 'Non Inventory (NON-INV)',
        'jasa' => 'Jasa (SRV)',
    ];

    protected $fillable = [
        'kode',
        'barcode',
        'nama',
        'tipe',
        'item_type_id',
        'brand_id',
        'warehouse_id',
        'supplier_id',
        'base_unit_id',
        'mata_uang',
        'rak',
        'keterangan',
        'is_active',
        'is_serial',
        'no_point',
        'poin_tukar',
        'stok_minimum',
        'stok_maksimum',
        'stok_awal',
        'harga_pokok',
        'komisi_sales',
        'price_mode',
        'margin_persen',
        'harga_jual_default',
        'tiered_discount',
        'image_path',
        'acc_hpp',
        'acc_pendapatan_jual',
        'acc_pendapatan_jasa',
        'acc_persediaan',
        'acc_biaya_non_inv',
        'acc_retur_jual',
        'tax_option',
        'tax_ref_code',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_serial' => 'boolean',
        'no_point' => 'boolean',
        'poin_tukar' => 'float',
        'stok_minimum' => 'decimal:2',
        'stok_maksimum' => 'decimal:2',
        'stok_awal' => 'decimal:2',
        'harga_pokok' => 'decimal:2',
        'komisi_sales' => 'decimal:2',
        'margin_persen' => 'decimal:2',
        'harga_jual_default' => 'decimal:2',
    ];

    protected $appends = ['image_url'];

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        return Storage::disk('public')->url($this->image_path);
    }

    public function itemType(): BelongsTo
    {
        return $this->belongsTo(ItemType::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function unitConversions(): HasMany
    {
        return $this->hasMany(ItemUnit::class)->orderBy('konversi');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ItemPrice::class)->orderBy('min_qty');
    }

    public function discounts(): HasMany
    {
        return $this->hasMany(ItemDiscount::class);
    }

    public function assemblyComponents(): HasMany
    {
        return $this->hasMany(ItemAssembly::class, 'parent_item_id');
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ItemSerial::class)->orderBy('id');
    }
}
