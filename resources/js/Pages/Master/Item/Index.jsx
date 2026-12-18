import React, { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import ActionToolbar from '../../../Components/Desktop/ActionToolbar';
import DataTable from '../../../Components/Desktop/DataTable';
import DesktopModal from '../../../Components/Desktop/DesktopModal';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

const TIPE_LABELS = {
    barang: 'INV',
    rakitan: 'ASM',
    non_inventory: 'NON-INV',
    jasa: 'SRV',
};

const TIPE_OPTIONS = [
    { value: 'barang', label: 'Barang' },
    { value: 'rakitan', label: 'Rakitan' },
    { value: 'non_inventory', label: 'Non Inventory' },
    { value: 'jasa', label: 'Jasa' },
    { value: 'all', label: 'Semua' },
];

function formatNumber(val) {
    const num = Number(val || 0);
    return num.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export default function ItemIndex({ items = [], warehouses = [], satuanSalah = [], filters = {} }) {
    const { auth, flash } = usePage().props;
    const perms = auth?.permissions?.['master.item'] || {};
    const isSuper = Boolean(auth?.user?.user_group?.is_super_admin);

    const canCreate = isSuper || Boolean(perms.create);
    const canEdit = isSuper || Boolean(perms.edit);
    const canDelete = isSuper || Boolean(perms.delete);

    const [q, setQ] = useState(filters.q || '');
    const [tipe, setTipe] = useState(filters.tipe || 'all');
    const [warehouseId, setWarehouseId] = useState(filters.warehouse_id ?? 'all');
    const [sort, setSort] = useState(filters.sort || 'kode');
    const [dir, setDir] = useState(filters.dir || 'asc');
    const [salahOpen, setSalahOpen] = useState(false);
    const [salahSel, setSalahSel] = useState([]);
    const [selectedRow, setSelectedRow] = useState(items[0] || null);

    useEffect(() => {
        if (items.length === 0) {
            setSelectedRow(null);
        } else if (!selectedRow || !items.some((r) => r.id === selectedRow.id)) {
            setSelectedRow(items[0]);
        }
    }, [items]);

    const applyFilters = (overrides = {}) => {
        router.get(
            '/master/item',
            {
                q: overrides.q ?? q,
                tipe: overrides.tipe ?? tipe,
                warehouse_id: overrides.warehouse_id ?? warehouseId,
                sort: overrides.sort ?? sort,
                dir: overrides.dir ?? dir,
            },
            { preserveState: true, replace: true }
        );
    };

    const handleReset = () => {
        setQ('');
        setTipe('all');
        setWarehouseId('all');
        setSort('kode');
        setDir('asc');
        router.get('/master/item', {}, { preserveState: true, replace: true });
    };

    const handleDuplicate = () => {
        if (!selectedRow) return;
        router.post(`/master/item/${selectedRow.id}/duplicate`);
    };

    const handleDelete = () => {
        if (!selectedRow) return;
        if (!window.confirm(`Hapus item ${selectedRow.kode} - ${selectedRow.nama}?`)) return;
        router.delete(`/master/item/${selectedRow.id}`);
    };

    const columns = [
        { key: 'kode', label: 'Kode Item', className: 'w-28 font-mono font-medium' },
        { key: 'barcode', label: 'Barcode', className: 'w-28 font-mono' },
        {
            key: 'nama',
            label: 'Nama Item',
            className: 'min-w-[180px]',
            render: (row) => (
                <div className="flex items-center gap-1.5">
                    <span>{row.nama}</span>
                    {row.is_serial && (
                        <span className="rounded bg-[#dbeafe] px-1 text-[10px] font-medium text-[#1e40af]">SN</span>
                    )}
                    {!row.is_active && (
                        <span className="rounded bg-[#fee2e2] px-1 text-[10px] font-medium text-[#991b1b]">Non-Aktif</span>
                    )}
                </div>
            ),
        },
        {
            key: 'stok_awal',
            label: 'Stok',
            className: 'w-20 text-right tabular-nums',
            render: (row) => formatNumber(row.stok_awal),
        },
        {
            key: 'base_unit',
            label: 'Satuan',
            className: 'w-20',
            render: (row) => row.base_unit?.kode || '-',
        },
        { key: 'rak', label: 'Rak', className: 'w-20' },
        {
            key: 'item_type',
            label: 'Jenis',
            className: 'w-24',
            render: (row) => row.item_type?.kode || '-',
        },
        {
            key: 'brand',
            label: 'Merek',
            className: 'w-24',
            render: (row) => row.brand?.kode || '-',
        },
        {
            key: 'harga_pokok',
            label: 'Harga Pokok',
            className: 'w-28 text-right tabular-nums',
            render: (row) => formatNumber(row.harga_pokok),
        },
        {
            key: 'harga_jual_default',
            label: 'Harga Jual',
            className: 'w-28 text-right tabular-nums font-medium',
            render: (row) => formatNumber(row.harga_jual_default),
        },
        {
            key: 'tipe',
            label: 'Tipe',
            className: 'w-20',
            render: (row) => TIPE_LABELS[row.tipe] || row.tipe,
        },
        { key: 'mata_uang', label: 'Mata Uang', className: 'w-20' },
        {
            key: 'stok_minimum',
            label: 'Stok Min.',
            className: 'w-20 text-right tabular-nums',
            render: (row) => formatNumber(row.stok_minimum),
        },
        { key: 'keterangan', label: 'Keterangan', className: 'min-w-[140px]' },
        {
            key: 'warehouse',
            label: 'Dept.',
            className: 'w-20',
            render: (row) => row.warehouse?.kode || '-',
        },
        {
            key: 'supplier',
            label: 'Supplier',
            className: 'w-28',
            render: (row) => row.supplier?.nama || '-',
        },
    ];

    return (
        <RibbonLayout
            title="Daftar Item - i P o s 4.0.9.0"
            activeWorkspaceTab="Daftar Item"
            initialRibbon="master"
            shortcutHints="[F9] : Baru, [F11] : Edit, [F12] : Hapus, [CTRL+END] : Keluar"
        >
            <Head title="Daftar Item" />

            <div className="flex flex-1 flex-col overflow-hidden bg-white">
                {flash?.success && (
                    <div className="border-b border-[#bbf7d0] bg-[#f0fdf4] px-3 py-1 text-[11px] text-[#166534]">
                        {flash.success}
                    </div>
                )}
                {flash?.error && (
                    <div className="border-b border-[#fecaca] bg-[#fef2f2] px-3 py-1 text-[11px] text-[#991b1b]">
                        {flash.error}
                    </div>
                )}

                {/* Filter Header matching 01 - Daftar Item.png */}
                <div className="border-b border-[#cbd5e1] bg-[#f8fafc] px-3 py-2 text-[11.5px]">
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="w-24 font-medium text-[#334155]">Kata Kunci :</label>
                        <input
                            type="text"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                            placeholder="Cari kode, barcode, nama item..."
                            className="win-input h-6 flex-1 min-w-[220px]"
                        />
                        <button
                            type="button"
                            onClick={() => applyFilters()}
                            title="Cari"
                            className="win-btn h-6 px-2.5"
                        >
                            <img src={BITMAPS.cari} alt="Cari" className="h-3.5 w-3.5" />
                        </button>
                        <button
                            type="button"
                            onClick={handleReset}
                            title="Refresh"
                            className="win-btn h-6 px-2.5"
                        >
                            <img src={BITMAPS.refresh} alt="Refresh" className="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <div className="mt-1.5 flex flex-wrap items-center gap-x-6 gap-y-1">
                        <div className="flex items-center gap-2">
                            <span className="w-24 font-medium text-[#334155]">Tipe Item :</span>
                            <div className="flex flex-wrap items-center gap-3">
                                {TIPE_OPTIONS.map((opt) => (
                                    <label key={opt.value} className="flex cursor-pointer items-center gap-1">
                                        <input
                                            type="radio"
                                            name="tipe_filter"
                                            checked={tipe === opt.value}
                                            onChange={() => {
                                                setTipe(opt.value);
                                                applyFilters({ tipe: opt.value });
                                            }}
                                        />
                                        <span>{opt.label}</span>
                                    </label>
                                ))}
                            </div>
                        </div>
                    </div>

                    <div className="mt-1.5 flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap items-center gap-4">
                            <div className="flex items-center gap-2">
                                <span className="w-24 font-medium text-[#334155]">Dept. / Gudang</span>
                                <select
                                    value={warehouseId}
                                    onChange={(e) => {
                                        setWarehouseId(e.target.value);
                                        applyFilters({ warehouse_id: e.target.value });
                                    }}
                                    className="win-input h-6 w-36"
                                >
                                    <option value="all">Semua</option>
                                    {warehouses.map((w) => (
                                        <option key={w.id} value={w.id}>
                                            {w.kode}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="flex items-center gap-1.5">
                                <span className="font-medium text-[#334155]">Urut berdasar :</span>
                                <select
                                    value={sort}
                                    onChange={(e) => {
                                        setSort(e.target.value);
                                        applyFilters({ sort: e.target.value });
                                    }}
                                    className="win-input h-6 w-36"
                                >
                                    <option value="kode">Kode Item</option>
                                    <option value="nama">Nama Item</option>
                                    <option value="harga_jual_default">Harga Jual</option>
                                    <option value="harga_pokok">Harga Pokok</option>
                                    <option value="stok_awal">Stok</option>
                                </select>
                                <button
                                    type="button"
                                    onClick={() => {
                                        const nextDir = dir === 'asc' ? 'desc' : 'asc';
                                        setDir(nextDir);
                                        applyFilters({ dir: nextDir });
                                    }}
                                    className="win-btn h-6 px-2 text-[11px]"
                                    title={dir === 'asc' ? 'Urut Naik (ASC)' : 'Urut Turun (DESC)'}
                                >
                                    {dir === 'asc' ? '▲ ASC' : '▼ DESC'}
                                </button>
                            </div>
                        </div>

                        <div className="text-[11px] font-medium text-[#475569]">
                            {items.length === 0 ? 'Tidak ada data yang ditemukan.' : `Total: ${items.length} item`}
                        </div>
                    </div>
                </div>

                {/* Data Grid */}
                <div className="flex-1 overflow-auto p-2">
                    <DataTable
                        columns={columns}
                        rows={items}
                        selectedId={selectedRow?.id}
                        onSelect={setSelectedRow}
                        onDoubleClick={(row) => router.visit(`/master/item/${row.id}/edit`)}
                        emptyText="Tidak ada data item. Klik 'Item Baru' untuk menambahkan."
                    />
                </div>

                {/* Bottom Action Toolbar */}
                <ActionToolbar
                    leftActions={[
                        {
                            key: 'new',
                            label: 'Item Baru',
                            icon: BITMAPS.tambah,
                            disabled: !canCreate,
                            onClick: () => router.visit('/master/item/baru'),
                        },
                        {
                            key: 'edit',
                            label: 'Edit Item',
                            icon: BITMAPS.edit,
                            disabled: !selectedRow || !canEdit,
                            onClick: () => selectedRow && router.visit(`/master/item/${selectedRow.id}/edit`),
                        },
                        {
                            key: 'duplicate',
                            label: 'Duplikasi',
                            icon: BITMAPS.datasheet,
                            disabled: !selectedRow || !canCreate,
                            onClick: handleDuplicate,
                        },
                        {
                            key: 'delete',
                            label: 'Hapus Item',
                            icon: BITMAPS.hapus,
                            disabled: !selectedRow || !canDelete,
                            onClick: handleDelete,
                        },
                        {
                            key: 'kartu-stok',
                            label: 'Kartu Stok',
                            icon: BITMAPS.kartuStok,
                            disabled: !selectedRow,
                            onClick: () => selectedRow && router.visit(`/master/kartu-stok?kode=${encodeURIComponent(selectedRow.kode)}`),
                        },
                        {
                            key: 'satuan-salah',
                            label: 'Satuan Salah',
                            icon: BITMAPS.datasheet,
                            onClick: () => { setSalahSel([]); setSalahOpen(true); },
                        },
                    ]}
                    rightActions={[
                        {
                            key: 'close',
                            label: 'Tutup',
                            icon: BITMAPS.kembali,
                            onClick: () => router.visit('/'),
                        },
                    ]}
                />
            </div>
        <DesktopModal open={salahOpen} onClose={() => setSalahOpen(false)} title="Konversi Satuan yang Salah" widthClass="w-[400px]">
                <div className="p-2 text-[12px]">
                    <div className="h-[220px] overflow-auto border border-[#9ca3af] bg-white">
                        <table className="w-full">
                            <thead className="bg-[#e5e7eb]"><tr><th className="w-6"></th><th className="text-left">Kode Item</th><th className="text-left">Nama Item</th><th className="text-left">Satuan</th><th className="text-right">Konversi</th></tr></thead>
                            <tbody>
                                {satuanSalah.map((r) => (
                                    <tr key={r.id} onClick={() => setSalahSel((p) => p.includes(r.id) ? p.filter((x) => x !== r.id) : [...p, r.id])} className={salahSel.includes(r.id) ? 'bg-[#bfdbfe]' : ''}>
                                        <td><input type="checkbox" readOnly checked={salahSel.includes(r.id)} /></td>
                                        <td>{r.kode}</td><td>{r.nama}</td><td>{r.satuan}</td><td className="text-right">{Number(r.konversi)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <div className="mt-2 flex justify-between">
                        <button type="button" className="win-btn" disabled={!canDelete || salahSel.length === 0} onClick={() => router.post('/master/item/satuan-salah/hapus', { ids: salahSel }, { preserveState: true, onSuccess: () => setSalahSel([]) })}>Hapus</button>
                        <button type="button" className="win-btn" onClick={() => setSalahOpen(false)}>Tutup</button>
                    </div>
                </div>
            </DesktopModal>
        </RibbonLayout>
    );
}
