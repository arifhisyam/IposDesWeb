<?php

use Database\Seeders\AccountSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3A - Fondasi Akuntansi (lanjutan):
 *  - Bagan akun: 8 kelompok (termasuk Pendapatan Lain & Biaya Lain), mata uang, keterangan.
 *  - Pemetaan akun otomatis dikelompokkan per tab Setting Perkiraan.
 *  - Saldo awal perkiraan (neraca awal).
 *  - Saldo awal piutang: faktur penjualan pembuka per pelanggan.
 *  - Akun retur penjualan per item (override Tab Akunting).
 */
return new class extends Migration
{
    private const ITEM_DEFAULTS = [
        'acc_hpp' => '5-1100',
        'acc_pendapatan_jual' => '4-1100',
        'acc_pendapatan_jasa' => '4-2000',
        'acc_persediaan' => '1-1301',
        'acc_biaya_non_inv' => '6-9001',
    ];

    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $t) {
            $t->string('kelompok', 20)->change();
            $t->string('mata_uang', 5)->default('IDR')->after('saldo_normal');
            $t->string('keterangan')->nullable()->after('mata_uang');
        });

        Schema::table('account_links', function (Blueprint $t) {
            $t->string('grup', 20)->default('LAIN')->after('account_kode');
        });

        Schema::create('account_opening_balances', function (Blueprint $t) {
            $t->id();
            $t->string('account_kode', 30)->unique();
            $t->date('tanggal');
            $t->decimal('debit', 18, 2)->default(0);
            $t->decimal('kredit', 18, 2)->default(0);
            $t->timestamps();
        });

        Schema::table('sales', function (Blueprint $t) {
            $t->boolean('is_saldo_awal')->default(false)->after('status_bayar');
            $t->string('no_faktur_ref', 40)->nullable()->after('is_saldo_awal');
        });

        // Override akun per item: NULL = ikut Setting Perkiraan. Nilai lama yang sama dengan
        // akun bawaan dikosongkan agar perubahan Setting Perkiraan langsung berlaku.
        Schema::table('items', function (Blueprint $t) {
            $t->string('acc_retur_jual', 30)->nullable()->after('acc_pendapatan_jasa');
            foreach (self::ITEM_DEFAULTS as $col => $default) {
                $t->string($col, 30)->nullable()->default(null)->change();
            }
        });
        foreach (self::ITEM_DEFAULTS as $col => $default) {
            DB::table('items')->where($col, $default)->update([$col => null]);
        }

        (new AccountSeeder)->run();
    }

    public function down(): void
    {
        foreach (self::ITEM_DEFAULTS as $col => $default) {
            DB::table('items')->whereNull($col)->update([$col => $default]);
        }
        Schema::table('items', function (Blueprint $t) {
            $t->dropColumn('acc_retur_jual');
            foreach (self::ITEM_DEFAULTS as $col => $default) {
                $t->string($col, 30)->default($default)->nullable(false)->change();
            }
        });
        Schema::table('sales', fn (Blueprint $t) => $t->dropColumn(['is_saldo_awal', 'no_faktur_ref']));
        Schema::dropIfExists('account_opening_balances');
        Schema::table('account_links', fn (Blueprint $t) => $t->dropColumn('grup'));
        Schema::table('accounts', fn (Blueprint $t) => $t->dropColumn(['mata_uang', 'keterangan']));
    }
};
