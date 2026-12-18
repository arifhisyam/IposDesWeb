<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_returns', function (Blueprint $t) {
            $t->decimal('potongan', 18, 2)->default(0);
            $t->decimal('pajak_persen', 5, 2)->default(0);
            $t->decimal('pajak_nominal', 18, 2)->default(0);
            $t->decimal('biaya_lain', 18, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('purchase_returns', function (Blueprint $t) {
            $t->dropColumn(['potongan', 'pajak_persen', 'pajak_nominal', 'biaya_lain']);
        });
    }
};
