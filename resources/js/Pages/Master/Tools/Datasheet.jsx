import React, { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import ActionToolbar from '../../../Components/Desktop/ActionToolbar';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

const PRICE_TYPE_FILTERS = [
    { value: 'none', label: 'Tanpa Harga' },
    { value: 'single', label: 'Satu Harga' },
    { value: 'unit', label: 'Satuan' },
    { value: 'qty', label: 'Jumlah' },
    { value: 'level', label: 'Level Harga' },
    { value: 'all', label: 'Semua' },
];

export default function Datasheet({ items = [], brands = [], filters = {} }) {
    const { auth, flash } = usePage().props;
    const perms = auth?.permissions?.['master.datasheet'] || {};
    const canEdit = Boolean(auth?.user?.user_group?.is_super_admin || perms.edit);

    const [q1, setQ1] = useState(filters.q1 || '');
    const [q2, setQ2] = useState(filters.q2 || '');
    const [brandId, setBrandId] = useState(filters.brand_id ?? 'all');
    const [priceMode, setPriceMode] = useState(filters.price_mode || 'all');
    const [sort, setSort] = useState(filters.sort || 'kode');
    const [dir, setDir] = useState(filters.dir || 'asc');
    const [rows, setRows] = useState([]);
    const [dirtyIds, setDirtyIds] = useState({});
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setRows(
            items.map((it) => ({
                ...it,
                harga_pokok: Number(it.harga_pokok || 0),
                harga_jual_default: Number(it.harga_jual_default || 0),
                margin_persen: Number(it.margin_persen || 0),
            }))
        );
        setDirtyIds({});
    }, [items]);

    const applyFilters = (overrides = {}) => {
        router.get(
            '/master/datasheet',
            {
                q1: overrides.q1 ?? q1,
                q2: overrides.q2 ?? q2,
                brand_id: overrides.brand_id ?? brandId,
                price_mode: overrides.price_mode ?? priceMode,
                sort: overrides.sort ?? sort,
                dir: overrides.dir ?? dir,
            },
            { preserveState: true, replace: true }
        );
    };

    const updateRowValue = (id, field, val) => {
        setRows((prev) =>
            prev.map((r) => {
                if (r.id !== id) return r;
                const updated = { ...r, [field]: val };
                const hpp = Number(field === 'harga_pokok' ? val : updated.harga_pokok) || 0;
                const jual = Number(field === 'harga_jual_default' ? val : updated.harga_jual_default) || 0;
                updated.margin_persen = hpp > 0 ? Math.round(((jual - hpp) / hpp) * 10000) / 100 : 0;
                return updated;
            })
        );
        setDirtyIds((prev) => ({ ...prev, [id]: true }));
    };

    const handleSave = () => {
        const changedRows = rows
            .filter((r) => dirtyIds[r.id])
            .map((r) => ({
                id: r.id,
                harga_pokok: r.harga_pokok,
                harga_jual_default: r.harga_jual_default,
                margin_persen: r.margin_persen,
            }));

        if (changedRows.length === 0) return;

        setSaving(true);
        router.put(
            '/master/datasheet',
            { rows: changedRows },
            { onFinish: () => setSaving(false) }
        );
    };

    const exportUrl = `/master/datasheet/export?q1=${encodeURIComponent(q1)}&q2=${encodeURIComponent(q2)}&brand_id=${encodeURIComponent(brandId)}&price_mode=${encodeURIComponent(priceMode)}&sort=${encodeURIComponent(sort)}&dir=${encodeURIComponent(dir)}`;

    return (
        <RibbonLayout
            title="Datasheet Harga Jual Item - i P o s 4.0.9.0"
            activeWorkspaceTab="Datasheet Harga Jual Item"
            initialRibbon="master"
            shortcutHints="[F11] : Simpan, [F12] : Batal, [CTRL+END] : Keluar"
        >
            <Head title="Datasheet Harga Jual Item" />

            <div className="flex flex-1 flex-col overflow-hidden bg-white">
                {flash?.success && (
                    <div className="border-b border-[#bbf7d0] bg-[#f0fdf4] px-3 py-1 text-[11px] text-[#166534]">
                        {flash.success}
                    </div>
                )}

                {/* Filter Bar matching 11 - Datasheet Harga Jual Item.png */}
                <div className="border-b border-[#cbd5e1] bg-[#f8fafc] px-3 py-2 text-[11.5px]">
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="w-24 font-medium text-[#334155]">Kata Kunci 1 :</label>
                        <input
                            type="text"
                            value={q1}
                            onChange={(e) => setQ1(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                            placeholder="Kode, barcode, atau nama item..."
                            className="win-input h-6 flex-1 min-w-[240px]"
                        />
                    </div>

                    <div className="mt-1.5 flex flex-wrap items-center gap-3">
                        <div className="flex items-center gap-2">
                            <label className="w-24 font-medium text-[#334155]">Kata Kunci 2 :</label>
                            <input
                                type="text"
                                value={q2}
                                onChange={(e) => setQ2(e.target.value)}
                                onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                                placeholder="Jenis / Satuan / Rak"
                                className="win-input h-6 w-44"
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            <label className="font-medium text-[#334155]">Merek :</label>
                            <select
                                value={brandId}
                                onChange={(e) => {
                                    setBrandId(e.target.value);
                                    applyFilters({ brand_id: e.target.value });
                                }}
                                className="win-input h-6 w-40"
                            >
                                <option value="all">Semua</option>
                                {brands.map((b) => (
                                    <option key={b.id} value={b.id}>
                                        {b.kode} - {b.nama}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>

                    <div className="mt-1.5 flex flex-wrap items-center gap-4">
                        <div className="flex items-center gap-2">
                            <span className="w-24 font-medium text-[#334155]">Tipe Harga Jual :</span>
                            <div className="flex flex-wrap items-center gap-3">
                                {PRICE_TYPE_FILTERS.map((opt) => (
                                    <label key={opt.value} className="flex cursor-pointer items-center gap-1">
                                        <input
                                            type="radio"
                                            name="ds_price_mode"
                                            checked={priceMode === opt.value}
                                            onChange={() => {
                                                setPriceMode(opt.value);
                                                applyFilters({ price_mode: opt.value });
                                            }}
                                        />
                                        <span>{opt.label}</span>
                                    </label>
                                ))}
                            </div>
                        </div>
                    </div>

                    <div className="mt-1.5 flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <label className="w-24 font-medium text-[#334155]">Urut berdasar :</label>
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
                                <option value="harga_pokok">Harga Pokok</option>
                                <option value="harga_jual_default">Harga Jual</option>
                            </select>
                            <button
                                type="button"
                                onClick={() => {
                                    const nextDir = dir === 'asc' ? 'desc' : 'asc';
                                    setDir(nextDir);
                                    applyFilters({ dir: nextDir });
                                }}
                                className="win-btn h-6 px-2 text-[11px]"
                            >
                                {dir === 'asc' ? '▲' : '▼'}
                            </button>
                            <button type="button" onClick={() => applyFilters()} className="win-btn h-6 px-2.5">
                                <img src={BITMAPS.cari} alt="Cari" className="h-3.5 w-3.5" />
                            </button>
                            <button
                                type="button"
                                onClick={() => router.get('/master/datasheet')}
                                className="win-btn h-6 px-2.5"
                            >
                                <img src={BITMAPS.refresh} alt="Refresh" className="h-3.5 w-3.5" />
                            </button>
                            {(auth?.user?.user_group?.is_super_admin || auth?.permissions?.['pengaturan.import']?.view) && (
                                <button type="button" onClick={() => router.get('/pengaturan/import/item')} className="win-btn h-6 px-2.5 text-[11px]">
                                    Import Excel
                                </button>
                            )}
                        </div>

                        <div className="text-[11px] font-medium text-[#475569]">
                            {rows.length === 0 ? 'Tidak ada data yang ditemukan.' : `${rows.length} item`}
                        </div>
                    </div>
                </div>

                {/* Inline Editable Datasheet Grid */}
                <div className="flex-1 overflow-auto p-2">
                    <table className="w-full border-collapse border border-[#cbd5e1] text-[11.5px]">
                        <thead className="win-table-header sticky top-0">
                            <tr>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-left">Kode Item</th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-left">Barcode</th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-left">Nama Item</th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-left">Jenis</th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-left">Merek</th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-left">Rak</th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-left">Tipe Item</th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-right w-32">Harga Pokok</th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-right w-32">Harga Jual</th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-right w-20">Margin %</th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-left">Satuan</th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-left">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} className={dirtyIds[r.id] ? 'bg-[#fef9c3]' : 'hover:bg-[#f8fafc]'}>
                                    <td className="border border-[#e2e8f0] px-2 py-1 font-mono">{r.kode}</td>
                                    <td className="border border-[#e2e8f0] px-2 py-1 font-mono">{r.barcode || '-'}</td>
                                    <td className="border border-[#e2e8f0] px-2 py-1">{r.nama}</td>
                                    <td className="border border-[#e2e8f0] px-2 py-1">{r.item_type?.kode || '-'}</td>
                                    <td className="border border-[#e2e8f0] px-2 py-1">{r.brand?.kode || '-'}</td>
                                    <td className="border border-[#e2e8f0] px-2 py-1">{r.rak || '-'}</td>
                                    <td className="border border-[#e2e8f0] px-2 py-1 uppercase">{r.tipe}</td>
                                    <td className="border border-[#e2e8f0] p-1">
                                        <input
                                            type="number"
                                            step="0.01"
                                            disabled={!canEdit}
                                            value={r.harga_pokok}
                                            onChange={(e) => updateRowValue(r.id, 'harga_pokok', e.target.value)}
                                            className="win-input h-6 w-full text-right tabular-nums"
                                        />
                                    </td>
                                    <td className="border border-[#e2e8f0] p-1">
                                        <input
                                            type="number"
                                            step="0.01"
                                            disabled={!canEdit}
                                            value={r.harga_jual_default}
                                            onChange={(e) => updateRowValue(r.id, 'harga_jual_default', e.target.value)}
                                            className="win-input h-6 w-full text-right font-semibold tabular-nums"
                                        />
                                    </td>
                                    <td className="border border-[#e2e8f0] px-2 py-1 text-right tabular-nums">
                                        {Number(r.margin_persen || 0).toFixed(2)}%
                                    </td>
                                    <td className="border border-[#e2e8f0] px-2 py-1">{r.base_unit?.kode || '-'}</td>
                                    <td className="border border-[#e2e8f0] px-2 py-1">{r.keterangan || ''}</td>
                                </tr>
                            ))}
                            {rows.length === 0 && (
                                <tr>
                                    <td colSpan={12} className="p-4 text-center text-[#64748b]">
                                        Tidak ada data item.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <ActionToolbar
                    leftActions={[
                        {
                            key: 'save',
                            label: saving ? 'Menyimpan...' : 'Simpan',
                            icon: BITMAPS.simpan,
                            disabled: !canEdit || saving || Object.keys(dirtyIds).length === 0,
                            onClick: handleSave,
                        },
                        {
                            key: 'cancel',
                            label: 'Batal',
                            icon: BITMAPS.refresh,
                            disabled: Object.keys(dirtyIds).length === 0,
                            onClick: () => applyFilters(),
                        },
                        {
                            key: 'export',
                            label: 'Export Excel',
                            icon: BITMAPS.datasheet,
                            onClick: () => {
                                window.location.href = exportUrl;
                            },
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
        </RibbonLayout>
    );
}
