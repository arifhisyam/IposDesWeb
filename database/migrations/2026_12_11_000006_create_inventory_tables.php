<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_documents', function (Blueprint $table) {
            $table->id();
            $table->string('no_transaksi', 80)->unique();
            $table->string('tipe', 20)->index(); // SALDO_AWAL, MASUK, KELUAR, OPNAME, TRANSFER
            $table->dateTime('tanggal')->index();
            $table->string('kantor', 20)->default('UTM');
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('warehouse_to_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('akun_kode', 30)->nullable();
            $table->string('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('inventory_document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('inventory_documents')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('qty', 15, 2)->default(0);
            $table->decimal('qty_base', 15, 2)->default(0);
            $table->decimal('harga', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('buku', 15, 2)->nullable();
            $table->decimal('fisik', 15, 2)->nullable();
            $table->decimal('selisih', 15, 2)->nullable();
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_line_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_id')->constrained('inventory_document_lines')->cascadeOnDelete();
            $table->string('serial_number', 120);
            $table->timestamps();

            $table->unique(['line_id', 'serial_number']);
        });

        // Snapshot hasil "Proses Bulanan" (dipakai halaman Mutasi Item).
        Schema::create('stock_period_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->string('periode', 7); // YYYY-MM
            $table->decimal('qty_awal', 15, 2)->default(0);
            $table->decimal('nilai_awal', 18, 2)->default(0);
            $table->decimal('qty_masuk', 15, 2)->default(0);
            $table->decimal('nilai_masuk', 18, 2)->default(0);
            $table->decimal('qty_keluar', 15, 2)->default(0);
            $table->decimal('nilai_keluar', 18, 2)->default(0);
            $table->decimal('qty_akhir', 15, 2)->default(0);
            $table->decimal('nilai_akhir', 18, 2)->default(0);
            $table->timestamps();

            $table->unique(['item_id', 'warehouse_id', 'periode']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('document_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['document_id']);
            $table->dropColumn('document_id');
        });

        Schema::dropIfExists('stock_period_balances');
        Schema::dropIfExists('inventory_line_serials');
        Schema::dropIfExists('inventory_document_lines');
        Schema::dropIfExists('inventory_documents');
    }
};
