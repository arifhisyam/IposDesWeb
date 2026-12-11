<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_counters', function (Blueprint $t) {
            $t->id();
            $t->string('prefix', 8);
            $t->string('kantor', 16);
            $t->string('periode', 4);
            $t->unsignedInteger('last')->default(0);
            $t->timestamps();
            $t->unique(['prefix', 'kantor', 'periode']);
        });

        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('no_transaksi', 32)->unique();
            $t->date('tanggal');
            $t->date('tgl_kirim')->nullable();
            $t->foreignId('supplier_id')->constrained('suppliers');
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->string('kantor', 16)->default('UTM');
            $t->string('mata_uang', 8)->default('IDR');
            $t->string('keterangan')->nullable();
            $t->decimal('subtotal', 18, 2)->default(0);
            $t->decimal('potongan', 18, 2)->default(0);
            $t->decimal('pajak_persen', 5, 2)->default(0);
            $t->decimal('pajak_nominal', 18, 2)->default(0);
            $t->decimal('biaya_lain', 18, 2)->default(0);
            $t->decimal('total', 18, 2)->default(0);
            $t->string('status', 12)->default('Open'); // Open|Sebagian|Selesai|Batal
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->index(['tanggal', 'status']);
        });

        Schema::create('purchase_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('items');
            $t->foreignId('unit_id')->constrained('units');
            $t->decimal('qty', 18, 4);
            $t->decimal('qty_base', 18, 4);
            $t->decimal('qty_diterima_base', 18, 4)->default(0);
            $t->decimal('harga', 18, 2);
            $t->string('diskon', 40)->nullable();
            $t->decimal('subtotal', 18, 2);
            $t->timestamps();
        });

        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->string('no_transaksi', 32)->unique();
            $t->date('tanggal');
            $t->foreignId('supplier_id')->constrained('suppliers');
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $t->string('kantor', 16)->default('UTM');
            $t->string('mata_uang', 8)->default('IDR');
            $t->string('keterangan')->nullable();
            $t->unsignedInteger('tempo_hari')->default(0);
            $t->date('jatuh_tempo')->nullable();
            $t->decimal('subtotal', 18, 2)->default(0);
            $t->decimal('potongan', 18, 2)->default(0);
            $t->decimal('pajak_persen', 5, 2)->default(0);
            $t->decimal('pajak_nominal', 18, 2)->default(0);
            $t->decimal('biaya_lain', 18, 2)->default(0);
            $t->decimal('total', 18, 2)->default(0);
            $t->string('cara_bayar', 12)->default('TUNAI'); // TUNAI|KREDIT|TRANSFER|EMONEY|BG_CEK
            $t->decimal('bayar', 18, 2)->default(0);
            $t->decimal('retur_total', 18, 2)->default(0);
            $t->decimal('terbayar', 18, 2)->default(0);   // hanya pembayaran berstatus Cair
            $t->decimal('sisa_hutang', 18, 2)->default(0);
            $t->string('status_bayar', 10)->default('Lunas'); // Lunas|Hutang
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->index(['tanggal', 'supplier_id']);
        });

        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
            $t->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->nullOnDelete();
            $t->foreignId('item_id')->constrained('items');
            $t->foreignId('unit_id')->constrained('units');
            $t->decimal('qty', 18, 4);
            $t->decimal('qty_base', 18, 4);
            $t->decimal('qty_retur_base', 18, 4)->default(0);
            $t->decimal('harga', 18, 2);
            $t->string('diskon', 40)->nullable();
            $t->decimal('subtotal', 18, 2);
            $t->decimal('harga_base', 18, 4)->default(0);
            $t->json('serials')->nullable();
            $t->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $t) {
            $t->id();
            $t->string('no_transaksi', 32)->unique();
            $t->date('tanggal');
            $t->foreignId('supplier_id')->constrained('suppliers');
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->foreignId('purchase_id')->nullable()->constrained('purchases')->nullOnDelete();
            $t->string('kantor', 16)->default('UTM');
            $t->string('mata_uang', 8)->default('IDR');
            $t->string('keterangan')->nullable();
            $t->decimal('total', 18, 2)->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_return_id')->constrained('purchase_returns')->cascadeOnDelete();
            $t->foreignId('purchase_item_id')->nullable()->constrained('purchase_items')->nullOnDelete();
            $t->foreignId('item_id')->constrained('items');
            $t->foreignId('unit_id')->constrained('units');
            $t->decimal('qty', 18, 4);
            $t->decimal('qty_base', 18, 4);
            $t->decimal('harga', 18, 2);
            $t->string('diskon', 40)->nullable();
            $t->decimal('subtotal', 18, 2);
            $t->json('serials')->nullable();
            $t->timestamps();
        });

        Schema::create('debt_payments', function (Blueprint $t) {
            $t->id();
            $t->string('no_transaksi', 32)->unique();
            $t->date('tanggal');
            $t->foreignId('supplier_id')->constrained('suppliers');
            $t->string('cara_bayar', 12); // TUNAI|TRANSFER|EMONEY|BG_CEK
            $t->unsignedBigInteger('bank_id')->nullable();
            $t->unsignedBigInteger('e_money_id')->nullable();
            $t->string('no_bg', 40)->nullable();
            $t->date('tgl_jatuh_tempo_bg')->nullable();
            $t->string('status', 10)->default('Cair'); // Pending|Cair|Tolak
            $t->date('tgl_cair')->nullable();
            $t->decimal('total', 18, 2)->default(0);
            $t->string('keterangan')->nullable();
            $t->unsignedBigInteger('source_purchase_id')->nullable(); // pembayaran otomatis dari faktur
            $t->string('kantor', 16)->default('UTM');
            $t->string('mata_uang', 8)->default('IDR');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->index(['tanggal', 'status']);
        });

        Schema::create('debt_payment_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('debt_payment_id')->constrained('debt_payments')->cascadeOnDelete();
            $t->foreignId('purchase_id')->constrained('purchases');
            $t->decimal('jumlah', 18, 2);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['debt_payment_items', 'debt_payments', 'purchase_return_items', 'purchase_returns', 'purchase_items', 'purchases', 'purchase_order_items', 'purchase_orders', 'document_counters'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
