<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5B - Kasir POS: split payment, hold/recall, tukar point (diskon / barang).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            // Point yang dibutuhkan untuk menukar 1 satuan dasar item sebagai hadiah (0 = tidak bisa ditukar).
            $table->decimal('poin_tukar', 15, 2)->default(0)->after('no_point');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('point_redeemed', 15, 2)->default(0)->after('point_earned');
            $table->decimal('point_redeem_value', 18, 2)->default(0)->after('point_redeemed');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->boolean('tukar_poin')->default(false);
            $table->decimal('poin_dipakai', 15, 2)->default(0);
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->unsignedTinyInteger('urutan')->default(1);
            $table->string('metode', 20); // TUNAI, DEBIT, KREDIT, EMONEY, TRANSFER
            $table->foreignId('bank_id')->nullable()->constrained('banks')->nullOnDelete();
            $table->foreignId('e_money_id')->nullable()->constrained('e_moneys')->nullOnDelete();
            $table->string('no_ref', 80)->nullable();          // 4 digit kartu / no referensi EDC
            $table->decimal('diterima', 18, 2)->default(0);    // uang yang diserahkan pelanggan
            $table->decimal('jumlah', 18, 2)->default(0);      // porsi yang melunasi faktur
            $table->timestamps();
        });

        Schema::create('pos_holds', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('label', 120)->nullable();
            $table->decimal('total', 18, 2)->default(0);
            $table->unsignedInteger('jumlah_item')->default(0);
            $table->json('payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_holds');
        Schema::dropIfExists('sale_payments');
        Schema::table('sale_items', fn (Blueprint $t) => $t->dropColumn(['tukar_poin', 'poin_dipakai']));
        Schema::table('sales', fn (Blueprint $t) => $t->dropColumn(['point_redeemed', 'point_redeem_value']));
        Schema::table('items', fn (Blueprint $t) => $t->dropColumn('poin_tukar'));
    }
};
