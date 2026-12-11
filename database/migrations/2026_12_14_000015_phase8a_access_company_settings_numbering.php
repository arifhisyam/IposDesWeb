<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fase 8A: hak akses granular, akses akun buku besar, data perusahaan, pengaturan umum, format nomor transaksi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_group_permissions', function (Blueprint $t) {
            $t->boolean('can_lock')->default(false); // "Kunci No & Tgl" (tab Transaksi)
        });

        Schema::table('user_groups', function (Blueprint $t) {
            // Default true agar grup lama tidak kehilangan akses; grup baru dari UI mengirim nilainya sendiri.
            $t->boolean('all_ledger_accounts')->default(true);
        });

        Schema::create('user_group_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_group_id')->constrained('user_groups')->cascadeOnDelete();
            $t->string('account_kode', 30);
            $t->unsignedTinyInteger('slot')->default(1); // Akun Akses 1..4
            $t->timestamps();
            $t->unique(['user_group_id', 'account_kode']);
        });

        Schema::create('company_profiles', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 150)->default('');
            $t->string('alamat1', 200)->nullable();
            $t->string('alamat2', 200)->nullable();
            $t->string('telepon', 40)->nullable();
            $t->string('fax', 40)->nullable();
            $t->string('npwp', 40)->nullable();
            $t->string('nitku', 40)->nullable();
            $t->string('tanggal_pkp', 40)->nullable();
            $t->string('logo_path')->nullable();
            $t->boolean('is_activated')->default(false);
            $t->string('activation_code', 60)->nullable();
            $t->timestamps();
        });

        Schema::create('app_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key', 80)->unique();
            $t->text('value')->nullable(); // JSON
            $t->timestamps();
        });

        Schema::create('transaction_number_formats', function (Blueprint $t) {
            $t->id();
            $t->string('kantor', 16);
            $t->string('prefix', 8); // kode modul = prefix dokumen (BL, JL, KM, ...)
            $t->json('format_parts'); // maks. 7 slot: token [BLN] [THN] [BLNTHN] [CNT] [DEPT] atau teks bebas
            $t->unsignedTinyInteger('digit_count')->default(4);
            $t->string('reset_mode', 10)->default('monthly'); // monthly|yearly|never
            $t->timestamps();
            $t->unique(['kantor', 'prefix']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_number_formats');
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('company_profiles');
        Schema::dropIfExists('user_group_accounts');
        Schema::table('user_groups', function (Blueprint $t) {
            $t->dropColumn('all_ledger_accounts');
        });
        Schema::table('user_group_permissions', function (Blueprint $t) {
            $t->dropColumn('can_lock');
        });
    }
};
