<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 60)->unique();
            $table->string('barcode', 100)->nullable()->index();
            $table->string('nama')->index();
            $table->string('tipe', 30)->default('barang'); // barang, rakitan, non_inventory, jasa
            $table->foreignId('item_type_id')->nullable()->constrained('item_types')->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('base_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('mata_uang', 10)->default('IDR');
            $table->string('rak', 50)->nullable();
            $table->text('keterangan')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_serial')->default(false);
            $table->boolean('no_point')->default(false);
            $table->decimal('stok_minimum', 15, 2)->default(0);
            $table->decimal('stok_maksimum', 15, 2)->default(0);
            $table->decimal('stok_awal', 15, 2)->default(0);
            $table->decimal('harga_pokok', 18, 2)->default(0);
            $table->decimal('komisi_sales', 18, 2)->default(0);
            $table->string('price_mode', 20)->default('single'); // single, qty, level, unit
            $table->decimal('margin_persen', 8, 2)->default(0);
            $table->decimal('harga_jual_default', 18, 2)->default(0);
            $table->string('tiered_discount', 50)->nullable();
            $table->string('image_path')->nullable();
            $table->string('acc_hpp', 30)->default('5-1100');
            $table->string('acc_pendapatan_jual', 30)->default('4-1100');
            $table->string('acc_pendapatan_jasa', 30)->default('4-2000');
            $table->string('acc_persediaan', 30)->default('1-1301');
            $table->string('acc_biaya_non_inv', 30)->default('6-9001');
            $table->string('tax_option', 50)->nullable();
            $table->string('tax_ref_code', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('item_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->decimal('konversi', 15, 4)->default(1);
            $table->string('barcode', 100)->nullable()->index();
            $table->decimal('harga_pokok', 18, 2)->default(0);
            $table->decimal('komisi_sales', 18, 2)->default(0);
            $table->decimal('berat', 15, 4)->default(0);
            $table->boolean('is_default_beli')->default(false);
            $table->boolean('is_default_jual')->default(false);
            $table->timestamps();

            $table->unique(['item_id', 'unit_id']);
        });

        Schema::create('item_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('mode', 20); // qty, level, unit
            $table->decimal('min_qty', 15, 2)->default(0);
            $table->decimal('max_qty', 15, 2)->default(0);
            $table->foreignId('customer_group_id')->nullable()->constrained('customer_groups')->nullOnDelete();
            $table->string('level_harga', 30)->nullable();
            $table->decimal('margin_persen', 8, 2)->default(0);
            $table->decimal('harga_jual', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('item_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('customer_group_id')->nullable()->constrained('customer_groups')->nullOnDelete();
            $table->decimal('pot_1', 8, 2)->default(0);
            $table->decimal('pot_2', 8, 2)->default(0);
            $table->decimal('pot_3', 8, 2)->default(0);
            $table->decimal('pot_4', 8, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('item_assemblies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('component_item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('qty', 15, 4)->default(1);
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });

        Schema::create('item_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('serial_number', 120);
            $table->string('status', 20)->default('available'); // available, sold, returned
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['item_id', 'serial_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_serials');
        Schema::dropIfExists('item_assemblies');
        Schema::dropIfExists('item_discounts');
        Schema::dropIfExists('item_prices');
        Schema::dropIfExists('item_units');
        Schema::dropIfExists('items');
    }
};
