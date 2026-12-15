import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import ActionToolbar from '../../../Components/Desktop/ActionToolbar';
import DataTable from '../../../Components/Desktop/DataTable';
import DesktopModal from '../../../Components/Desktop/DesktopModal';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

const MONTHS = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

function formatNum(val) {
    return Number(val || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export default function KartuStok({
    selectedItem = null,
    movements = [],
    summary = { saldo_awal: 0, total_masuk: 0, total_keluar: 0, saldo_akhir: 0 },
    warehouses = [],
    items = [],
    filters = {},
}) {
    const [kode, setKode] = useState(filters.kode || '');
    const [month, setMonth] = useState(filters.month || new Date().getMonth() + 1);
    const [year, setYear] = useState(filters.year || new Date().getFullYear());
    const [warehouseId, setWarehouseId] = useState(filters.warehouse_id ?? 'all');
    const [pickerOpen, setPickerOpen] = useState(false);
    const [pickerSearch, setPickerSearch] = useState('');

    const runProcess = (overrideKode = null) => {
        router.get(
            '/master/kartu-stok',
            {
                kode: overrideKode ?? kode,
                month,
                year,
                warehouse_id: warehouseId,
            },
            { preserveState: true, replace: true }
        );
    };

    const filteredPickerItems = items.filter((it) => {
        const q = pickerSearch.trim().toLowerCase();
        if (!q) return true;
        return (
            it.kode.toLowerCase().includes(q) ||
            it.nama.toLowerCase().includes(q) ||
            (it.barcode || '').toLowerCase().includes(q)
        );
    });

    const columns = [
        { key: 'no_transaksi', label: 'No Transaksi', className: 'w-36 font-mono' },
        { key: 'kantor', label: 'Kantor', className: 'w-20' },
        { key: 'tanggal', label: 'Tanggal', className: 'w-36' },
        { key: 'tipe', label: 'Tipe', className: 'w-28 font-medium' },
        { key: 'keterangan', label: 'Keterangan', className: 'min-w-[200px]' },
        {
            key: 'qty_masuk',
            label: 'Masuk',
            className: 'w-24 text-right tabular-nums text-emerald-700',
            render: (r) => formatNum(r.qty_masuk),
        },
        {
            key: 'qty_keluar',
            label: 'Keluar',
            className: 'w-24 text-right tabular-nums text-rose-700',
            render: (r) => formatNum(r.qty_keluar),
        },
        {
            key: 'saldo',
            label: 'Saldo',
            className: 'w-24 text-right tabular-nums font-semibold',
            render: (r) => formatNum(r.saldo),
        },
        { key: 'relasi_nama', label: 'Supplier/Pelanggan', className: 'min-w-[150px]' },
    ];

    return (
        <RibbonLayout
            title="Kartu Stok - i P o s 4.0.9.0"
            activeWorkspaceTab="Kartu Stok"
            initialRibbon="master"
            shortcutHints="[F11] : Proses, [CTRL+END] : Keluar"
        >
            <Head title="Kartu Stok" />

            <div className="flex flex-1 flex-col overflow-hidden bg-white">
                {/* Filter Bar matching 09 - Kartu Stok.png */}
                <div className="border-b border-[#cbd5e1] bg-[#f8fafc] px-3 py-2 text-[11.5px]">
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="w-24 font-medium text-[#334155]">Kode Item :</label>
                        <input
                            type="text"
                            value={kode}
                            onChange={(e) => setKode(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && runProcess()}
                            placeholder="Ketik kode / barcode..."
                            className="win-input h-6 w-40 font-mono"
                        />
                        <button
                            type="button"
                            onClick={() => setPickerOpen(true)}
                            title="Pilih Item"
                            className="win-btn h-6 px-2"
                        >
                            <img src={BITMAPS.daftarItem} alt="Pilih" className="h-3.5 w-3.5" />
                        </button>
                        <input
                            type="text"
                            readOnly
                            value={
                                selectedItem
                                    ? `${selectedItem.nama} (${selectedItem.base_unit?.kode || '-'})`
                                    : kode
                                      ? 'Item tidak ditemukan'
                                      : ''
                            }
                            className="win-input h-6 flex-1 min-w-[200px] bg-[#f1f5f9] text-[#334155]"
                        />
                    </div>

                    <div className="mt-1.5 flex flex-wrap items-center gap-3">
                        <div className="flex items-center gap-2">
                            <label className="w-24 font-medium text-[#334155]">Periode :</label>
                            <select
                                value={month}
                                onChange={(e) => setMonth(Number(e.target.value))}
                                className="win-input h-6 w-32"
                            >
                                {MONTHS.map((m, idx) => (
                                    <option key={m} value={idx + 1}>
                                        {m}
                                    </option>
                                ))}
                            </select>
                            <input
                                type="number"
                                min="2000"
                                max="2100"
                                value={year}
                                onChange={(e) => setYear(Number(e.target.value))}
                                className="win-input h-6 w-20 text-center"
                            />
                        </div>

                        <div className="flex items-center gap-2">
                            <label className="font-medium text-[#334155]">Gudang :</label>
                            <select
                                value={warehouseId}
                                onChange={(e) => setWarehouseId(e.target.value)}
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

                        <button
                            type="button"
                            onClick={() => runProcess()}
                            className="win-btn flex h-6 items-center gap-1 px-3 font-medium"
                        >
                            <img src={BITMAPS.pengaturan} alt="" className="h-3.5 w-3.5" />
                            <span>Proses</span>
                        </button>
                    </div>
                </div>

                {/* Grid */}
                <div className="flex-1 overflow-auto p-2">
                    <DataTable
                        columns={columns}
                        rows={movements}
                        emptyText={
                            selectedItem
                                ? 'Tidak ada mutasi stok pada periode yang dipilih.'
                                : 'Pilih atau masukkan Kode Item lalu klik Proses.'
                        }
                    />
                </div>

                {/* Summary Bar + Action Toolbar */}
                <div className="border-t border-[#cbd5e1] bg-[#f8fafc] px-3 py-1.5 text-[11.5px]">
                    <div className="flex flex-wrap items-center gap-6">
                        <div className="flex items-center gap-2">
                            <span className="w-24 font-medium text-[#334155]">Total Masuk :</span>
                            <input
                                readOnly
                                value={formatNum(summary.total_masuk)}
                                className="win-input h-6 w-28 bg-white text-right font-mono tabular-nums"
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="w-24 font-medium text-[#334155]">Saldo Awal :</span>
                            <input
                                readOnly
                                value={formatNum(summary.saldo_awal)}
                                className="win-input h-6 w-28 bg-white text-right font-mono tabular-nums"
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="w-24 font-medium text-[#334155]">Total Keluar :</span>
                            <input
                                readOnly
                                value={formatNum(summary.total_keluar)}
                                className="win-input h-6 w-28 bg-white text-right font-mono tabular-nums"
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="w-24 font-medium text-[#334155]">Saldo Akhir :</span>
                            <input
                                readOnly
                                value={formatNum(summary.saldo_akhir)}
                                className="win-input h-6 w-28 bg-white text-right font-mono font-bold tabular-nums"
                            />
                        </div>
                    </div>
                </div>

                <ActionToolbar
                    leftActions={[
                        {
                            key: 'print',
                            label: 'Cetak',
                            icon: BITMAPS.cetak,
                            disabled: !selectedItem,
                            onClick: () => window.print(),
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

            <DesktopModal
                open={pickerOpen}
                title="Pilih Item - Kartu Stok"
                onClose={() => setPickerOpen(false)}
                widthClass="max-w-xl"
            >
                <div className="space-y-2 p-2">
                    <input
                        type="text"
                        value={pickerSearch}
                        onChange={(e) => setPickerSearch(e.target.value)}
                        placeholder="Cari kode / nama item..."
                        className="win-input h-7 w-full"
                    />
                    <div className="max-h-72 overflow-y-auto border border-[#cbd5e1]">
                        <table className="w-full border-collapse text-[11.5px]">
                            <thead className="win-table-header">
                                <tr>
                                    <th className="border-b border-[#cbd5e1] px-2 py-1 text-left">Kode</th>
                                    <th className="border-b border-[#cbd5e1] px-2 py-1 text-left">Barcode</th>
                                    <th className="border-b border-[#cbd5e1] px-2 py-1 text-left">Nama Item</th>
                                </tr>
                            </thead>
                            <tbody>
                                {filteredPickerItems.map((it) => (
                                    <tr
                                        key={it.id}
                                        onClick={() => {
                                            setKode(it.kode);
                                            setPickerOpen(false);
                                            runProcess(it.kode);
                                        }}
                                        className="cursor-pointer hover:bg-[#dbeafe]"
                                    >
                                        <td className="border-b border-[#e2e8f0] px-2 py-1 font-mono">{it.kode}</td>
                                        <td className="border-b border-[#e2e8f0] px-2 py-1 font-mono">{it.barcode || '-'}</td>
                                        <td className="border-b border-[#e2e8f0] px-2 py-1">{it.nama}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </DesktopModal>
        </RibbonLayout>
    );
}
