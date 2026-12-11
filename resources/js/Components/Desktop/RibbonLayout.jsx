import React, { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { BITMAPS } from './AssetMap';

const DEFAULT_RIBBON_TABS = [
    {
        id: 'master',
        label: 'Master Data',
        groups: [
            {
                title: 'Utama',
                items: [{ key: 'home', label: 'Menu Utama', icon: BITMAPS.menuUtama, large: true }],
            },
            {
                title: 'Data Item',
                items: [
                    { key: 'daftar-item', label: 'Daftar Item', icon: BITMAPS.daftarItem, large: true, perm: 'master.item' },
                    { key: 'item-baru', label: 'Item Baru', icon: BITMAPS.itemBaru, perm: 'master.item' },
                    { key: 'kartu-stok', label: 'Kartu Stok', icon: BITMAPS.kartuStok, perm: 'master.kartu_stok' },
                    { key: 'barcode', label: 'Barcode', icon: BITMAPS.barcode, perm: 'master.barcode' },
                    { key: 'datasheet', label: 'Datasheet', icon: BITMAPS.datasheet, perm: 'master.datasheet' },
                    { key: 'diskon', label: 'Disk. Periode', icon: BITMAPS.diskon, perm: 'master.diskon' },
                ],
            },
            {
                title: 'Data-data',
                items: [
                    { key: 'supplier', label: 'Daftar Supplier', icon: BITMAPS.supplier, large: true, perm: 'master.supplier' },
                    { key: 'pelanggan', label: 'Daftar Pelanggan', icon: BITMAPS.pelanggan, large: true, perm: 'master.pelanggan' },
                    { key: 'sales', label: 'Daftar Sales', icon: BITMAPS.sales, large: true, perm: 'master.sales' },
                    { key: 'grup-pelanggan', label: 'Grup Pelanggan', icon: BITMAPS.grupPelanggan, perm: 'master.grup_pelanggan' },
                    { key: 'point', label: 'Point Pelanggan', icon: BITMAPS.pointPelanggan, perm: 'master.point_pelanggan' },
                    { key: 'wilayah', label: 'Wilayah', icon: BITMAPS.wilayah, perm: 'master.pendukung' },
                ],
            },
            {
                title: 'Data Pendukung',
                items: [
                    { key: 'satuan', label: 'Satuan', icon: BITMAPS.daftarItem, perm: 'master.pendukung' },
                    { key: 'jenis', label: 'Jenis', icon: BITMAPS.merek, perm: 'master.pendukung' },
                    { key: 'bank', label: 'Bank', icon: BITMAPS.emoney, perm: 'master.pendukung' },
                    { key: 'gudang', label: 'Dept/Gudang', icon: BITMAPS.home, perm: 'master.pendukung' },
                    { key: 'merek', label: 'Merek', icon: BITMAPS.merek, perm: 'master.pendukung' },
                    { key: 'sandi', label: 'Sandi', icon: BITMAPS.info, perm: 'master.pendukung' },
                    { key: 'emoney', label: 'E-Money', icon: BITMAPS.emoney, perm: 'master.pendukung' },
                ],
            },
        ],
    },
    {
        id: 'pembelian',
        label: 'Pembelian',
        groups: [
            {
                title: 'Pesanan',
                items: [{ key: 'po', label: 'Pesanan Pembelian', icon: BITMAPS.pembelian, large: true, perm: 'pembelian.po' }],
            },
            {
                title: 'Pembelian',
                items: [
                    { key: 'beli', label: 'Daftar Pembelian', icon: BITMAPS.pembelian, large: true, perm: 'pembelian.transaksi' },
                    { key: 'history-harga', label: 'History Harga Beli', icon: BITMAPS.history ?? BITMAPS.kartuStok, large: true, perm: 'pembelian.history_harga' },
                ],
            },
            {
                title: 'Bayar Hutang',
                items: [
                    { key: 'bayar-hutang', label: 'Daftar Pembayaran', icon: BITMAPS.info, large: true, perm: 'pembelian.bayar_hutang' },
                    { key: 'status-bg', label: 'Status Lunas BG/Cek', icon: BITMAPS.statusBg ?? BITMAPS.info, large: true, perm: 'pembelian.bayar_hutang' },
                    { key: 'saldo-hutang', label: 'Saldo Awal Hutang', icon: BITMAPS.supplier, large: true, perm: 'pembelian.bayar_hutang' },
                ],
            },
            {
                title: 'Retur',
                items: [{ key: 'retur-beli', label: 'Retur Pembelian', icon: BITMAPS.kembali, large: true, perm: 'pembelian.retur' }],
            },
        ],
    },
    {
        id: 'penjualan',
        label: 'Penjualan',
        groups: [
            {
                title: 'Pesanan',
                items: [{ key: 'so', label: 'Pesanan Penjualan', icon: BITMAPS.penjualan, large: true, perm: 'penjualan.so' }],
            },
            {
                title: 'Penjualan',
                items: [
                    { key: 'jual', label: 'Daftar Penjualan', icon: BITMAPS.penjualan, large: true, perm: 'penjualan.transaksi' },
                    { key: 'kasir', label: 'Penjualan Kasir', icon: BITMAPS.kasir, large: true, perm: 'penjualan.kasir' },
                    { key: 'history-harga-jual', label: 'History Harga Jual', icon: BITMAPS.history ?? BITMAPS.kartuStok, large: true, perm: 'penjualan.history_harga' },
                ],
            },
            {
                title: 'Bayar Piutang',
                items: [
                    { key: 'bayar-piutang', label: 'Daftar Pembayaran', icon: BITMAPS.info, large: true, perm: 'penjualan.bayar_piutang' },
                    { key: 'status-bg-piutang', label: 'Status Lunas BG/Cek', icon: BITMAPS.statusBg ?? BITMAPS.info, large: true, perm: 'penjualan.bayar_piutang' },
                ],
            },
            {
                title: 'Retur & Point',
                items: [
                    { key: 'retur-jual', label: 'Retur Penjualan', icon: BITMAPS.kembali, large: true, perm: 'penjualan.retur' },
                    { key: 'point-transaksi', label: 'Point Penjualan', icon: BITMAPS.pointPelanggan, large: true, perm: 'penjualan.point' },
                    { key: 'faktur-pajak', label: 'Ekspor CSV Pajak', icon: BITMAPS.datasheet, large: true, perm: 'penjualan.transaksi' },
                ],
            },
        ],
    },
    {
        id: 'persediaan',
        label: 'Persediaan',
        groups: [
            {
                title: 'Penyesuaian',
                items: [
                    { key: 'item-masuk', label: 'Daftar Item Masuk', icon: BITMAPS.itemMasuk, large: true, perm: 'persediaan.item_masuk' },
                    { key: 'item-keluar', label: 'Daftar Item Keluar', icon: BITMAPS.itemKeluar, large: true, perm: 'persediaan.item_keluar' },
                    { key: 'opname', label: 'Stok Opname', icon: BITMAPS.opname, large: true, perm: 'persediaan.opname' },
                    { key: 'saldo-awal', label: 'Saldo Awal Item', icon: BITMAPS.saldoAwal, large: true, perm: 'persediaan.saldo_awal' },
                ],
            },
            {
                title: 'Transfer',
                items: [{ key: 'transfer', label: 'Transfer Item', icon: BITMAPS.transferItem, large: true, perm: 'persediaan.transfer' }],
            },
            {
                title: 'Kontrol',
                items: [
                    { key: 'stok-minimum', label: 'Stok Minimum', icon: BITMAPS.stokMinimum, large: true, perm: 'persediaan.stok_minimum' },
                    { key: 'mutasi', label: 'Mutasi Item', icon: BITMAPS.mutasiItem, large: true, perm: 'persediaan.mutasi' },
                ],
            },
        ],
    },
    {
        id: 'akuntansi',
        label: 'Akuntansi',
        groups: [
            {
                title: 'Akun & Jurnal',
                items: [
                    { key: 'perkiraan', label: 'Daftar Perkiraan', icon: BITMAPS.perkiraan, large: true, perm: 'akuntansi.perkiraan' },
                    { key: 'jurnal', label: 'Daftar Jurnal', icon: BITMAPS.jurnal, large: true, perm: 'akuntansi.jurnal' },
                    { key: 'buku-besar', label: 'Buku Besar', icon: BITMAPS.bukuBesar, large: true, perm: 'laporan.keuangan' },
                ],
            },
            {
                title: 'Kas',
                items: [
                    { key: 'kas-masuk', label: 'Kas Masuk', icon: BITMAPS.kasMasuk, large: true, perm: 'akuntansi.kas' },
                    { key: 'kas-keluar', label: 'Kas Keluar', icon: BITMAPS.kasKeluar, large: true, perm: 'akuntansi.kas' },
                    { key: 'kas-transfer', label: 'Kas Transfer', icon: BITMAPS.kasTransfer, large: true, perm: 'akuntansi.kas' },
                ],
            },
            {
                title: 'Saldo Awal & Setting',
                items: [
                    { key: 'saldo-awal-perkiraan', label: 'Saldo Awal Perkiraan', icon: BITMAPS.saldoAwal, large: true, perm: 'akuntansi.saldo_awal' },
                    { key: 'saldo-awal-piutang', label: 'Saldo Awal Piutang', icon: BITMAPS.pelanggan, large: true, perm: 'akuntansi.saldo_awal' },
                    { key: 'saldo-hutang', label: 'Saldo Awal Hutang', icon: BITMAPS.supplier, large: true, perm: 'pembelian.bayar_hutang' },
                    { key: 'setting-perkiraan', label: 'Setting Perkiraan', icon: BITMAPS.pengaturan, large: true, perm: 'akuntansi.setting' },
                ],
            },
        ],
    },
    {
        id: 'proses',
        label: 'Proses Data',
        groups: [
            {
                title: 'Tutup Periode',
                items: [
                    { key: 'proses-bulanan', label: 'Proses Bulanan', icon: BITMAPS.rekapBulanan, large: true, perm: 'proses.bulanan' },
                    { key: 'proses-tahunan', label: 'Proses Tahunan', icon: BITMAPS.rekapTahunan, large: true, perm: 'proses.tahunan' },
                ],
            },
        ],
    },
    {
        id: 'laporan',
        label: 'Laporan',
        groups: [
            {
                title: 'Laporan Master',
                items: [
                    { key: 'lap-data-item', label: 'Data Item', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-data-item-multi-harga', label: 'Item Multi Harga', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-data-supplier', label: 'Supplier', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-data-pelanggan', label: 'Pelanggan', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-data-sales', label: 'Sales', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                ],
            },
            {
                title: 'Laporan Pembelian',
                items: [
                    { key: 'lap-pesanan-pembelian', label: 'Pesanan Pembelian', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-pembelian', label: 'Pembelian', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-retur-beli', label: 'Retur Pembelian', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-pembelian-per-item', label: 'Pembelian per Item', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                ],
            },
            {
                title: 'Laporan Penjualan',
                items: [
                    { key: 'lap-pesanan-penjualan', label: 'Pesanan Penjualan', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-penjualan', label: 'Penjualan', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-retur-penjualan', label: 'Retur Penjualan', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-penjualan-per-item', label: 'Penjualan per Item', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-retur-penjualan-per-item', label: 'Retur Jual per Item', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-penjualan-wilayah', label: 'Per Wilayah Pelanggan', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-penjualan-wilayah-jenis-merek', label: 'Per Wilayah Jenis Merek', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-komisi-sales', label: 'Komisi Sales', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-pembayaran-kartu', label: 'Kartu Debit & Kredit', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-pembayaran-emoney', label: 'Pembayaran E-Money', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-point-pelanggan', label: 'Point Pelanggan', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                ],
            },
            {
                title: 'Laporan Hutang',
                items: [
                    { key: 'lap-beredar-hutang', label: 'Hutang Beredar', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-umur-hutang', label: 'Umur Hutang', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-buku-bantu-hutang', label: 'Buku Bantu Hutang', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-mutasi-hutang', label: 'Mutasi Hutang', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-buku-transaksi-hutang', label: 'Hutang per Transaksi', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-pembayaran-hutang', label: 'Pembayaran Hutang', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                ],
            },
            {
                title: 'Laporan Piutang',
                items: [
                    { key: 'lap-beredar-piutang', label: 'Piutang Beredar', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-piutang-sales', label: 'Piutang per Sales', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-piutang-wilayah', label: 'Piutang Wilayah', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-umur-piutang', label: 'Umur Piutang', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-buku-bantu-piutang', label: 'Buku Bantu Piutang', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-mutasi-piutang', label: 'Mutasi Piutang', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-buku-transaksi-piutang', label: 'Piutang per Transaksi', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-pembayaran-piutang', label: 'Pembayaran Piutang', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                ],
            },
            {
                title: 'Laporan Persediaan',
                items: [
                    { key: 'lap-mutasi-item', label: 'Mutasi Item', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-item-masuk', label: 'Item Masuk', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-item-keluar', label: 'Item Keluar', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-item-opname', label: 'Item Opname', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-item-transfer', label: 'Item Transfer', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-item-serial', label: 'Item Serial', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                    { key: 'lap-history-serial', label: 'History Serial', icon: BITMAPS.laporan, perm: 'laporan.hutang_piutang' },
                ],
            },
            {
                title: 'Laporan Kas & Perkiraan',
                items: [
                    { key: 'lap-daftar-perkiraan', label: 'Daftar Perkiraan', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                    { key: 'lap-laporan-kas-masuk', label: 'Kas Masuk', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                    { key: 'lap-laporan-kas-keluar', label: 'Kas Keluar', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                    { key: 'lap-laporan-kas-transfer', label: 'Kas Transfer', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                ],
            },
            {
                title: 'Analisa Laba Jual',
                items: [
                    { key: 'lap-laba-per-item', label: 'Laba per Item', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                    { key: 'lap-laba-per-penjualan', label: 'Laba per Penjualan', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                ],
            },
            {
                title: 'Jurnal & Buku Besar',
                items: [
                    { key: 'lap-daftar-jurnal', label: 'Daftar Jurnal', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                    { key: 'lap-jurnal-tidak-seimbang', label: 'Jurnal Tidak Seimbang', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                    { key: 'lap-buku-besar', label: 'Buku Besar', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                    { key: 'lap-neraca-saldo', label: 'Neraca Saldo', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                    { key: 'lap-neraca-lajur', label: 'Neraca Lajur', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                ],
            },
            {
                title: 'Laporan Keuangan',
                items: [
                    { key: 'lap-neraca', label: 'Neraca', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                    { key: 'lap-laba-rugi', label: 'Laba Rugi', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                    { key: 'lap-laba-rugi-ytd', label: 'Laba Rugi YTD', icon: BITMAPS.laporan, perm: 'laporan.keuangan' },
                ],
            },
            {
                title: 'Grafik Analisa',
                items: [
                    { key: 'lap-grafik-penjualan-item', label: 'Item Terbaik', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-grafik-penjualan-harian', label: 'Penjualan Harian', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-grafik-penjualan-bulanan', label: 'Penjualan Bulanan', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                    { key: 'lap-grafik-kedatangan-pelanggan', label: 'Kedatangan Pelanggan', icon: BITMAPS.laporan, perm: 'laporan.operasional' },
                ],
            },
        ],
    },
    {
        id: 'pengaturan',
        label: 'Pengaturan',
        groups: [
            {
                title: 'Sistem',
                items: [
                    { key: 'kelompok-akses', label: 'Kelompok Akses', icon: BITMAPS.userSmall, large: true, perm: 'pengaturan.user' },
                    { key: 'user', label: 'Daftar User', icon: BITMAPS.userSmall, perm: 'pengaturan.user' },
                    { key: 'perusahaan', label: 'Data Perusahaan', icon: BITMAPS.home, large: true, perm: 'pengaturan.perusahaan' },
                    { key: 'pengaturan-umum', label: 'Pengaturan Umum', icon: BITMAPS.pengaturan, large: true, perm: 'pengaturan.umum' },
                    { key: 'periode', label: 'Periode Transaksi', icon: BITMAPS.pengaturan, perm: 'pengaturan.periode' },
                    { key: 'nomor-transaksi', label: 'Nomor Transaksi', icon: BITMAPS.notrs ?? BITMAPS.datasheet, perm: 'pengaturan.nomor' },
                    { key: 'nomor-master', label: 'Nomor Master', icon: BITMAPS.notrs ?? BITMAPS.datasheet, perm: 'pengaturan.umum' },
                    { key: 'mini-printer', label: 'Mini Printer', icon: BITMAPS.cetak, perm: 'pengaturan.hardware' },
                    { key: 'customer-display', label: 'Customer Display', icon: BITMAPS.monitor, perm: 'pengaturan.hardware' },
                    { key: 'tema', label: 'Tema', icon: BITMAPS.pengaturan },
                    { key: 'tentang', label: 'Informasi', icon: BITMAPS.info },
                ],
            },
            {
                title: 'Import & Export',
                items: [
                    { key: 'import-item', label: 'Import Item', icon: BITMAPS.excel, large: true, perm: 'pengaturan.import' },
                    { key: 'import-supplier', label: 'Import Supplier', icon: BITMAPS.excel, perm: 'pengaturan.import' },
                    { key: 'import-pelanggan', label: 'Import Pelanggan', icon: BITMAPS.excel, perm: 'pengaturan.import' },
                    { key: 'export-item', label: 'Export Item', icon: BITMAPS.excel, large: true, perm: 'pengaturan.export' },
                    { key: 'import-lama', label: 'Dari Program Lama', icon: BITMAPS.database, large: true, perm: 'pengaturan.import' },
                ],
            },
            {
                title: 'Database',
                items: [
                    { key: 'backup', label: 'Backup Database', icon: BITMAPS.databaseSmall, large: true, perm: 'pengaturan.backup' },
                    { key: 'restore', label: 'Restore Database', icon: BITMAPS.databaseNew, large: true, perm: 'pengaturan.restore' },
                    { key: 'database', label: 'Koneksi Database', icon: BITMAPS.database, large: true },
                    { key: 'logout', label: 'Logout User', icon: BITMAPS.logout },
                ],
            },
        ],
    },
];

// ---------------------------------------------------------------- Tab kerja (MDI) ala iPos desktop
const TABS_KEY = 'ipos.workspaceTabs';
const HOME_TAB = { label: 'Menu Utama', url: '/' };

function loadTabs() {
    try {
        const raw = JSON.parse(window.sessionStorage.getItem(TABS_KEY));
        if (Array.isArray(raw)) {
            return raw.filter((t) => t && t.label);
        }
    } catch {
        // abaikan: pakai default
    }
    return [HOME_TAB];
}

function saveTabs(tabs) {
    try {
        window.sessionStorage.setItem(TABS_KEY, JSON.stringify(tabs));
    } catch {
        // abaikan: storage tidak tersedia
    }
}

function clearTabs() {
    try {
        window.sessionStorage.removeItem(TABS_KEY);
    } catch {
        // abaikan
    }
}

/** Pastikan "Menu Utama" selalu pertama dan tab aktif tercatat dengan URL terbarunya. */
function syncTabs(prev, label, url) {
    let list = prev.filter((t) => t && t.label);
    if (!list.some((t) => t.label === HOME_TAB.label)) {
        list = [HOME_TAB, ...list];
    }
    const target = label === HOME_TAB.label ? HOME_TAB.url : url;
    return list.some((t) => t.label === label)
        ? list.map((t) => (t.label === label ? { ...t, url: target } : t))
        : [...list, { label, url: target }];
}

/** Menutup tab kerja (tombol Tutup / tanda ×) lalu pindah ke tab sebelumnya. */
export function closeWorkspaceTab(label) {
    const tabs = syncTabs(loadTabs(), label, '/');
    const idx = tabs.findIndex((t) => t.label === label);
    if (label === HOME_TAB.label || idx < 1) {
        router.visit('/');
        return;
    }
    const next = tabs.filter((t) => t.label !== label);
    saveTabs(next);
    router.visit(next[idx - 1]?.url || '/');
}

/**
 * Base desktop MDI-like layout matching Tampilan Awal Setelah Login/Menu Utama Setelah Login.png.
 */
export default function RibbonLayout({
    title = 'Menu Utama - i P o s 4.0',
    user = null,
    location = null,
    host = null,
    database = null,
    statusText = 'Selamat Datang di Program Toko iPos Web 4.0',
    activeWorkspaceTab = 'Menu Utama',
    shortcutHints = '',
    initialRibbon = 'master',
    onMenuSelect = null,
    children,
}) {
    const page = usePage();
    const pageProps = page.props || {};
    const pageUrl = page.url || '/';
    const authUser = pageProps.auth?.user;
    const permissions = pageProps.auth?.permissions || {};
    const activeConn = pageProps.activeConnection || {};

    const resolvedUser = user ?? authUser?.username ?? authUser?.name ?? 'ADMIN';
    const resolvedLocation = location ?? authUser?.location_code ?? 'UTM';
    const resolvedHost = host ?? activeConn.host ?? '127.0.0.1';
    const resolvedDatabase = database ?? activeConn.database ?? 'dbkasir';

    const [activeRibbon, setActiveRibbon] = useState(initialRibbon);
    const [collapsed, setCollapsed] = useState(false);
    const [tabs, setTabs] = useState(() => syncTabs(loadTabs(), activeWorkspaceTab, pageUrl));

    useEffect(() => {
        setTabs((prev) => {
            const next = syncTabs(prev, activeWorkspaceTab, pageUrl);
            saveTabs(next);
            return next;
        });
    }, [activeWorkspaceTab, pageUrl]);

    const doLogout = () => {
        clearTabs();
        router.post('/logout');
    };

    // Tampilan Menu (Kelompok Akses, tab 4): hanya UX; middleware tetap penjaga utama.
    // Grup lama yang belum pernah menyimpan pengaturan menu melihat semua tab.
    const hasMenuConfig = Object.keys(permissions).some((k) => k.startsWith('menu.'));
    const isSuper = Boolean(authUser?.user_group?.is_super_admin);
    const visibleRibbonTabs = DEFAULT_RIBBON_TABS.filter(
        (t) => !authUser || isSuper || !hasMenuConfig || permissions[`menu.${t.id}`]?.view,
    );
    const currentRibbon = visibleRibbonTabs.find((t) => t.id === activeRibbon) || visibleRibbonTabs[0] || DEFAULT_RIBBON_TABS[0];

    const canAccessItem = (item) => {
        if (!item.perm || !authUser) {
            return true;
        }
        if (authUser.user_group?.is_super_admin) {
            return true;
        }
        return Boolean(permissions[item.perm]?.view);
    };

    const ROUTE_MAP = {
        home: '/',
        database: '/database-connection',
        'daftar-item': '/master/item',
        'item-baru': '/master/item/baru',
        'kartu-stok': '/master/kartu-stok',
        barcode: '/master/barcode',
        datasheet: '/master/datasheet',
        diskon: '/master/diskon',
        satuan: '/master/satuan',
        jenis: '/master/jenis',
        merek: '/master/merek',
        gudang: '/master/gudang',
        bank: '/master/bank',
        emoney: '/master/emoney',
        wilayah: '/master/wilayah',
        sandi: '/master/sandi',
        'grup-pelanggan': '/master/grup-pelanggan',
        supplier: '/master/supplier',
        pelanggan: '/master/pelanggan',
        sales: '/master/sales',
        point: '/master/point-pelanggan',
        'nomor-master': '/pengaturan/nomor-master',
        'kelompok-akses': '/pengaturan/kelompok-akses',
        user: '/pengaturan/user',
        perusahaan: '/pengaturan/perusahaan',
        'pengaturan-umum': '/pengaturan/umum',
        periode: '/pengaturan/periode',
        'nomor-transaksi': '/pengaturan/nomor-transaksi',
        'mini-printer': '/pengaturan/mini-printer',
        'customer-display': '/pengaturan/customer-display',
        tema: '/pengaturan/tema',
        tentang: '/pengaturan/tentang',
        'import-item': '/pengaturan/import/item',
        'import-supplier': '/pengaturan/import/supplier',
        'import-pelanggan': '/pengaturan/import/pelanggan',
        'import-lama': '/pengaturan/import-lama',
        'export-item': '/pengaturan/export/item',
        backup: '/pengaturan/backup',
        restore: '/pengaturan/restore',
        po: '/pembelian/po',
        beli: '/pembelian/beli',
        'retur-beli': '/pembelian/retur',
        'history-harga': '/pembelian/history-harga',
        'bayar-hutang': '/pembelian/hutang',
        'status-bg': '/pembelian/status-bg',
        'saldo-hutang': '/pembelian/saldo-awal-hutang',
        so: '/penjualan/so',
        jual: '/penjualan/jual',
        kasir: '/penjualan/kasir',
        'history-harga-jual': '/penjualan/history-harga',
        'bayar-piutang': '/penjualan/piutang',
        'status-bg-piutang': '/penjualan/status-bg',
        'retur-jual': '/penjualan/retur',
        'point-transaksi': '/penjualan/point',
        'faktur-pajak': '/penjualan/faktur-pajak',
        'item-masuk': '/persediaan/item-masuk',
        'item-keluar': '/persediaan/item-keluar',
        transfer: '/persediaan/transfer',
        opname: '/persediaan/opname',
        'saldo-awal': '/persediaan/saldo-awal',
        'stok-minimum': '/persediaan/stok-minimum',
        mutasi: '/persediaan/mutasi',
        perkiraan: '/akuntansi/perkiraan',
        'kas-masuk': '/akuntansi/kas-masuk',
        'kas-keluar': '/akuntansi/kas-keluar',
        'kas-transfer': '/akuntansi/kas-transfer',
        jurnal: '/akuntansi/jurnal',
        'proses-bulanan': '/proses/bulanan',
        'proses-tahunan': '/proses/tahunan',
        'setting-perkiraan': '/akuntansi/setting-perkiraan',
        'saldo-awal-perkiraan': '/akuntansi/saldo-awal-perkiraan',
        'saldo-awal-piutang': '/akuntansi/saldo-awal-piutang',
    };

    const handleItemClick = (item) => {
        if (onMenuSelect) {
            onMenuSelect(item.key, item);
            return;
        }
        if (item.key === 'logout') {
            doLogout();
        } else if (item.key.startsWith('lap-')) {
            router.visit(`/laporan/${item.key.slice(4)}`);
        } else if (ROUTE_MAP[item.key]) {
            router.visit(ROUTE_MAP[item.key]);
        } else {
            router.visit(`/modul/${item.key}`);
        }
    };

    return (
        <div data-theme={pageProps.theme || 'classic_blue'} className="flex h-screen w-screen flex-col overflow-hidden bg-[#f0f0f0] text-[12px] text-[#1f2937]">
            {/* Top Window Title + Ribbon Tabs */}
            <header className="win-ribbon-bar shrink-0">
                <div className="relative flex h-7 items-center px-1.5">
                    <button
                        type="button"
                        title="Menu Utama"
                        onClick={() => handleItemClick({ key: 'home', label: 'Menu Utama' })}
                        className="flex h-6 w-9 items-center justify-center rounded border border-[#c79a4b] bg-gradient-to-b from-[#ffe29a] via-[#f7b94c] to-[#e2931e] shadow-sm"
                    >
                        <img src={BITMAPS.appIcon} alt="iPos 4" className="h-4 w-4 object-contain" />
                    </button>

                    <nav className="ml-2 flex items-end gap-0.5 self-end">
                        {visibleRibbonTabs.map((tab) => {
                            const isActive = tab.id === activeRibbon && !collapsed;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    onClick={() => {
                                        setActiveRibbon(tab.id);
                                        setCollapsed(false);
                                    }}
                                    className={`rounded-t px-2.5 py-0.5 text-[11.5px] transition ${
                                        isActive
                                            ? 'border border-b-0 border-[#b6c4d4] bg-[#f6f9fd] font-medium text-[#1e293b]'
                                            : 'text-[#334155] hover:bg-white/60'
                                    }`}
                                >
                                    {tab.label}
                                </button>
                            );
                        })}
                    </nav>

                    <div className="pointer-events-none ml-auto hidden pr-4 text-[11px] text-[#475569] lg:block">
                        {title} , User : {resolvedUser} , Lokasi : {resolvedLocation} , Host : {resolvedHost} , Database : {resolvedDatabase}
                    </div>

                    <div className="ml-auto flex items-center gap-1 lg:ml-0">
                        {authUser && (
                            <button
                                type="button"
                                onClick={doLogout}
                                title="Keluar / Ganti User"
                                className="flex h-5 items-center gap-1 rounded px-1.5 text-[11px] text-[#334155] hover:bg-white/80"
                            >
                                <img src={BITMAPS.logout} alt="Logout" className="h-3.5 w-3.5 object-contain" />
                                <span className="hidden sm:inline">Logout</span>
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={() => setCollapsed((v) => !v)}
                            title={collapsed ? 'Tampilkan Ribbon' : 'Sembunyikan Ribbon'}
                            className="flex h-5 w-5 items-center justify-center rounded text-[#475569] hover:bg-white/70"
                        >
                            {collapsed ? '▾' : '▴'}
                        </button>
                    </div>
                </div>

                {/* Ribbon Command Strip */}
                {!collapsed && (
                    <div className="flex min-h-[70px] items-stretch gap-1 overflow-x-auto border-t border-[#d5e1ee] bg-gradient-to-b from-[#f6f9fd] to-[#e5eef8] px-2 py-1">
                        {currentRibbon.groups.map((group) => {
                            const largeItems = group.items.filter((i) => i.large);
                            const compactItems = group.items.filter((i) => !i.large);
                            return (
                                <div
                                    key={group.title}
                                    className="mr-1 flex flex-col justify-between border-r border-[#c5d2e0] pr-2 last:border-r-0"
                                >
                                    <div className="flex items-start gap-1">
                                        {largeItems.map((item) => {
                                            const allowed = canAccessItem(item);
                                            return (
                                                <button
                                                    key={item.key}
                                                    type="button"
                                                    onClick={() => handleItemClick(item)}
                                                    title={allowed ? item.label : `${item.label} (Tidak ada akses)`}
                                                    className={`flex min-w-[54px] flex-col items-center justify-center gap-0.5 rounded-[2px] px-1.5 py-1 text-center text-[10.5px] leading-tight hover:border hover:border-[#8bb8e8] hover:bg-[#fff8dc] ${
                                                        allowed ? 'text-[#1e293b]' : 'text-[#94a3b8] opacity-65'
                                                    }`}
                                                >
                                                    <img src={item.icon} alt="" className="h-7 w-7 object-contain" />
                                                    <span className="max-w-[68px]">{item.label}</span>
                                                </button>
                                            );
                                        })}

                                        {compactItems.length > 0 && (
                                            <div className="grid grid-flow-col grid-rows-3 gap-x-2 gap-y-0.5">
                                                {compactItems.map((item) => {
                                                    const allowed = canAccessItem(item);
                                                    return (
                                                        <button
                                                            key={item.key}
                                                            type="button"
                                                            onClick={() => handleItemClick(item)}
                                                            title={allowed ? item.label : `${item.label} (Tidak ada akses)`}
                                                            className={`flex items-center gap-1 rounded-[2px] px-1.5 py-0.5 text-left text-[11px] hover:bg-[#fff8dc] ${
                                                                allowed ? 'text-[#1e293b]' : 'text-[#94a3b8] opacity-65'
                                                            }`}
                                                        >
                                                            <img src={item.icon} alt="" className="h-3.5 w-3.5 shrink-0 object-contain" />
                                                            <span className="whitespace-nowrap">{item.label}</span>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        )}
                                    </div>
                                    <div className="mt-0.5 text-center text-[10px] text-[#64748b]">{group.title}</div>
                                </div>
                            );
                        })}
                    </div>
                )}

                {/* Open Workspace Tabs (MDI) */}
                <div className="flex items-end border-t border-[#c4d0de] bg-[#dce6f2] px-1.5 pt-1">
                    <div className="flex min-w-0 flex-1 items-end gap-px overflow-x-auto">
                        {tabs.map((tab) => {
                            const active = tab.label === activeWorkspaceTab;
                            return (
                                <button
                                    key={tab.label}
                                    type="button"
                                    onClick={() => !active && router.visit(tab.url || '/')}
                                    className={`whitespace-nowrap border border-b-0 px-2 py-[3px] text-[11.5px] ${
                                        active
                                            ? 'border-[#8fa3b8] bg-white text-[#0f172a]'
                                            : 'border-[#b6c4d4] bg-gradient-to-b from-[#f4f7fb] to-[#dfe7f1] text-[#1e293b] hover:bg-[#fff8dc]'
                                    }`}
                                >
                                    {tab.label}
                                </button>
                            );
                        })}
                    </div>
                    <button
                        type="button"
                        title="Tutup tab"
                        disabled={activeWorkspaceTab === HOME_TAB.label}
                        onClick={() => closeWorkspaceTab(activeWorkspaceTab)}
                        className="mb-0.5 ml-2 px-1.5 text-[14px] font-bold leading-none text-[#1e293b] hover:text-[#e11d48] disabled:opacity-30"
                    >
                        ×
                    </button>
                </div>
            </header>

            <main className="relative flex flex-1 flex-col overflow-hidden">{children}</main>

            <footer className="flex h-6 shrink-0 items-center justify-between border-t border-[#c4ceda] bg-[#eef2f6] px-2.5 text-[11px] text-[#334155]">
                <span>{shortcutHints || statusText}</span>
                <span className="text-[#64748b]">
                    {authUser ? `Grup: ${authUser.user_group?.name || '-'} • ` : ''}iPos Web 4.0
                </span>
            </footer>
        </div>
    );
}
