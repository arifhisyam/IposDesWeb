import React, { useState } from 'react';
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
                title: 'Stok & Mutasi',
                items: [
                    { key: 'opname', label: 'Opname Stok', icon: BITMAPS.opname, large: true, perm: 'persediaan.opname' },
                    { key: 'item-masuk', label: 'Item Masuk', icon: BITMAPS.tambah, perm: 'persediaan.item_masuk' },
                    { key: 'item-keluar', label: 'Item Keluar', icon: BITMAPS.hapus, perm: 'persediaan.item_keluar' },
                    { key: 'transfer', label: 'Transfer Gudang', icon: BITMAPS.refresh, perm: 'persediaan.transfer' },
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
                title: 'Laporan',
                items: [{ key: 'pusat-laporan', label: 'Pusat Laporan', icon: BITMAPS.laporan, large: true, perm: 'laporan.operasional' }],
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
                    { key: 'pengaturan-umum', label: 'Pengaturan Umum', icon: BITMAPS.pengaturan, large: true, perm: 'pengaturan.umum' },
                    { key: 'nomor-master', label: 'Nomor Master', icon: BITMAPS.notrs ?? BITMAPS.datasheet, perm: 'pengaturan.umum' },
                    { key: 'database', label: 'Koneksi Database', icon: BITMAPS.database, large: true },
                    { key: 'user', label: 'Daftar User', icon: BITMAPS.userSmall, perm: 'pengaturan.user' },
                    { key: 'logout', label: 'Logout User', icon: BITMAPS.logout },
                ],
            },
        ],
    },
];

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
    const pageProps = usePage().props || {};
    const authUser = pageProps.auth?.user;
    const permissions = pageProps.auth?.permissions || {};
    const activeConn = pageProps.activeConnection || {};

    const resolvedUser = user ?? authUser?.username ?? authUser?.name ?? 'ADMIN';
    const resolvedLocation = location ?? authUser?.location_code ?? 'UTM';
    const resolvedHost = host ?? activeConn.host ?? '127.0.0.1';
    const resolvedDatabase = database ?? activeConn.database ?? 'dbkasir';

    const [activeRibbon, setActiveRibbon] = useState(initialRibbon);
    const [collapsed, setCollapsed] = useState(false);

    const currentRibbon = DEFAULT_RIBBON_TABS.find((t) => t.id === activeRibbon) || DEFAULT_RIBBON_TABS[0];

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
        po: '/pembelian/po',
        beli: '/pembelian/beli',
        'retur-beli': '/pembelian/retur',
        'history-harga': '/pembelian/history-harga',
        'bayar-hutang': '/pembelian/hutang',
        'status-bg': '/pembelian/status-bg',
        so: '/penjualan/so',
        jual: '/penjualan/jual',
        kasir: '/penjualan/kasir',
        'history-harga-jual': '/penjualan/history-harga',
        'bayar-piutang': '/penjualan/piutang',
        'status-bg-piutang': '/penjualan/status-bg',
        'retur-jual': '/penjualan/retur',
        'point-transaksi': '/penjualan/point',
        'faktur-pajak': '/penjualan/faktur-pajak',
    };

    const handleItemClick = (item) => {
        if (onMenuSelect) {
            onMenuSelect(item.key, item);
            return;
        }
        if (item.key === 'logout') {
            router.post('/logout');
        } else if (ROUTE_MAP[item.key]) {
            router.visit(ROUTE_MAP[item.key]);
        } else {
            router.visit(`/modul/${item.key}`);
        }
    };

    return (
        <div className="flex h-screen w-screen flex-col overflow-hidden bg-[#f0f0f0] text-[12px] text-[#1f2937]">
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
                        {DEFAULT_RIBBON_TABS.map((tab) => {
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
                                onClick={() => router.post('/logout')}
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

                {/* Open Workspace Tabs */}
                <div className="flex items-end border-t border-[#c4d0de] bg-[#dce6f2] px-1.5 pt-1">
                    <div className="rounded-t border border-b-0 border-[#b6c4d4] bg-white px-3 py-0.5 text-[11px] font-medium text-[#1e293b]">
                        {activeWorkspaceTab}
                    </div>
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
