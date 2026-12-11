<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Retur pembelian: cara pengembalian (potong hutang / kas masuk tunai / transfer bank).
 * - Saldo Awal Hutang: faktur pembuka per supplier (tanpa barang) yang dapat dilunasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_returns', function (Blueprint $t) {
            $t->string('cara_pengembalian', 12)->default('HUTANG')->after('total'); // HUTANG|TUNAI|TRANSFER
            $t->unsignedBigInteger('bank_id')->nullable()->after('cara_pengembalian');
            $t->decimal('potong_hutang', 18, 2)->default(0)->after('bank_id');
            $t->decimal('kas_masuk', 18, 2)->default(0)->after('potong_hutang');
        });
        // retur lama yang terhubung ke faktur selama ini memotong hutang penuh
        DB::table('purchase_returns')->whereNotNull('purchase_id')->update(['potong_hutang' => DB::raw('total')]);

        Schema::table('purchases', function (Blueprint $t) {
            $t->boolean('is_saldo_awal')->default(false)->after('status_bayar');
            $t->string('no_faktur_supplier', 40)->nullable()->after('is_saldo_awal');
        });
    }

    public function down(): void
    {
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn(['is_saldo_awal', 'no_faktur_supplier']));
        Schema::table('purchase_returns', fn (Blueprint $t) => $t->dropColumn(['cara_pengembalian', 'bank_id', 'potong_hutang', 'kas_masuk']));
    }
};
