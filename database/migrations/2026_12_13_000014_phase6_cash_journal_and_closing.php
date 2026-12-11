<?php

use Database\Seeders\AccountSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6 - Transaksi Akuntansi & Proses Tutup Periode:
 *  - Kas Masuk / Kas Keluar / Kas Transfer (header + baris akun lawan).
 *  - Penguncian periode bulanan, snapshot saldo akun per bulan, tutup buku tahunan.
 *  - Saldo awal tahun buku (carry-forward) yang dapat dibaca langsung laporan Fase 7C.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_transactions', function (Blueprint $t) {
            $t->id();
            $t->string('jenis', 10); // MASUK | KELUAR | TRANSFER
            $t->string('no_transaksi', 40);
            $t->date('tanggal');
            $t->string('kantor', 16)->default('UTM');
            $t->string('account_kode', 30); // akun kas/bank utama (Transfer: akun asal)
            $t->string('account_tujuan', 30)->nullable(); // hanya Transfer
            $t->string('keterangan')->nullable();
            $t->string('mata_uang', 5)->default('IDR');
            $t->decimal('total', 18, 2)->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();

            $t->unique(['jenis', 'no_transaksi']);
            $t->index(['jenis', 'tanggal']);
        });

        Schema::create('cash_transaction_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cash_transaction_id')->constrained('cash_transactions')->cascadeOnDelete();
            $t->string('account_kode', 30); // akun lawan
            $t->string('keterangan')->nullable();
            $t->decimal('jumlah', 18, 2);
            $t->timestamps();
        });

        Schema::table('journals', function (Blueprint $t) {
            $t->unsignedBigInteger('updated_by')->nullable()->after('created_by');
        });

        Schema::create('accounting_periods', function (Blueprint $t) {
            $t->id();
            $t->string('periode', 7)->unique(); // YYYY-MM
            $t->string('status', 10)->default('LOCKED'); // LOCKED | OPEN (dibuka kembali)
            $t->timestamp('locked_at')->nullable();
            $t->unsignedBigInteger('locked_by')->nullable();
            $t->timestamp('unlocked_at')->nullable();
            $t->unsignedBigInteger('unlocked_by')->nullable();
            $t->string('alasan_buka')->nullable();
            $t->timestamps();
        });

        // Snapshot hasil Proses Bulanan. Nilai bertanda: debit positif, kredit negatif.
        Schema::create('account_period_balances', function (Blueprint $t) {
            $t->id();
            $t->string('periode', 7);
            $t->string('account_kode', 30);
            $t->decimal('saldo_awal', 18, 2)->default(0);
            $t->decimal('mutasi_debit', 18, 2)->default(0);
            $t->decimal('mutasi_kredit', 18, 2)->default(0);
            $t->decimal('saldo_akhir', 18, 2)->default(0);
            $t->timestamps();

            $t->unique(['periode', 'account_kode']);
        });

        Schema::create('fiscal_years', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('tahun')->unique();
            $t->string('status', 10)->default('CLOSED'); // CLOSED | OPEN (dibuka kembali)
            $t->decimal('laba_bersih', 18, 2)->default(0);
            $t->unsignedBigInteger('closing_journal_id')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->unsignedBigInteger('closed_by')->nullable();
            $t->timestamp('reopened_at')->nullable();
            $t->unsignedBigInteger('reopened_by')->nullable();
            $t->string('alasan_buka')->nullable();
            $t->timestamps();
        });

        // Saldo awal tahun buku (carry-forward): akun riil = saldo akhir tahun sebelumnya,
        // akun nominal = 0 (tidak disimpan). Dibaca langsung oleh Buku Besar/Neraca Saldo/Neraca.
        Schema::create('account_year_openings', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('tahun'); // tahun buku yang DIBUKA oleh saldo ini
            $t->string('account_kode', 30);
            $t->decimal('debit', 18, 2)->default(0);
            $t->decimal('kredit', 18, 2)->default(0);
            $t->timestamps();

            $t->unique(['tahun', 'account_kode']);
        });

        Schema::create('closing_logs', function (Blueprint $t) {
            $t->id();
            $t->string('tipe', 10); // BULAN | TAHUN
            $t->string('periode', 7); // YYYY-MM atau YYYY
            $t->string('aksi', 10); // LOCK | UNLOCK | CLOSE | REOPEN
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('alasan')->nullable();
            $t->timestamps();

            $t->index(['tipe', 'periode']);
        });

        $now = now();
        DB::table('permissions')->updateOrInsert(
            ['key' => 'proses.buka_kunci'],
            ['module' => 'Proses Data', 'label' => 'Buka Kunci Periode & Buka Tutup Tahun', 'created_at' => $now, 'updated_at' => $now],
        );

        (new AccountSeeder)->run(); // menambah pemetaan laba_ditahan
    }

    public function down(): void
    {
        DB::table('permissions')->where('key', 'proses.buka_kunci')->delete();
        DB::table('account_links')->where('kunci', 'laba_ditahan')->delete();

        foreach (['closing_logs', 'account_year_openings', 'fiscal_years', 'account_period_balances', 'accounting_periods', 'cash_transaction_lines', 'cash_transactions'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('journals', fn (Blueprint $t) => $t->dropColumn('updated_by'));
    }
};
