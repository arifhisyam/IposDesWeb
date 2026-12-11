<?php

namespace Database\Seeders;

use App\Models\DatabaseConnection;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            // Master Data
            ['module' => 'Master Data', 'key' => 'master.item', 'label' => 'Daftar Item & Item Baru'],
            ['module' => 'Master Data', 'key' => 'master.kartu_stok', 'label' => 'Kartu Stok Barang'],
            ['module' => 'Master Data', 'key' => 'master.barcode', 'label' => 'Cetak Barcode'],
            ['module' => 'Master Data', 'key' => 'master.datasheet', 'label' => 'Datasheet Harga Jual'],
            ['module' => 'Master Data', 'key' => 'master.diskon', 'label' => 'Daftar Diskon Potongan'],
            ['module' => 'Master Data', 'key' => 'master.supplier', 'label' => 'Daftar Supplier'],
            ['module' => 'Master Data', 'key' => 'master.pelanggan', 'label' => 'Daftar Pelanggan'],
            ['module' => 'Master Data', 'key' => 'master.sales', 'label' => 'Daftar Sales'],
            ['module' => 'Master Data', 'key' => 'master.grup_pelanggan', 'label' => 'Grup Pelanggan'],
            ['module' => 'Master Data', 'key' => 'master.point_pelanggan', 'label' => 'Point Pelanggan'],
            ['module' => 'Master Data', 'key' => 'master.pendukung', 'label' => 'Data Pendukung (Satuan, Jenis, Bank, Gudang, Merek, Wilayah, E-Money)'],

            // Pembelian
            ['module' => 'Pembelian', 'key' => 'pembelian.po', 'label' => 'Pesanan Pembelian (PO)'],
            ['module' => 'Pembelian', 'key' => 'pembelian.transaksi', 'label' => 'Pembelian'],
            ['module' => 'Pembelian', 'key' => 'pembelian.retur', 'label' => 'Retur Pembelian'],
            ['module' => 'Pembelian', 'key' => 'pembelian.history_harga', 'label' => 'History Harga Beli'],
            ['module' => 'Pembelian', 'key' => 'pembelian.bayar_hutang', 'label' => 'Pembayaran Hutang & BG/Cek'],

            // Penjualan
            ['module' => 'Penjualan', 'key' => 'penjualan.so', 'label' => 'Pesanan Jual / Penawaran Harga'],
            ['module' => 'Penjualan', 'key' => 'penjualan.transaksi', 'label' => 'Penjualan Back Office'],
            ['module' => 'Penjualan', 'key' => 'penjualan.kasir', 'label' => 'Kasir (Point of Sale)'],
            ['module' => 'Penjualan', 'key' => 'penjualan.retur', 'label' => 'Retur Penjualan'],
            ['module' => 'Penjualan', 'key' => 'penjualan.history_harga', 'label' => 'History Harga Jual'],
            ['module' => 'Penjualan', 'key' => 'penjualan.bayar_piutang', 'label' => 'Pembayaran Piutang & BG/Cek'],
            ['module' => 'Penjualan', 'key' => 'penjualan.point', 'label' => 'Point Transaksi'],

            // Persediaan
            ['module' => 'Persediaan', 'key' => 'persediaan.saldo_awal', 'label' => 'Saldo Awal Item'],
            ['module' => 'Persediaan', 'key' => 'persediaan.item_masuk', 'label' => 'Item Masuk'],
            ['module' => 'Persediaan', 'key' => 'persediaan.item_keluar', 'label' => 'Item Keluar'],
            ['module' => 'Persediaan', 'key' => 'persediaan.opname', 'label' => 'Opname Stok'],
            ['module' => 'Persediaan', 'key' => 'persediaan.transfer', 'label' => 'Transfer Gudang'],
            ['module' => 'Persediaan', 'key' => 'persediaan.stok_minimum', 'label' => 'Stok Minimum'],
            ['module' => 'Persediaan', 'key' => 'persediaan.mutasi', 'label' => 'Kontrol Mutasi Barang'],

            // Akuntansi
            ['module' => 'Akuntansi', 'key' => 'akuntansi.perkiraan', 'label' => 'Daftar Akun Perkiraan'],
            ['module' => 'Akuntansi', 'key' => 'akuntansi.kas', 'label' => 'Kas Masuk / Keluar / Transfer'],
            ['module' => 'Akuntansi', 'key' => 'akuntansi.jurnal', 'label' => 'Daftar Jurnal'],
            ['module' => 'Akuntansi', 'key' => 'akuntansi.saldo_awal', 'label' => 'Saldo Awal Perkiraan & Hutang Piutang'],
            ['module' => 'Akuntansi', 'key' => 'akuntansi.setting', 'label' => 'Setting Perkiraan'],

            // Proses Data
            ['module' => 'Proses Data', 'key' => 'proses.bulanan', 'label' => 'Proses Bulanan'],
            ['module' => 'Proses Data', 'key' => 'proses.tahunan', 'label' => 'Proses Tahunan'],
            ['module' => 'Proses Data', 'key' => 'proses.buka_kunci', 'label' => 'Buka Kunci Periode & Buka Tutup Tahun'],

            // Laporan
            ['module' => 'Laporan', 'key' => 'laporan.operasional', 'label' => 'Laporan Master, Pembelian, Penjualan & Grafik'],
            ['module' => 'Laporan', 'key' => 'laporan.hutang_piutang', 'label' => 'Laporan Hutang Piutang & Persediaan'],
            ['module' => 'Laporan', 'key' => 'laporan.keuangan', 'label' => 'Laporan Buku Besar, Neraca & Laba Rugi'],

            // Pengaturan
            ['module' => 'Pengaturan', 'key' => 'pengaturan.user', 'label' => 'Daftar User & Kelompok Akses'],
            ['module' => 'Pengaturan', 'key' => 'pengaturan.umum', 'label' => 'Data Perusahaan & Pengaturan Umum'],
            ['module' => 'Pengaturan', 'key' => 'pengaturan.hardware', 'label' => 'Mini Printer, Customer Display & Tema'],
            ['module' => 'Pengaturan', 'key' => 'pengaturan.database', 'label' => 'Import, Export, Backup & Restore Database'],
        ];

        $permissionsByKey = [];
        foreach ($catalog as $entry) {
            $permissionsByKey[$entry['key']] = Permission::query()->updateOrCreate(
                ['key' => $entry['key']],
                ['module' => $entry['module'], 'label' => $entry['label']]
            );
        }

        $adminGroup = UserGroup::query()->updateOrCreate(
            ['code' => 'ADMIN'],
            [
                'name' => 'Administrator',
                'description' => 'Akses penuh ke seluruh modul dan pengaturan sistem',
                'is_super_admin' => true,
            ]
        );

        $kasirGroup = UserGroup::query()->updateOrCreate(
            ['code' => 'KASIR'],
            [
                'name' => 'Kasir',
                'description' => 'Akses transaksi kasir POS, lihat item & pelanggan',
                'is_super_admin' => false,
            ]
        );

        $gudangGroup = UserGroup::query()->updateOrCreate(
            ['code' => 'GUDANG'],
            [
                'name' => 'Staf Gudang',
                'description' => 'Akses master item, persediaan, dan pembelian',
                'is_super_admin' => false,
            ]
        );

        $kasirAllowed = [
            'master.item' => ['can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'can_print' => false],
            'master.pelanggan' => ['can_view' => true, 'can_create' => true, 'can_edit' => false, 'can_delete' => false, 'can_print' => false],
            'penjualan.kasir' => ['can_view' => true, 'can_create' => true, 'can_edit' => false, 'can_delete' => false, 'can_print' => true],
            'penjualan.retur' => ['can_view' => true, 'can_create' => true, 'can_edit' => false, 'can_delete' => false, 'can_print' => true],
            'penjualan.point' => ['can_view' => true, 'can_create' => true, 'can_edit' => false, 'can_delete' => false, 'can_print' => false],
        ];

        foreach ($kasirAllowed as $key => $flags) {
            if (isset($permissionsByKey[$key])) {
                $kasirGroup->permissions()->syncWithoutDetaching([
                    $permissionsByKey[$key]->id => $flags,
                ]);
            }
        }

        $gudangAllowed = [
            'master.item' => ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => false, 'can_print' => true],
            'master.kartu_stok' => ['can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'can_print' => true],
            'master.barcode' => ['can_view' => true, 'can_create' => true, 'can_edit' => false, 'can_delete' => false, 'can_print' => true],
            'persediaan.item_masuk' => ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => false, 'can_print' => true],
            'persediaan.item_keluar' => ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => false, 'can_print' => true],
            'persediaan.opname' => ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => false, 'can_print' => true],
            'persediaan.transfer' => ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => false, 'can_print' => true],
            'persediaan.stok_minimum' => ['can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'can_print' => true],
            'persediaan.mutasi' => ['can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'can_print' => true],
        ];

        foreach ($gudangAllowed as $key => $flags) {
            if (isset($permissionsByKey[$key])) {
                $gudangGroup->permissions()->syncWithoutDetaching([
                    $permissionsByKey[$key]->id => $flags,
                ]);
            }
        }

        User::query()->updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'ADMIN',
                'email' => 'admin@iposweb.local',
                'location_code' => 'UTM',
                'user_group_id' => $adminGroup->id,
                'is_active' => true,
                'password' => Hash::make('admin'),
            ]
        );

        User::query()->updateOrCreate(
            ['username' => 'kasir'],
            [
                'name' => 'Kasir Utama',
                'email' => 'kasir@iposweb.local',
                'location_code' => 'UTM',
                'user_group_id' => $kasirGroup->id,
                'is_active' => true,
                'password' => Hash::make('kasir'),
            ]
        );

        DatabaseConnection::query()->updateOrCreate(
            ['name' => 'dbkasir'],
            [
                'display_name' => 'dbkasir (Database Utama)',
                'driver' => config('database.default', 'sqlite'),
                'host' => '127.0.0.1',
                'port' => null,
                'database' => config('database.connections.'.config('database.default', 'sqlite').'.database', database_path('database.sqlite')),
                'username' => null,
                'is_default' => true,
                'is_active' => true,
                'last_tested_at' => now(),
            ]
        );
    }
}
