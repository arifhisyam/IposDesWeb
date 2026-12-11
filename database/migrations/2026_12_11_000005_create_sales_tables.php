<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->string('no_transaksi', 50)->unique();
            $table->date('tanggal');
            $table->date('tgl_kirim')->nullable();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('salesperson_id')->nullable()->constrained('salespeople')->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->string('kantor', 20)->default('UTM');
            $table->string('mata_uang', 10)->default('IDR');
            $table->text('keterangan')->nullable();
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('potongan', 18, 2)->default(0);
            $table->decimal('pajak_persen', 5, 2)->default(0);
            $table->decimal('pajak_nominal', 18, 2)->default(0);
            $table->decimal('biaya_lain', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->string('status', 20)->default('Open'); // Open, Sebagian, Selesai, Batal
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('unit_id')->constrained('units');
            $table->decimal('qty', 15, 4);
            $table->decimal('qty_base', 15, 4);
            $table->decimal('qty_terkirim_base', 15, 4)->default(0);
            $table->decimal('harga', 18, 2);
            $table->string('diskon', 50)->nullable();
            $table->decimal('subtotal', 18, 2);
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('no_transaksi', 50)->unique();
            $table->date('tanggal');
            $table->string('channel', 20)->default('BACKOFFICE'); // BACKOFFICE, KASIR
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('salesperson_id')->nullable()->constrained('salespeople')->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->foreignId('sales_order_id')->nullable()->constrained('sales_orders')->nullOnDelete();
            $table->string('kantor', 20)->default('UTM');
            $table->string('mata_uang', 10)->default('IDR');
            $table->string('no_faktur_pajak', 60)->nullable();
            $table->text('keterangan')->nullable();
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('potongan', 18, 2)->default(0);
            $table->decimal('pajak_persen', 5, 2)->default(0);
            $table->decimal('pajak_nominal', 18, 2)->default(0);
            $table->decimal('biaya_lain', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('retur_total', 18, 2)->default(0);
            $table->decimal('terbayar', 18, 2)->default(0);
            $table->decimal('sisa_piutang', 18, 2)->default(0);
            $table->unsignedInteger('tempo_hari')->default(0);
            $table->date('jatuh_tempo')->nullable();
            $table->string('cara_bayar', 20)->default('TUNAI'); // TUNAI, KREDIT, TRANSFER, EMONEY, BG_CEK
            $table->decimal('bayar', 18, 2)->default(0);
            $table->decimal('kembalian', 18, 2)->default(0);
            $table->string('status_bayar', 20)->default('Lunas'); // Lunas, Piutang, Pending
            $table->decimal('point_earned', 15, 2)->default(0);
            $table->string('komputer', 60)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('sales_order_item_id')->nullable()->constrained('sales_order_items')->nullOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('unit_id')->constrained('units');
            $table->decimal('qty', 15, 4);
            $table->decimal('qty_base', 15, 4);
            $table->decimal('qty_retur_base', 15, 4)->default(0);
            $table->decimal('harga', 18, 2);
            $table->string('diskon', 50)->nullable();
            $table->decimal('subtotal', 18, 2);
            $table->decimal('harga_pokok_saat_jual', 18, 4)->default(0);
            $table->decimal('komisi_sales', 18, 2)->default(0);
            $table->json('serials')->nullable();
            $table->timestamps();
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->string('no_transaksi', 50)->unique();
            $table->date('tanggal');
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->string('kantor', 20)->default('UTM');
            $table->string('mata_uang', 10)->default('IDR');
            $table->text('keterangan')->nullable();
            $table->decimal('total', 18, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained('sale_returns')->cascadeOnDelete();
            $table->foreignId('sale_item_id')->nullable()->constrained('sale_items')->nullOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('unit_id')->constrained('units');
            $table->decimal('qty', 15, 4);
            $table->decimal('qty_base', 15, 4);
            $table->decimal('harga', 18, 2);
            $table->string('diskon', 50)->nullable();
            $table->decimal('subtotal', 18, 2);
            $table->json('serials')->nullable();
            $table->timestamps();
        });

        Schema::create('receivable_payments', function (Blueprint $table) {
            $table->id();
            $table->string('no_transaksi', 50)->unique();
            $table->date('tanggal');
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('source_sale_id')->nullable()->constrained('sales')->cascadeOnDelete();
            $table->string('cara_bayar', 20)->default('TUNAI'); // TUNAI, TRANSFER, EMONEY, BG_CEK
            $table->foreignId('bank_id')->nullable()->constrained('banks')->nullOnDelete();
            $table->foreignId('e_money_id')->nullable()->constrained('e_moneys')->nullOnDelete();
            $table->string('no_bg', 80)->nullable();
            $table->date('tgl_jatuh_tempo_bg')->nullable();
            $table->date('tgl_cair')->nullable();
            $table->string('status', 20)->default('Lunas'); // Lunas, Pending, Cair, Tolak
            $table->string('mata_uang', 10)->default('IDR');
            $table->decimal('total', 18, 2)->default(0);
            $table->text('keterangan')->nullable();
            $table->string('kantor', 20)->default('UTM');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('receivable_payment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receivable_payment_id')->constrained('receivable_payments')->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->decimal('jumlah', 18, 2);
            $table->timestamps();
        });

        Schema::create('customer_point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->string('no_transaksi', 50)->index();
            $table->string('tipe', 20)->default('EARN'); // EARN, REDEEM, CANCEL
            $table->date('tanggal');
            $table->decimal('total_transaksi', 18, 2)->default(0);
            $table->decimal('points', 15, 2)->default(0);
            $table->string('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_point_transactions');
        Schema::dropIfExists('receivable_payment_items');
        Schema::dropIfExists('receivable_payments');
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('sales_order_items');
        Schema::dropIfExists('sales_orders');
    }
};
