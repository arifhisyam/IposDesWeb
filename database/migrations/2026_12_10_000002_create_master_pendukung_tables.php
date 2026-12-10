<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('keterangan', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('item_types', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama', 100);
            $table->string('keterangan', 200)->nullable();
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama', 100);
            $table->string('keterangan', 200)->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('fungsi', 50)->default('Gudang');
            $table->string('keterangan', 150)->nullable();
            $table->string('alamat', 255)->nullable();
            $table->string('telepon', 40)->nullable();
            $table->string('fax', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama_bank', 120);
            $table->string('no_rekening', 60)->nullable();
            $table->string('atas_nama', 120)->nullable();
            $table->decimal('biaya_admin', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('e_moneys', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('keterangan', 150);
            $table->decimal('biaya_admin', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama', 120);
            $table->foreignId('parent_id')->nullable()->constrained('regions')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('price_ciphers', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('digit')->unique();
            $table->string('huruf', 10)->nullable();
            $table->string('keterangan', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('master_number_settings', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 30)->unique();
            $table->string('label', 60);
            $table->string('prefix', 20)->default('');
            $table->string('separator', 10)->default('');
            $table->unsignedTinyInteger('digit_count')->default(4);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_number_settings');
        Schema::dropIfExists('price_ciphers');
        Schema::dropIfExists('regions');
        Schema::dropIfExists('e_moneys');
        Schema::dropIfExists('banks');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('item_types');
        Schema::dropIfExists('units');
    }
};
