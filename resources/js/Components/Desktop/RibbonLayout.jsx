import React, { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { BITMAPS } from './AssetMap';

// ---------------------------------------------------------------- Helper menu Laporan (tombol besar + chevron dropdown)
const OP = 'laporan.operasional';
const HP = 'laporan.hutang_piutang';
const KU = 'laporan.keuangan';

/** Item laporan di dalam dropdown: key `lap-xxx` otomatis menuju /laporan/xxx. */
const lap = (slug, label, perm, icon = 'doc-small') => ({ key: `lap-${slug}`, label, perm, icon });

/** Tombol ribbon besar yang membuka dropdown (chevron ke bawah). */
const menuBtn = (label, icon, menu) => ({ key: `menu-${label}`, label, icon, large: true, menu });

/** Ikon dokumen & grafik (SVG) untuk tombol laporan. */
function ReportIcon({ kind, className = 'h-7 w-7' }) {
    if (kind === 'chart' || kind === 'chart-small') {
        return (
            <svg viewBox="0 0 32 32" className={className} aria-hidden="true">
                <rect x="3" y="3" width="26" height="26" rx="2" fill="#fff" stroke="#8aa0b8" />
                <rect x="7" y="17" width="4" height="9" fill="#3b82f6" />
                <rect x="14" y="10" width="4" height="16" fill="#f59e0b" />
                <rect x="21" y="14" width="4" height="12" fill="#22c55e" />
                <path d="M6 14 L12 9 L18 12 L26 5" fill="none" stroke="#ef4444" strokeWidth="1.6" />
            </svg>
        );
    }
    return (
        <svg viewBox="0 0 32 32" className={className} aria-hidden="true">
            <path d="M7 3 H20 L26 9 V29 H7 Z" fill="#fff" stroke="#8aa0b8" strokeWidth="1.2" />
            <path d="M20 3 V9 H26" fill="#e5edf6" stroke="#8aa0b8" strokeWidth="1.2" />
            <g stroke="#9fb1c6" strokeWidth="1.4">
                <path d="M10 13 H23" />
                <path d="M10 17 H23" />
                <path d="M10 21 H23" />
                <path d="M10 25 H19" />
            </g>
        </svg>
    );
}

/** Render ikon item: string path (bitmap) atau kode ikon laporan. */
function ItemIcon({ icon, className }) {
    if (typeof icon === 'string' && (icon.startsWith('/') || icon.startsWith('http'))) {
        return <img src={icon} alt="" className={className} />;
    }
    return <ReportIcon kind={icon} className={className} />;
}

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
                items: [{ key: 'so', label: 'Pesanan Penjualan', icon: BITMAPS.pesanan, large: true, perm: 'penjualan.so' }],
            },
            {
                title: 'Penjualan',
                items: [
                    { key: 'jual', label: 'Daftar Penjualan', icon: BITMAPS.penjualan, large: true, perm: 'penjualan.transaksi' },
                    { key: 'kasir', label: 'Penjualan Kasir', icon: BITMAPS.kasir, large: true, perm: 'penjualan.kasir' },
                    { key: 'history-harga-jual', label: 'History Harga Jual', icon: BITMAPS.history, large: true, perm: 'penjualan.history_harga' },
                ],
            },
            {
                title: 'Bayar Piutang',
                items: [
                    { key: 'bayar-piutang', label: 'Daftar Pembayaran', icon: BITMAPS.bayarPiutang, large: true, perm: 'penjualan.bayar_piutang' },
                    { key: 'status-bg-piutang', label: 'Status Lunas BG/Cek', icon: BITMAPS.statusBg, large: true, perm: 'penjualan.bayar_piutang' },
                ],
            },
            {
                title: 'Retur',
                items: [{ key: 'retur-jual', label: 'Retur Penjualan', icon: BITMAPS.returJual, large: true, perm: 'penjualan.retur' }],
            },
            {
                title: 'Point',
                items: [{ key: 'point-transaksi', label: 'Point Penjualan', icon: BITMAPS.pointJual, large: true, perm: 'penjualan.point' }],
            },
            {
                title: 'Pajak',
                items: [{ key: 'faktur-pajak', label: 'Ekspor CSV Faktur Pajak Keluaran', icon: BITMAPS.excelBesar, large: true, perm: 'penjualan.transaksi', plainDeny: true }],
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
                title: 'Data Perkiraan',
                items: [{ key: 'perkiraan', label: 'Daftar Perkiraan', icon: BITMAPS.perkiraan, large: true, perm: 'akuntansi.perkiraan' }],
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
                title: 'Akuntansi',
                items: [{ key: 'jurnal', label: 'Daftar Jurnal', icon: BITMAPS.jurnal, large: true, perm: 'akuntansi.jurnal' }],
            },
            {
                title: 'Pengaturan',
                items: [
                    { key: 'saldo-awal-perkiraan', label: 'Saldo Awal Perkiraan', icon: BITMAPS.saldoAwal, perm: 'akuntansi.saldo_awal' },
                    { key: 'saldo-hutang', label: 'Saldo Awal Hutang', icon: BITMAPS.supplier, perm: 'pembelian.bayar_hutang' },
                    { key: 'saldo-awal-piutang', label: 'Saldo Awal Piutang', icon: BITMAPS.pelanggan, perm: 'akuntansi.saldo_awal' },
                    { key: 'setting-perkiraan', label: 'Setting Perkiraan', icon: BITMAPS.pengaturan, perm: 'akuntansi.setting' },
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
                title: 'Master',
                items: [
                    menuBtn('Laporan Master', 'doc', [
                        lap('data-item', 'Daftar Item', OP),
                        lap('data-item-multi-harga', 'Daftar Item Multi Harga', OP),
                        lap('data-supplier', 'Daftar Supplier', OP),
                        lap('data-pelanggan', 'Daftar Pelanggan', OP),
                        lap('data-sales', 'Daftar Sales', OP),
                    ]),
                ],
            },
            {
                title: 'Pembelian',
                items: [
                    menuBtn('Laporan Pembelian', 'doc', [
                        lap('pesanan-pembelian', 'Pesanan Pembelian', OP),
                        lap('pembelian', 'Pembelian', OP),
                        lap('retur-beli', 'Retur Pembelian', OP),
                        lap('pembelian-per-item', 'Pembelian per Item', OP),
                    ]),
                ],
            },
            {
                title: 'Penjualan',
                items: [
                    menuBtn('Laporan Penjualan', 'doc', [
                        lap('pesanan-penjualan', 'Pesanan Penjualan', OP),
                        lap('penjualan', 'Penjualan', OP),
                        lap('retur-penjualan', 'Retur Penjualan', OP),
                        lap('penjualan-per-item', 'Penjualan per Item', OP),
                        lap('retur-penjualan-per-item', 'Retur Penjualan per Item', OP),
                        lap('penjualan-per-supplier', 'Penjualan per Supplier', OP),
                        lap('penjualan-wilayah', 'Penjualan per Wilayah Pelanggan', OP),
                        lap('penjualan-wilayah-jenis-merek', 'Penjualan per Wilayah Jenis Merek', OP),
                        lap('komisi-sales', 'Komisi Sales', OP),
                        lap('pembayaran-kartu', 'Pembayaran Kartu Debit & Kredit', OP),
                        lap('pembayaran-emoney', 'Pembayaran E-Money', OP),
                        lap('point-pelanggan', 'Point Pelanggan', OP),
                        { ...lap('grafik-penjualan-item', 'Grafik Penjualan Item Terbaik', OP, 'chart-small'), separator: true },
                        lap('grafik-penjualan-harian', 'Grafik Penjualan Harian', OP, 'chart-small'),
                        lap('grafik-penjualan-bulanan', 'Grafik Penjualan Bulanan', OP, 'chart-small'),
                        lap('grafik-kedatangan-pelanggan', 'Grafik Kedatangan Pelanggan', OP, 'chart-small'),
                        { key: 'faktur-pajak', label: 'Csv Faktur Pajak Keluaran', icon: BITMAPS.datasheet, perm: 'penjualan.transaksi' },
                    ]),
                ],
            },
            {
                title: 'Hutang Piutang',
                items: [
                    menuBtn('Laporan Hutang', 'doc', [
                        lap('beredar-hutang', 'Hutang Beredar', HP),
                        lap('umur-hutang', 'Umur Hutang', HP),
                        lap('buku-bantu-hutang', 'Buku Bantu Hutang', HP),
                        lap('mutasi-hutang', 'Mutasi Hutang', HP),
                        lap('buku-transaksi-hutang', 'Buku Hutang per Transaksi', HP),
                        lap('pembayaran-hutang', 'Pembayaran Hutang', HP),
                    ]),
                    menuBtn('Laporan Piutang', 'doc', [
                        lap('beredar-piutang', 'Piutang Beredar', HP),
                        lap('piutang-sales', 'Piutang per Sales', HP),
                        lap('piutang-wilayah', 'Piutang Wilayah', HP),
                        lap('umur-piutang', 'Umur Piutang', HP),
                        lap('buku-bantu-piutang', 'Buku Bantu Piutang', HP),
                        lap('mutasi-piutang', 'Mutasi Piutang', HP),
                        lap('buku-transaksi-piutang', 'Buku Piutang per Transaksi', HP),
                        lap('pembayaran-piutang', 'Pembayaran Piutang', HP),
                    ]),
                ],
            },
            {
                title: 'Persediaan',
                items: [
                    menuBtn('Laporan Persediaan', 'doc', [
                        lap('mutasi-item', 'Mutasi Item', HP),
                        lap('item-masuk', 'Item Masuk', HP),
                        lap('item-keluar', 'Item Keluar', HP),
                        lap('item-opname', 'Item Opname', HP),
                        lap('item-transfer', 'Item Transfer', HP),
                        lap('item-serial', 'Item Serial', HP),
                        lap('history-serial', 'History Serial', HP),
                    ]),
                ],
            },
            {
                title: 'Akuntansi',
                items: [
                    { ...lap('daftar-perkiraan', 'Daftar Perkiraan', KU), icon: 'doc', large: true },
                    menuBtn('Laporan Kas', 'doc', [
                        lap('laporan-kas-masuk', 'Kas Masuk', KU),
                        lap('laporan-kas-keluar', 'Kas Keluar', KU),
                        lap('laporan-kas-transfer', 'Kas Transfer', KU),
                    ]),
                    menuBtn('Laba Jual', 'doc', [
                        lap('laba-per-item', 'Laba per Item', KU),
                        lap('laba-per-penjualan', 'Laba per Penjualan', KU),
                    ]),
                    menuBtn('Data Jurnal', 'doc', [
                        lap('daftar-jurnal', 'Daftar Jurnal', KU),
                        lap('jurnal-tidak-seimbang', 'Analisa Jurnal Tidak Seimbang', KU),
                    ]),
                    menuBtn('Buku Besar', 'doc', [
                        lap('buku-besar', 'Buku Besar', KU),
                        lap('neraca-saldo', 'Neraca Saldo', KU),
                        lap('neraca-lajur', 'Neraca Lajur', KU),
                    ]),
                    menuBtn('Keuangan', 'doc', [
                        lap('neraca', 'Neraca', KU),
                        lap('laba-rugi', 'Laba Rugi', KU),
                        lap('laba-rugi-ytd', 'Laba Rugi YTD', KU),
                    ]),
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
                    menuBtn('Data User', BITMAPS.userBig, [
                        { key: 'kelompok-akses', label: 'Kelompok Akses User', icon: BITMAPS.userGrup, perm: 'pengaturan.user' },
                        { key: 'user', label: 'Daftar User', icon: BITMAPS.userSuit, perm: 'pengaturan.user' },
                    ]),
                    { key: 'perusahaan', label: 'Data Perusahaan', icon: BITMAPS.home, large: true, perm: 'pengaturan.perusahaan' },
                    { key: 'pengaturan-umum', label: 'Pengaturan Umum', icon: BITMAPS.pengaturan, large: true, perm: 'pengaturan.umum' },
                    { key: 'periode', label: 'Periode Transaksi', icon: BITMAPS.periode16, perm: 'pengaturan.periode' },
                    {
                        key: 'menu-Setting Nomor',
                        label: 'Setting Nomor',
                        icon: BITMAPS.notrs ?? BITMAPS.datasheet,
                        menu: [
                            { key: 'nomor-transaksi', label: 'No. Transaksi', icon: BITMAPS.notrs ?? BITMAPS.datasheet, perm: 'pengaturan.nomor' },
                            { key: 'nomor-master', label: 'No. Suplier, Pelanggan, Sales', icon: BITMAPS.notrs ?? BITMAPS.datasheet, perm: 'pengaturan.umum' },
                        ],
                    },
                    { key: 'mini-printer', label: 'Mini Printer', icon: BITMAPS.printer16, perm: 'pengaturan.hardware' },
                    { key: 'customer-display', label: 'Customer Display', icon: BITMAPS.monitor, perm: 'pengaturan.hardware' },
                    {
                        key: 'menu-Tema',
                        label: 'Tema',
                        icon: BITMAPS.tema16,
                        menu: [
                            { key: 'tema-classic', label: 'Classic Blue', icon: BITMAPS.tema16, url: '/pengaturan/tema' },
                            { key: 'tema-silver', label: 'Silver', icon: BITMAPS.tema16, url: '/pengaturan/tema' },
                            { key: 'tema-dark', label: 'Dark / Pro', icon: BITMAPS.tema16, url: '/pengaturan/tema' },
                        ],
                    },
                    { key: 'tentang', label: 'Informasi', icon: BITMAPS.info },
                ],
            },
            {
                title: 'Import & Export',
                items: [
                    menuBtn('Dari Excel', BITMAPS.excelBig ?? BITMAPS.excel, [
                        { key: 'import-item', label: 'Import Data Item dari Excel', perm: 'pengaturan.import' },
                        { key: 'import-supplier', label: 'Import Data Supplier dari Excel', perm: 'pengaturan.import' },
                        { key: 'import-pelanggan', label: 'Import Data Pelanggan dari Excel', perm: 'pengaturan.import' },
                    ]),
                    menuBtn('Ke Excel', BITMAPS.excelBig ?? BITMAPS.excel, [
                        { key: 'export-item', label: 'Export Data Item ke Excel', perm: 'pengaturan.export' },
                        { key: 'export-supplier', label: 'Export Data Supplier ke Excel', perm: 'pengaturan.export', url: '/pengaturan/export/mitra/supplier' },
                        { key: 'export-pelanggan', label: 'Export Data Pelanggan ke Excel', perm: 'pengaturan.export', url: '/pengaturan/export/mitra/pelanggan' },
                    ]),
                    { key: 'import-lama', label: 'Dari Program Lama', icon: BITMAPS.database, large: true, perm: 'pengaturan.import' },
                ],
            },
            {
                title: 'Database',
                items: [
                    { key: 'backup', label: 'Backup Database', icon: BITMAPS.databaseSmall, large: true, perm: 'pengaturan.backup' },
                    { key: 'restore', label: 'Restore Database', icon: BITMAPS.databaseNew, large: true, perm: 'pengaturan.restore' },
                    { key: 'kosongkan-data', label: 'Kosongkan Data', icon: BITMAPS.databaseSmall, perm: 'pengaturan.kosongkan', url: '/pengaturan/kosongkan-data' },
                    { key: 'kosongkan-data-pindah-saldo', label: 'Kosongkan Data Pindah Saldo', icon: BITMAPS.databaseSmall, perm: 'pengaturan.restore' },
                    { key: 'database', label: 'Pengaturan DB', icon: BITMAPS.databaseSearch, perm: 'pengaturan.database' },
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

/**
 * Pastikan "Menu Utama" selalu pertama dan tab aktif tercatat dengan URL terbarunya.
 * `before`: tab pendamping yang dibuka sebelum tab aktif bila belum ada (mis. Daftar Kasir sebelum Kasir).
 */
function syncTabs(prev, label, url, before = []) {
    let list = prev.filter((t) => t && t.label);
    if (!list.some((t) => t.label === HOME_TAB.label)) {
        list = [HOME_TAB, ...list];
    }
    if (!list.some((t) => t.label === label)) {
        before.forEach((t) => {
            if (t?.label && !list.some((x) => x.label === t.label)) {
                list = [...list, { label: t.label, url: t.url }];
            }
        });
    }
    const target = label === HOME_TAB.label ? HOME_TAB.url : url;
    return list.some((t) => t.label === label)
        ? list.map((t) => (t.label === label ? { ...t, url: target } : t))
        : [...list, { label, url: target }];
}

let unsavedGuard = null;

/**
 * Daftarkan form yang punya perubahan belum disimpan. Saat tab ditutup dan `dirty`, tampil konfirmasi
 * "Maaf Data belum selesai disimpan..." (Ya / Tidak / Batal) seperti iPos.
 */
export function useUnsavedGuard(label, dirty, save) {
    const ref = useRef({ dirty, save });
    ref.current = { dirty, save };
    useEffect(() => {
        const guard = { label, get: () => ref.current };
        unsavedGuard = guard;
        return () => {
            if (unsavedGuard === guard) unsavedGuard = null;
        };
    }, [label]);
}

function doCloseWorkspaceTab(label) {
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

/** Menutup tab kerja (tombol Tutup / tanda ×) lalu pindah ke tab sebelumnya. */
export function closeWorkspaceTab(label) {
    if (unsavedGuard && unsavedGuard.label === label && unsavedGuard.get().dirty) {
        const g = unsavedGuard.get();
        window.dispatchEvent(new CustomEvent('ipos:unsaved', { detail: { save: g.save, proceed: () => doCloseWorkspaceTab(label) } }));
        return;
    }
    doCloseWorkspaceTab(label);
}

/**
 * Base desktop MDI-like layout matching Tampilan Awal Setelah Login/Menu Utama Setelah Login.png.
 */
export default function RibbonLayout({
    title = null,
    user = null,
    location = null,
    host = null,
    database = null,
    statusText = 'Selamat Datang di Program Toko iPos Web 4.0',
    activeWorkspaceTab = 'Menu Utama',
    shortcutHints = '',
    initialRibbon = 'master',
    onMenuSelect = null,
    companionTabs = [],
    children,
}) {
    const page = usePage();
    const pageProps = page.props || {};
    const [unsaved, setUnsaved] = useState(null);
    useEffect(() => {
        const on = (e) => setUnsaved(e.detail);
        window.addEventListener('ipos:unsaved', on);
        return () => window.removeEventListener('ipos:unsaved', on);
    }, []);
    const pageUrl = page.url || '/';
    const authUser = pageProps.auth?.user;
    const permissions = pageProps.auth?.permissions || {};
    const activeConn = pageProps.activeConnection || {};

    const resolvedUser = user ?? authUser?.username ?? authUser?.name ?? 'ADMIN';
    const resolvedLocation = location ?? authUser?.location_code ?? 'UTM';
    const resolvedHost = host ?? activeConn.host ?? '127.0.0.1';
    const resolvedDatabase = database ?? activeConn.database ?? 'dbkasir';

    // Judul jendela seragam: '<nama layar> - i P o s 4.0.9.0'; tanpa title eksplisit pakai nama tab kerja aktif.
    const windowTitle = `${(title || '').split(' - i P o s')[0].trim() || activeWorkspaceTab} - i P o s 4.0.9.0`;
    const [activeRibbon, setActiveRibbon] = useState(initialRibbon);
    // Status ribbon dipertahankan antar halaman (sessionStorage) supaya tidak menutup sendiri saat berpindah menu.
    const [collapsed, setCollapsedRaw] = useState(() => {
        try {
            const saved = window.sessionStorage.getItem('ribbonCollapsed');
            if (saved !== null) return saved === '1';
        } catch (e) { /* abaikan */ }
        return Boolean(!pageProps.auth?.user?.user_group?.is_super_admin && pageProps.auth?.permissions?.['menu.kasir']?.view);
    });
    const setCollapsed = (v) => setCollapsedRaw((prev) => {
        const next = typeof v === 'function' ? v(prev) : v;
        try { window.sessionStorage.setItem('ribbonCollapsed', next ? '1' : '0'); } catch (e) { /* abaikan */ }
        return next;
    });
    const [denied, setDenied] = useState(null);
    const [openMenu, setOpenMenu] = useState(null);
    const [tabs, setTabs] = useState(() => syncTabs(loadTabs(), activeWorkspaceTab, pageUrl, companionTabs));

    useEffect(() => {
        setTabs((prev) => {
            const next = syncTabs(prev, activeWorkspaceTab, pageUrl, companionTabs);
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
    // Semua "Tampil Menu" dimatikan (mis. user KASIR iPos): ribbon kosong, hanya tombol aplikasi & tab kerja.
    const noRibbon = visibleRibbonTabs.length === 0;
    const currentRibbon = visibleRibbonTabs.find((t) => t.id === activeRibbon) || visibleRibbonTabs[0] || null;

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
        database: '/pengaturan/database',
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
        'saldo-awal': '/persediaan/saldo-awal/baru',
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

    // F1 = tampil/sembunyikan ribbon (seperti iPos).
    useEffect(() => {
        const onKey = (e) => {
            if (e.key === 'F1') {
                e.preventDefault();
                setCollapsed((v) => !v);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    const toggleMenu = (item, el) => {
        if (openMenu?.key === item.key) {
            setOpenMenu(null);
            return;
        }
        const r = el.getBoundingClientRect();
        setOpenMenu({ key: item.key, menu: item.menu, left: r.left, top: r.bottom });
    };

    const handleItemClick = (item) => {
        if (item.perm && !canAccessItem(item)) {
            setDenied(item.plainDeny ? 'plain' : 'otorisasi');
            return;
        }
        if (onMenuSelect) {
            onMenuSelect(item.key, item);
            return;
        }
        if (item.url) {
            router.visit(item.url);
        } else if (item.key === 'logout') {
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
            {unsaved && (
                <div className="fixed inset-0 z-[1000] flex items-center justify-center bg-black/20">
                    <div className="w-[380px] border border-[#6b7280] bg-[#f0f0f0] shadow-lg">
                        <div className="win-titlebar flex h-7 items-center px-2 text-[12px]">Program Toko iPos</div>
                        <div className="flex gap-3 p-4 text-[12px]">
                            <span className="text-[26px] text-[#2563eb]">?</span>
                            <p>Maaf Data belum selesai disimpan.<br />Apakah perubahan terakhir akan disimpan ?</p>
                        </div>
                        <div className="flex justify-center gap-2 pb-3">
                            <button type="button" autoFocus className="win-btn h-[26px] w-[80px] rounded-[2px]" onClick={() => { const u = unsaved; setUnsaved(null); u.save?.(); }}>Ya</button>
                            <button type="button" className="win-btn h-[26px] w-[80px] rounded-[2px]" onClick={() => { const u = unsaved; setUnsaved(null); u.proceed(); }}>Tidak</button>
                            <button type="button" className="win-btn h-[26px] w-[80px] rounded-[2px]" onClick={() => setUnsaved(null)}>Batal</button>
                        </div>
                    </div>
                </div>
            )}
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
                        {visibleRibbonTabs.length > 1 && visibleRibbonTabs.map((tab) => {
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
                        {windowTitle} , User : {resolvedUser} , Lokasi : {resolvedLocation} , Host : {resolvedHost} , Database : {resolvedDatabase}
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
                        {!noRibbon && <button
                            type="button"
                            onClick={() => setCollapsed((v) => !v)}
                            title={collapsed ? 'Tampilkan Ribbon' : 'Sembunyikan Ribbon'}
                            className="flex h-5 w-5 items-center justify-center rounded text-[#475569] hover:bg-white/70"
                        >
                            {collapsed ? '▾' : '▴'}
                        </button>}
                    </div>
                </div>

                {/* Ribbon Command Strip */}
                {!collapsed && currentRibbon && (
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
                                                    onClick={(e) => {
                                                        if (item.menu) {
                                                            toggleMenu(item, e.currentTarget);
                                                        } else {
                                                            setOpenMenu(null);
                                                            handleItemClick(item);
                                                        }
                                                    }}
                                                    title={allowed ? item.label : `${item.label} (Tidak ada akses)`}
                                                    className={`flex min-w-[54px] flex-col items-center justify-center gap-0.5 rounded-[2px] px-1.5 py-1 text-center text-[10.5px] leading-tight hover:border hover:border-[#8bb8e8] hover:bg-[#fff8dc] ${
                                                        openMenu?.key === item.key ? 'border border-[#8bb8e8] bg-[#fff8dc]' : ''
                                                    } text-[#1e293b]`}
                                                >
                                                    <ItemIcon icon={item.icon} className="h-7 w-7 object-contain" />
                                                    <span className="max-w-[68px]">
                                                        {item.label}
                                                        {item.menu && <span className="ml-0.5 text-[8px]">▾</span>}
                                                    </span>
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
                                                            onClick={(e) => {
                                                                if (item.menu) {
                                                                    toggleMenu(item, e.currentTarget);
                                                                } else {
                                                                    setOpenMenu(null);
                                                                    handleItemClick(item);
                                                                }
                                                            }}
                                                            title={allowed ? item.label : `${item.label} (Tidak ada akses)`}
                                                            className={`flex items-center gap-1 rounded-[2px] border px-1.5 py-0.5 text-left text-[11px] hover:border-[#8bb8e8] hover:bg-[#fff8dc] ${
                                                                openMenu?.key === item.key ? 'border-[#e0a63a] bg-[#ffe9a8]' : 'border-transparent'
                                                            } text-[#1e293b]`}
                                                        >
                                                            <ItemIcon icon={item.icon} className="h-4 w-4 shrink-0 object-contain" />
                                                            <span className="whitespace-nowrap">{item.label}</span>
                                                            {item.menu && <span className="text-[8px]">▾</span>}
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

                {/* Dropdown chevron (fixed agar tidak terpotong overflow ribbon) */}
                {openMenu && (
                    <>
                        <div className="fixed inset-0 z-40" onClick={() => setOpenMenu(null)} />
                        <div
                            className="fixed z-50 min-w-[200px] max-h-[70vh] overflow-y-auto border border-[#9db3cc] bg-white py-0.5 shadow-lg"
                            style={{ left: openMenu.left, top: openMenu.top }}
                        >
                            {openMenu.menu.map((sub) => {
                                const allowed = canAccessItem(sub);
                                return (
                                    <button
                                        key={sub.key}
                                        type="button"
                                        onClick={() => {
                                            setOpenMenu(null);
                                            handleItemClick(sub);
                                        }}
                                        className={`flex w-full items-center gap-2 whitespace-nowrap px-2 py-1 text-left text-[12px] hover:bg-[#fff1b8] ${sub.separator ? 'mt-1 border-t border-dashed border-[#b6c4d4] pt-1.5 ' : ''}${
                                            allowed ? 'text-[#1e293b]' : 'text-[#94a3b8]'
                                        }`}
                                    >
                                        {sub.icon && <ItemIcon icon={sub.icon} className="h-4 w-4 shrink-0 object-contain" />}
                                        <span className={sub.icon ? '' : 'pl-6'}>{sub.label}</span>
                                    </button>
                                );
                            })}
                        </div>
                    </>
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

            {denied && (
                <div className="fixed inset-0 z-[80] flex items-center justify-center bg-black/30" onMouseDown={() => setDenied(null)}>
                    <div className="w-[420px] border border-[#8fa3b8] bg-[#f0f0f0] shadow-2xl" onMouseDown={(e) => e.stopPropagation()}>
                        <div className="border-b border-[#c4d0de] bg-[#dce6f2] px-2 py-1 text-[12px]">{denied === 'plain' ? 'Program Toko iPos' : 'Otorisasi Akses'}</div>
                        <div className="space-y-3 p-4 text-[12px]">
                            <div>{denied === 'plain' ? 'Maaf anda tidak memiliki hak akses.' : 'Maaf anda tidak memiliki hak akses untuk membuka form / menjalankan modul ini.'}</div>
                            <div className="flex justify-end"><button type="button" autoFocus onClick={() => setDenied(null)} className="win-btn h-[26px] rounded-[2px] px-4">Batal</button></div>
                        </div>
                    </div>
                </div>
            )}

            <footer className="flex h-6 shrink-0 items-center justify-between border-t border-[#c4ceda] bg-[#eef2f6] px-2.5 text-[11px] text-[#334155]">
                <span>{shortcutHints || statusText}</span>
                <span className="text-[#64748b]">
                    {authUser ? `Grup: ${authUser.user_group?.name || '-'} • ` : ''}iPos Web 4.0
                </span>
            </footer>
        </div>
    );
}
