<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_groups', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama', 100);
            $table->decimal('potongan_persen', 6, 2)->default(0);
            $table->unsignedTinyInteger('level_harga')->default(1);
            $table->string('keterangan', 200)->nullable();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 40)->unique();
            $table->string('mata_uang', 10)->default('IDR');
            $table->string('nama', 150);
            $table->string('alamat', 255)->nullable();
            $table->string('kota', 80)->nullable();
            $table->string('provinsi', 80)->nullable();
            $table->string('negara', 80)->default('Indonesia');
            $table->string('kode_pos', 20)->nullable();
            $table->string('telepon', 40)->nullable();
            $table->string('fax', 40)->nullable();
            $table->string('kontak', 100)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('no_rek', 60)->nullable();
            $table->string('pemilik_rek', 120)->nullable();
            $table->string('bank', 80)->nullable();
            $table->string('npwp', 40)->nullable();
            $table->unsignedInteger('jatuh_tempo_hari')->default(0);
            $table->decimal('saldo_hutang', 18, 2)->default(0);
            $table->string('keterangan', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 40)->unique();
            $table->string('mata_uang', 10)->default('IDR');
            $table->string('nama', 150);
            $table->foreignId('customer_group_id')->nullable()->constrained('customer_groups')->nullOnDelete();
            $table->foreignId('region_id')->nullable()->constrained('regions')->nullOnDelete();
            $table->foreignId('sub_region_id')->nullable()->constrained('regions')->nullOnDelete();
            $table->string('alamat', 255)->nullable();
            $table->string('kota', 80)->nullable();
            $table->string('provinsi', 80)->nullable();
            $table->string('negara', 80)->default('Indonesia');
            $table->string('kode_pos', 20)->nullable();
            $table->string('telepon', 40)->nullable();
            $table->string('fax', 40)->nullable();
            $table->string('kontak', 100)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('no_rek', 60)->nullable();
            $table->string('pemilik_rek', 120)->nullable();
            $table->string('bank', 80)->nullable();
            $table->string('npwp', 40)->nullable();
            $table->decimal('limit_piutang', 18, 2)->default(0);
            $table->unsignedInteger('jatuh_tempo_hari')->default(0);
            $table->decimal('total_poin', 14, 2)->default(0);
            $table->decimal('saldo_piutang', 18, 2)->default(0);
            $table->string('keterangan', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('salespeople', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 40)->unique();
            $table->string('mata_uang', 10)->default('IDR');
            $table->string('nama', 150);
            $table->foreignId('region_id')->nullable()->constrained('regions')->nullOnDelete();
            $table->string('alamat', 255)->nullable();
            $table->string('kota', 80)->nullable();
            $table->string('provinsi', 80)->nullable();
            $table->string('negara', 80)->default('Indonesia');
            $table->string('kode_pos', 20)->nullable();
            $table->string('telepon', 40)->nullable();
            $table->string('fax', 40)->nullable();
            $table->string('kontak', 100)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('no_rek', 60)->nullable();
            $table->string('pemilik_rek', 120)->nullable();
            $table->string('bank', 80)->nullable();
            $table->decimal('komisi_persen', 6, 2)->default(0);
            $table->decimal('komisi_nominal', 15, 2)->default(0);
            $table->string('keterangan', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('point_settings', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 20)->default('none'); // none, gift, discount
            $table->decimal('nominal_per_point', 15, 2)->default(10000);
            $table->date('periode_dari')->nullable();
            $table->date('periode_sampai')->nullable();
            $table->string('non_member_kode', 40)->default('UMUM');
            $table->boolean('non_member_dapat_point')->default(false);
            $table->date('tukar_dari')->nullable();
            $table->date('tukar_sampai')->nullable();
            $table->text('keterangan_hadiah')->nullable();
            $table->decimal('nilai_tukar_per_point', 15, 2)->default(100);
            $table->unsignedInteger('masa_berlaku_hari')->default(15);
            $table->text('keterangan_potongan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('point_settings');
        Schema::dropIfExists('salespeople');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customer_groups');
    }
};
