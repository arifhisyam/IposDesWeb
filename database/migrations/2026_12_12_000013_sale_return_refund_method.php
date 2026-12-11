<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fase 5C - Retur Penjualan: cara pengembalian uang (Tunai/Transfer/E-Money) untuk porsi di luar piutang. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_returns', function (Blueprint $table) {
            $table->string('cara_refund', 20)->default('TUNAI')->after('keterangan');
            $table->foreignId('bank_id')->nullable()->after('cara_refund')->constrained('banks')->nullOnDelete();
            $table->foreignId('e_money_id')->nullable()->after('bank_id')->constrained('e_moneys')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sale_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('e_money_id');
            $table->dropConstrainedForeignId('bank_id');
            $table->dropColumn('cara_refund');
        });
    }
};
