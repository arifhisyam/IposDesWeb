<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fase 8B: Customer Display, tema per user. (Pengaturan printer/tema sistem memakai tabel app_settings Fase 8A.) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_displays', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 80);
            $t->string('tipe', 20)->default('web_serial'); // web_serial | dual_screen
            $t->unsignedInteger('baudrate')->nullable();
            $t->string('template', 20)->default('generic'); // generic | led8n | vfd_cd5220 (web_serial)
            $t->unsignedTinyInteger('baris')->default(2);
            $t->unsignedTinyInteger('kolom')->default(20);
            $t->boolean('is_active')->default(false);
            $t->timestamps();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('theme', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('theme');
        });
        Schema::dropIfExists('customer_displays');
    }
};
