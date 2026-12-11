<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fondasi akuntansi: Bagan Akun (COA), pemetaan akun default (account_links),
 * header jurnal & detail jurnal. Bagan akun default langsung diisi di sini
 * supaya setiap database baru (termasuk saat test) langsung bisa memposting jurnal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 30)->unique();
            $t->string('nama', 120);
            $t->string('kelompok', 12); // ASET|KEWAJIBAN|MODAL|PENDAPATAN|HPP|BEBAN
            $t->char('saldo_normal', 1); // D|K
            $t->string('parent_kode', 30)->nullable();
            $t->boolean('is_header')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('account_links', function (Blueprint $t) {
            $t->id();
            $t->string('kunci', 40)->unique();
            $t->string('account_kode', 30);
            $t->string('keterangan', 150)->nullable();
            $t->timestamps();
        });

        Schema::create('journals', function (Blueprint $t) {
            $t->id();
            $t->string('no_transaksi', 32);
            $t->date('tanggal');
            $t->string('kantor', 16)->default('UTM');
            $t->string('jenis', 20); // BELI|RETUR_BELI|BAYAR_HUTANG|BG_CAIR|BG_TOLAK|...
            $t->string('source_type', 40);
            $t->unsignedBigInteger('source_id');
            $t->string('tahap', 20)->default('POSTING');
            $t->string('keterangan')->nullable();
            $t->decimal('total', 18, 2)->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['source_type', 'source_id']);
            $t->index(['tanggal', 'jenis']);
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $t->string('account_kode', 30);
            $t->decimal('debit', 18, 2)->default(0);
            $t->decimal('kredit', 18, 2)->default(0);
            $t->string('keterangan')->nullable();
            $t->unsignedBigInteger('supplier_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('item_id')->nullable();
            $t->timestamps();
            $t->index('account_kode');
        });

        Schema::table('banks', function (Blueprint $t) {
            $t->string('account_kode', 30)->nullable()->after('biaya_admin');
        });
        Schema::table('e_moneys', function (Blueprint $t) {
            $t->string('account_kode', 30)->nullable()->after('biaya_admin');
        });

        $now = now();
        $coa = [
            // kode, nama, header?, parent
            ['1', 'ASET', true, null],
            ['1-1000', 'Aset Lancar', true, '1'],
            ['1-1101', 'Kas', false, '1-1000'],
            ['1-1201', 'Bank', false, '1-1000'],
            ['1-1250', 'E-Money / Dompet Digital', false, '1-1000'],
            ['1-1301', 'Persediaan Barang', false, '1-1000'],
            ['1-1401', 'Uang Muka Pembelian', false, '1-1000'],
            ['1-1501', 'PPN Masukan', false, '1-1000'],
            ['1-1601', 'Piutang Usaha', false, '1-1000'],
            ['1-1701', 'Piutang Giro (BG Masuk)', false, '1-1000'],
            ['2', 'KEWAJIBAN', true, null],
            ['2-1000', 'Kewajiban Lancar', true, '2'],
            ['2-1101', 'Hutang Usaha', false, '2-1000'],
            ['2-1201', 'Hutang Giro (BG Keluar)', false, '2-1000'],
            ['2-1301', 'PPN Keluaran', false, '2-1000'],
            ['2-1401', 'Uang Muka Penjualan', false, '2-1000'],
            ['3', 'MODAL', true, null],
            ['3-1101', 'Modal Pemilik', false, '3'],
            ['3-2101', 'Laba Ditahan', false, '3'],
            ['3-9999', 'Ekuitas Saldo Awal', false, '3'],
            ['4', 'PENDAPATAN', true, null],
            ['4-1100', 'Penjualan Barang', false, '4'],
            ['4-2000', 'Pendapatan Jasa', false, '4'],
            ['4-3100', 'Pendapatan Lain-lain', false, '4'],
            ['5', 'HARGA POKOK PENJUALAN', true, null],
            ['5-1100', 'Harga Pokok Penjualan', false, '5'],
            ['6', 'BEBAN', true, null],
            ['6-1101', 'Biaya Lain-lain Pembelian', false, '6'],
            ['6-9001', 'Biaya Non Inventory', false, '6'],
            ['6-9101', 'Biaya Administrasi Bank', false, '6'],
        ];
        $kelompok = ['1' => 'ASET', '2' => 'KEWAJIBAN', '3' => 'MODAL', '4' => 'PENDAPATAN', '5' => 'HPP', '6' => 'BEBAN'];
        DB::table('accounts')->insert(array_map(fn ($a) => [
            'kode' => $a[0], 'nama' => $a[1], 'is_header' => $a[2], 'parent_kode' => $a[3],
            'kelompok' => $kelompok[$a[0][0]], 'saldo_normal' => in_array($a[0][0], ['1', '5', '6'], true) ? 'D' : 'K',
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $coa));

        $links = [
            ['kas', '1-1101', 'Kas (pembayaran tunai)'],
            ['bank', '1-1201', 'Bank default (bila bank belum punya akun)'],
            ['emoney', '1-1250', 'E-Money default'],
            ['persediaan', '1-1301', 'Persediaan default'],
            ['uang_muka_beli', '1-1401', 'Uang muka / DP pembelian'],
            ['ppn_masukan', '1-1501', 'PPN Masukan'],
            ['hutang_usaha', '2-1101', 'Hutang Usaha (supplier)'],
            ['hutang_giro', '2-1201', 'Hutang Giro / BG keluar belum cair'],
            ['biaya_lain_beli', '6-1101', 'Biaya lain-lain pada faktur pembelian'],
            ['biaya_non_inv', '6-9001', 'Beban item non-inventory / jasa'],
            ['saldo_awal', '3-9999', 'Lawan saldo awal'],
        ];
        DB::table('account_links')->insert(array_map(fn ($l) => [
            'kunci' => $l[0], 'account_kode' => $l[1], 'keterangan' => $l[2], 'created_at' => $now, 'updated_at' => $now,
        ], $links));
    }

    public function down(): void
    {
        Schema::table('e_moneys', fn (Blueprint $t) => $t->dropColumn('account_kode'));
        Schema::table('banks', fn (Blueprint $t) => $t->dropColumn('account_kode'));
        foreach (['journal_lines', 'journals', 'account_links', 'accounts'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
