<?php

use Database\Seeders\AccountSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5A - Penjualan Back Office:
 *  - DP (uang muka) saat Pesanan Penjualan + pemotongannya di faktur penjualan.
 *  - Diskon nota bertingkat (mis. "5+2") di SO & faktur.
 *  - Hingga 4 sales per faktur beserta porsi & komisinya.
 *  - HPP per baris dibekukan saat jual (termasuk komponen rakitan).
 *  - Akun "Uang Muka Penjualan" pada Setting Perkiraan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $t) {
            $t->string('diskon_nota', 50)->nullable()->after('subtotal');
            $t->decimal('dp', 18, 2)->default(0)->after('total');
            $t->string('dp_cara_bayar', 12)->nullable()->after('dp'); // TUNAI|TRANSFER|EMONEY
            $t->unsignedBigInteger('dp_bank_id')->nullable()->after('dp_cara_bayar');
            $t->unsignedBigInteger('dp_e_money_id')->nullable()->after('dp_bank_id');
            $t->decimal('dp_terpakai', 18, 2)->default(0)->after('dp_e_money_id');
            $t->date('berlaku_sampai')->nullable()->after('tgl_kirim'); // masa berlaku penawaran harga
        });

        Schema::table('sales', function (Blueprint $t) {
            $t->string('diskon_nota', 50)->nullable()->after('subtotal');
            $t->decimal('dp_so', 18, 2)->default(0)->after('total');
            $t->decimal('total_hpp', 18, 2)->default(0)->after('dp_so');
            $t->decimal('total_komisi', 18, 2)->default(0)->after('total_hpp');
        });

        Schema::table('sale_items', function (Blueprint $t) {
            $t->decimal('hpp_total', 18, 2)->nullable()->after('harga_pokok_saat_jual');
            $t->string('sumber_harga', 20)->nullable()->after('harga'); // DEFAULT|QTY|LEVEL|SATUAN|MANUAL|SO
        });

        Schema::create('sale_salespeople', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $t->foreignId('salesperson_id')->constrained('salespeople');
            $t->unsignedTinyInteger('urutan'); // 1..4
            $t->decimal('porsi_persen', 6, 2)->default(0);
            $t->decimal('komisi', 18, 2)->default(0);
            $t->timestamps();
            $t->unique(['sale_id', 'urutan']);
        });

        (new AccountSeeder)->run(); // menambah pemetaan 'uang_muka_jual' bila belum ada
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_salespeople');
        Schema::table('sale_items', fn (Blueprint $t) => $t->dropColumn(['hpp_total', 'sumber_harga']));
        Schema::table('sales', fn (Blueprint $t) => $t->dropColumn(['diskon_nota', 'dp_so', 'total_hpp', 'total_komisi']));
        Schema::table('sales_orders', fn (Blueprint $t) => $t->dropColumn([
            'diskon_nota', 'dp', 'dp_cara_bayar', 'dp_bank_id', 'dp_e_money_id', 'dp_terpakai', 'berlaku_sampai',
        ]));
    }
};
