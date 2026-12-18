<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->string('nik', 30)->nullable();
            $t->string('paspor', 30)->nullable();
            $t->string('dokumen_pembeli', 20)->default('TIN'); // TIN | National ID | Passport | Other ID (Coretax)
            $t->string('nitku', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['nik', 'paspor', 'dokumen_pembeli', 'nitku']));
    }
};
