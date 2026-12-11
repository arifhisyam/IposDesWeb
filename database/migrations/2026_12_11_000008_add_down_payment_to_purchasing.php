<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DP (uang muka) saat Pesanan Pembelian dan pemotongannya pada faktur Pembelian.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $t) {
            $t->decimal('dp', 18, 2)->default(0)->after('total');
            $t->string('dp_cara_bayar', 12)->nullable()->after('dp'); // TUNAI|TRANSFER|EMONEY
            $t->unsignedBigInteger('dp_bank_id')->nullable()->after('dp_cara_bayar');
            $t->unsignedBigInteger('dp_e_money_id')->nullable()->after('dp_bank_id');
            $t->decimal('dp_terpakai', 18, 2)->default(0)->after('dp_e_money_id');
        });

        Schema::table('purchases', function (Blueprint $t) {
            $t->decimal('dp_po', 18, 2)->default(0)->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn('dp_po'));
        Schema::table('purchase_orders', fn (Blueprint $t) => $t->dropColumn(['dp', 'dp_cara_bayar', 'dp_bank_id', 'dp_e_money_id', 'dp_terpakai']));
    }
};
