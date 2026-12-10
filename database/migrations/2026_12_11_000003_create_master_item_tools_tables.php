<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('no_transaksi', 80)->index();
            $table->string('kantor', 20)->default('UTM');
            $table->dateTime('tanggal')->index();
            $table->string('tipe', 30); // SALDO_AWAL, BELI, JUAL, MASUK, KELUAR, OPNAME, TRANSFER, RETUR
            $table->string('keterangan')->nullable();
            $table->decimal('qty_masuk', 15, 2)->default(0);
            $table->decimal('qty_keluar', 15, 2)->default(0);
            $table->string('relasi_nama')->nullable();
            $table->timestamps();
        });

        Schema::create('barcode_templates', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 80)->unique();
            $table->decimal('width_mm', 8, 2)->default(50);
            $table->decimal('height_mm', 8, 2)->default(25);
            $table->unsignedInteger('columns')->default(2);
            $table->boolean('show_price')->default(true);
            $table->boolean('show_name')->default(true);
            $table->timestamps();
        });

        Schema::create('period_discounts', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 60)->unique();
            $table->string('nama')->nullable();
            $table->string('tipe_periode', 30)->default('tanggal'); // tanggal, hari, jam, selamanya
            $table->date('tanggal_mulai')->nullable();
            $table->date('tanggal_selesai')->nullable();
            $table->json('hari_aktif')->nullable();
            $table->string('jam_mulai', 10)->nullable();
            $table->string('jam_selesai', 10)->nullable();
            $table->decimal('pot_1', 8, 2)->default(0);
            $table->decimal('pot_2', 8, 2)->default(0);
            $table->decimal('pot_3', 8, 2)->default(0);
            $table->decimal('pot_4', 8, 2)->default(0);
            $table->integer('prioritas')->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('applies_to_all')->default(true);
            $table->timestamps();
        });

        Schema::create('period_discount_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_discount_id')->constrained('period_discounts')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['period_discount_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('period_discount_items');
        Schema::dropIfExists('period_discounts');
        Schema::dropIfExists('barcode_templates');
        Schema::dropIfExists('stock_movements');
    }
};
