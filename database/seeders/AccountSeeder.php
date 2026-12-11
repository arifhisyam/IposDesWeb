<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Bagan Akun (Chart of Accounts) standar toko/ritel iPos 4.0 + pemetaan akun otomatis.
 *
 * Aman dijalankan berulang: akun/pemetaan yang sudah ada TIDAK ditimpa (nama/akun pilihan user
 * tetap), hanya yang belum ada yang ditambahkan. Dipanggil juga oleh migrasi fondasi akuntansi
 * agar setiap database baru langsung memiliki akun yang dibutuhkan posting jurnal otomatis.
 */
class AccountSeeder extends Seeder
{
    /** Kelompok akun (tab Daftar Perkiraan) => [label, digit awal kode, saldo normal]. */
    public const GROUPS = [
        'ASET' => ['Aktiva', '1', 'D'],
        'KEWAJIBAN' => ['Kewajiban', '2', 'K'],
        'MODAL' => ['Modal', '3', 'K'],
        'PENDAPATAN' => ['Pendapatan', '4', 'K'],
        'HPP' => ['HPP', '5', 'D'],
        'BEBAN' => ['Biaya', '6', 'D'],
        'PENDAPATAN_LAIN' => ['Pendapatan Lain', '7', 'K'],
        'BEBAN_LAIN' => ['Biaya Lain', '8', 'D'],
    ];

    /** kode, nama, header?, induk, saldo normal (null = ikut kelompok) */
    public const COA = [
        ['1', 'AKTIVA', true, null],
        ['1-1000', 'Aktiva Lancar', true, '1'],
        ['1-1101', 'Kas', false, '1-1000'],
        ['1-1102', 'Kas Kecil', false, '1-1000'],
        ['1-1201', 'Bank', false, '1-1000'],
        ['1-1250', 'E-Money / Dompet Digital', false, '1-1000'],
        ['1-1301', 'Persediaan Barang', false, '1-1000'],
        ['1-1401', 'Uang Muka Pembelian', false, '1-1000'],
        ['1-1501', 'PPN Masukan', false, '1-1000'],
        ['1-1601', 'Piutang Usaha', false, '1-1000'],
        ['1-1701', 'Piutang Giro (BG Masuk)', false, '1-1000'],
        ['1-1801', 'Biaya Dibayar Dimuka', false, '1-1000'],
        ['1-2000', 'Aktiva Tetap', true, '1'],
        ['1-2101', 'Tanah', false, '1-2000'],
        ['1-2102', 'Bangunan', false, '1-2000'],
        ['1-2103', 'Kendaraan', false, '1-2000'],
        ['1-2104', 'Peralatan Toko', false, '1-2000'],
        ['1-2901', 'Akumulasi Penyusutan', false, '1-2000', 'K'],

        ['2', 'KEWAJIBAN', true, null],
        ['2-1000', 'Kewajiban Lancar', true, '2'],
        ['2-1101', 'Hutang Usaha', false, '2-1000'],
        ['2-1201', 'Hutang Giro (BG Keluar)', false, '2-1000'],
        ['2-1301', 'PPN Keluaran', false, '2-1000'],
        ['2-1401', 'Uang Muka Penjualan', false, '2-1000'],
        ['2-1501', 'Hutang Gaji & Biaya', false, '2-1000'],
        ['2-2000', 'Kewajiban Jangka Panjang', true, '2'],
        ['2-2101', 'Hutang Bank', false, '2-2000'],

        ['3', 'MODAL', true, null],
        ['3-1101', 'Modal Pemilik', false, '3'],
        ['3-1201', 'Prive', false, '3', 'D'],
        ['3-2101', 'Laba Ditahan', false, '3'],
        ['3-3101', 'Laba Tahun Berjalan', false, '3'],
        ['3-9999', 'Ekuitas Saldo Awal', false, '3'],

        ['4', 'PENDAPATAN', true, null],
        ['4-1100', 'Penjualan Barang', false, '4'],
        ['4-1200', 'Retur Penjualan', false, '4', 'D'],
        ['4-1300', 'Potongan Penjualan', false, '4', 'D'],
        ['4-2000', 'Pendapatan Jasa', false, '4'],
        ['4-3100', 'Pendapatan Lain-lain', false, '4'],

        ['5', 'HARGA POKOK PENJUALAN', true, null],
        ['5-1100', 'Harga Pokok Penjualan', false, '5'],
        ['5-2200', 'Penyesuaian Persediaan', false, '5'],
        ['5-2201', 'Item Masuk', false, '5'],
        ['5-2202', 'Item Keluar', false, '5'],

        ['6', 'BIAYA', true, null],
        ['6-1101', 'Biaya Lain-lain Pembelian', false, '6'],
        ['6-2101', 'Biaya Gaji Karyawan', false, '6'],
        ['6-2201', 'Biaya Listrik, Air & Telepon', false, '6'],
        ['6-2301', 'Biaya Sewa', false, '6'],
        ['6-2401', 'Biaya Perlengkapan & ATK', false, '6'],
        ['6-2501', 'Biaya Transportasi', false, '6'],
        ['6-2601', 'Biaya Penyusutan', false, '6'],
        ['6-9001', 'Biaya Non Inventory', false, '6'],
        ['6-9101', 'Biaya Administrasi Bank', false, '6'],

        ['7', 'PENDAPATAN LAIN-LAIN', true, null],
        ['7-1100', 'Pendapatan Biaya Kirim / Lain-lain Penjualan', false, '7'],
        ['7-1200', 'Pendapatan Bunga Bank', false, '7'],
        ['7-1300', 'Selisih Lebih Persediaan', false, '7'],

        ['8', 'BIAYA LAIN-LAIN', true, null],
        ['8-1100', 'Biaya Lain-lain', false, '8'],
        ['8-1200', 'Selisih Kurang Persediaan', false, '8'],
    ];

    /** Grup tab Setting Perkiraan => [label tab]. */
    public const LINK_GROUPS = [
        'DATA_ITEM' => 'Data Item',
        'PEMBELIAN' => 'Pembelian',
        'PENJUALAN' => 'Penjualan',
        'HUTANG_PIUTANG' => 'Hutang Piutang',
        'LAIN' => 'Lain-lain',
    ];

    /** kunci, akun default, grup, keterangan */
    public const LINKS = [
        ['persediaan', '1-1301', 'DATA_ITEM', 'Persediaan (default item barang/rakitan)'],
        ['hpp', '5-1100', 'DATA_ITEM', 'Harga Pokok Penjualan'],
        ['penjualan', '4-1100', 'DATA_ITEM', 'Penjualan barang'],
        ['pendapatan_jasa', '4-2000', 'DATA_ITEM', 'Pendapatan item jasa'],
        ['retur_jual', '4-1200', 'DATA_ITEM', 'Retur penjualan'],
        ['biaya_non_inv', '6-9001', 'DATA_ITEM', 'Beban item non-inventory / jasa (pembelian)'],

        ['ppn_masukan', '1-1501', 'PEMBELIAN', 'PPN Masukan'],
        ['uang_muka_beli', '1-1401', 'PEMBELIAN', 'Uang muka / DP pembelian'],
        ['biaya_lain_beli', '6-1101', 'PEMBELIAN', 'Biaya lain-lain pada faktur pembelian'],

        ['ppn_keluaran', '2-1301', 'PENJUALAN', 'PPN Keluaran'],
        ['potongan_jual', '4-1300', 'PENJUALAN', 'Potongan / diskon faktur penjualan'],
        ['biaya_lain_jual', '7-1100', 'PENJUALAN', 'Biaya lain-lain (ongkir) pada faktur penjualan'],
        ['uang_muka_jual', '2-1401', 'PENJUALAN', 'Uang muka / DP pesanan penjualan'],

        ['hutang_usaha', '2-1101', 'HUTANG_PIUTANG', 'Hutang Usaha (supplier)'],
        ['piutang_usaha', '1-1601', 'HUTANG_PIUTANG', 'Piutang Usaha (pelanggan)'],
        ['hutang_giro', '2-1201', 'HUTANG_PIUTANG', 'Hutang Giro / BG keluar belum cair'],
        ['piutang_giro', '1-1701', 'HUTANG_PIUTANG', 'Piutang Giro / BG masuk belum cair'],
        ['saldo_awal', '3-9999', 'HUTANG_PIUTANG', 'Lawan saldo awal (hutang, piutang, persediaan)'],

        ['kas', '1-1101', 'LAIN', 'Kas (pembayaran tunai)'],
        ['bank', '1-1201', 'LAIN', 'Bank default (bila bank belum punya akun)'],
        ['emoney', '1-1250', 'LAIN', 'E-Money default'],
        ['item_masuk', '5-2201', 'LAIN', 'Lawan default Item Masuk'],
        ['item_keluar', '5-2202', 'LAIN', 'Biaya default Item Keluar'],
        ['selisih_opname_lebih', '7-1300', 'LAIN', 'Selisih lebih stok opname'],
        ['selisih_opname_kurang', '8-1200', 'LAIN', 'Selisih kurang stok opname'],
        ['biaya_admin_bank', '6-9101', 'LAIN', 'Biaya administrasi bank'],
        ['laba_ditahan', '3-2101', 'LAIN', 'Laba ditahan (tujuan closing entry Proses Tahunan, harus akun Modal)'],
    ];

    public static function kelompokOf(string $kode): string
    {
        foreach (self::GROUPS as $k => [, $digit]) {
            if (str_starts_with($kode, $digit)) {
                return $k;
            }
        }

        return 'ASET';
    }

    public function run(): void
    {
        $now = now();
        $existing = DB::table('accounts')->pluck('kode')->flip();
        $rows = [];
        foreach (self::COA as $a) {
            if (isset($existing[$a[0]])) {
                continue;
            }
            $kelompok = self::kelompokOf($a[0]);
            $rows[] = [
                'kode' => $a[0], 'nama' => $a[1], 'is_header' => $a[2], 'parent_kode' => $a[3],
                'kelompok' => $kelompok, 'saldo_normal' => $a[4] ?? self::GROUPS[$kelompok][2],
                'mata_uang' => 'IDR', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        if ($rows) {
            DB::table('accounts')->insert($rows);
        }

        foreach (self::LINKS as [$kunci, $akun, $grup, $ket]) {
            $found = DB::table('account_links')->where('kunci', $kunci)->first();
            if ($found) {
                DB::table('account_links')->where('id', $found->id)->update(['grup' => $grup, 'keterangan' => $found->keterangan ?: $ket]);
            } else {
                DB::table('account_links')->insert([
                    'kunci' => $kunci, 'account_kode' => $akun, 'grup' => $grup, 'keterangan' => $ket,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }
}
