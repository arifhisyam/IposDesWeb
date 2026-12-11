import React, { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from './RibbonLayout';
import { BITMAPS } from './AssetMap';
import DesktopConfirm from './DesktopConfirm';

export const INV_SHORTCUTS = '[F9] : Baru, [F11] : Edit, [F12] : Hapus, [F5] : Kata Kunci, [F6] : Grid, [CTRL+END] : Keluar';

export const inputCls =
    'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';

/** Tombol bergaya Windows dengan ikon di kiri (lebar tetap seperti iPos desktop). */
export function FooterButton({ icon, label, onClick, disabled = false, width = 104, title }) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            title={title || label}
            style={{ width }}
            className="win-btn flex h-[28px] items-center justify-center gap-2 rounded-[2px] text-[12px] text-[#1f2937]"
        >
            {icon && <img src={icon} alt="" className="h-4 w-4 shrink-0 object-contain" />}
            <span>{label}</span>
        </button>
    );
}

function NavButton({ icon, onClick, disabled, title }) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            title={title}
            className="win-btn flex h-[28px] w-[38px] items-center justify-center rounded-[2px]"
        >
            <img src={icon} alt="" className="h-4 w-4 object-contain" />
        </button>
    );
}

/**
 * Halaman daftar persediaan (Item Masuk / Item Keluar / Transfer) sesuai tampilan iPos desktop:
 * Kata Kunci, Dept./Gudang, Tampilkan Data selama N hari, Urut berdasar, grid, tombol bawah.
 */
export function InvListPage({ title, tab, base, rows, filters, warehouses = [], columns = [], can = {}, ribbon = 'persediaan', showWarehouse = true }) {
    const data = rows?.data ?? [];
    const [f, setF] = useState({ q: '', gudang: '', hari: 7, urut: 'tanggal', arah: 'desc', ...filters });
    const [selected, setSelected] = useState(null);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const keywordRef = useRef(null);
    const gridRef = useRef(null);

    const apply = (next) => {
        router.get(base, next, { preserveState: true, replace: true });
    };
    const change = (patch, run = true) => {
        const next = { ...f, ...patch };
        setF(next);
        if (run) {
            apply(next);
        }
    };

    const selectedRow = data.find((r) => r.id === selected) || null;

    const add = () => can.create !== false && router.visit(`${base}/baru`);
    const edit = () => selectedRow && router.visit(`${base}/${selectedRow.id}/edit`);
    const remove = () => {
        if (!selectedRow || !can.delete) {
            return;
        }
        setConfirmDelete(true);
    };
    const doRemove = () => {
        setConfirmDelete(false);
        if (!selectedRow) {
            return;
        }
        router.delete(`${base}/${selectedRow.id}`, {
            preserveScroll: true,
            onError: (errors) => window.alert(Object.values(errors)[0] || 'Gagal menghapus data.'),
        });
    };
    const refresh = () => {
        const next = { q: '', ...(showWarehouse ? { gudang: filters?.gudang ?? '' } : {}), hari: 7, urut: 'tanggal', arah: 'desc' };
        setF(next);
        apply(next);
    };

    useEffect(() => {
        const onKey = (e) => {
            if (e.key === 'F9') { e.preventDefault(); add(); }
            else if (e.key === 'F11') { e.preventDefault(); edit(); }
            else if (e.key === 'F12') { e.preventDefault(); remove(); }
            else if (e.key === 'F5') { e.preventDefault(); keywordRef.current?.focus(); }
            else if (e.key === 'F6') { e.preventDefault(); gridRef.current?.focus(); }
            else if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(tab); }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    const dayOptions = Array.from(new Set([1, 3, 7, 14, 30, 60, 90, 180, 365, Number(f.hari) || 7])).sort((a, b) => a - b);
    const pageIndicator = data.length ? `${rows.current_page}/${rows.last_page}` : '-';

    return (
        <RibbonLayout
            title={`${title} - i P o s 4.0.9.0`}
            initialRibbon={ribbon}
            activeWorkspaceTab={tab}
            shortcutHints={INV_SHORTCUTS}
        >
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0]">
                {/* Filter */}
                <div className="space-y-[5px] px-2 pb-2 pt-3">
                    <div className="flex items-center gap-2">
                        <label className="w-[92px] text-right">Kata Kunci :</label>
                        <input
                            ref={keywordRef}
                            autoFocus
                            value={f.q || ''}
                            onChange={(e) => change({ q: e.target.value }, false)}
                            onKeyDown={(e) => e.key === 'Enter' && apply(f)}
                            className={`${inputCls} flex-1`}
                        />
                        <button type="button" title="Cari (F5)" onClick={() => apply(f)} className="win-btn flex h-[26px] w-[52px] items-center justify-center rounded-[2px]">
                            <img src={BITMAPS.cari} alt="Cari" className="h-4 w-4 object-contain" />
                        </button>
                        <button type="button" title="Segarkan" onClick={refresh} className="win-btn mr-2 flex h-[26px] w-[52px] items-center justify-center rounded-[2px]">
                            <img src={BITMAPS.kembali} alt="Segarkan" className="h-4 w-4 object-contain" />
                        </button>
                    </div>

                    <div className="flex items-center gap-2">
                        {showWarehouse && (
                            <>
                                <label className="w-[92px] text-right">Dept. / Gudang :</label>
                                <select
                                    value={f.gudang ?? ''}
                                    onChange={(e) => change({ gudang: e.target.value })}
                                    className={`${inputCls} w-[188px]`}
                                >
                                    <option value="">(Semua)</option>
                                    {warehouses.map((w) => (
                                        <option key={w.id} value={w.id}>{w.kode}</option>
                                    ))}
                                </select>
                            </>
                        )}
                        <span className={showWarehouse ? 'ml-6' : 'ml-[100px]'}>Tampilkan Data selama :</span>
                        <select
                            value={f.hari}
                            onChange={(e) => change({ hari: Number(e.target.value) })}
                            className={`${inputCls} w-[56px]`}
                        >
                            {dayOptions.map((d) => (
                                <option key={d} value={d}>{d}</option>
                            ))}
                        </select>
                        <span>hari terakhir</span>
                    </div>

                    <div className="flex items-center gap-2">
                        <label className="w-[92px] text-right">Urut berdasar :</label>
                        <select
                            value={f.urut}
                            onChange={(e) => change({ urut: e.target.value })}
                            className={`${inputCls} w-[188px]`}
                        >
                            <option value="tanggal">Tanggal</option>
                            <option value="no_transaksi">No Transaksi</option>
                        </select>
                        {['asc', 'desc'].map((dir) => (
                            <button
                                key={dir}
                                type="button"
                                title={dir === 'asc' ? 'Urut naik' : 'Urut turun'}
                                onClick={() => change({ arah: dir })}
                                className={`win-btn flex h-[26px] w-[32px] items-center justify-center rounded-[2px] ${f.arah === dir ? 'border-[#5b9bd5] bg-[#cde4f7]' : ''}`}
                            >
                                <img src={dir === 'asc' ? BITMAPS.sortAsc : BITMAPS.sortDesc} alt={dir} className="h-4 w-4 object-contain" />
                            </button>
                        ))}
                        {data.length === 0 && (
                            <span className="ml-auto pr-3 text-[12px] font-bold text-[#111827]">Tidak ada data yang ditemukan.</span>
                        )}
                    </div>
                </div>

                {/* Grid */}
                <div ref={gridRef} tabIndex={0} className="mx-px flex-1 overflow-auto border border-[#9fb3c8] bg-white outline-none">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 z-10">
                            <tr className="win-table-header">
                                <th className="w-[20px] border-r border-b border-[#cbd5e1]" />
                                {columns.map((c) => (
                                    <th
                                        key={c.key}
                                        style={{ width: c.width }}
                                        className="border-r border-b border-[#cbd5e1] px-2 py-[3px] text-center font-normal text-[#1e293b]"
                                    >
                                        {c.label}
                                    </th>
                                ))}
                                <th className="border-b border-[#cbd5e1]" />
                            </tr>
                        </thead>
                        <tbody>
                            {data.map((r) => {
                                const isSel = r.id === selected;
                                return (
                                    <tr
                                        key={r.id}
                                        onClick={() => setSelected(r.id)}
                                        onDoubleClick={() => router.visit(`${base}/${r.id}/edit`)}
                                        className={`cursor-default ${isSel ? 'bg-[#cce4ff]' : 'hover:bg-[#eaf3ff]'}`}
                                    >
                                        <td className="border-r border-b border-[#eef2f6] text-center text-[9px] text-[#475569]">{isSel ? '▶' : ''}</td>
                                        {columns.map((c) => (
                                            <td key={c.key} className={`whitespace-nowrap border-r border-b border-[#eef2f6] px-2 py-[2px] ${c.align === 'right' ? 'text-right' : ''}`}>
                                                {r[c.key]}
                                            </td>
                                        ))}
                                        <td className="border-b border-[#eef2f6]" />
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {/* Tombol bawah */}
                <div className="flex items-center gap-1.5 px-2 py-2">
                    <NavButton icon={BITMAPS.navPrev} title="Halaman sebelumnya" disabled={!rows?.prev_page_url} onClick={() => router.visit(rows.prev_page_url)} />
                    <span className="w-[56px] text-center text-[12px] text-[#334155]">{pageIndicator}</span>
                    <NavButton icon={BITMAPS.navNext} title="Halaman berikutnya" disabled={!rows?.next_page_url} onClick={() => router.visit(rows.next_page_url)} />
                    <div className="ml-4 flex items-center gap-1.5">
                        <FooterButton icon={BITMAPS.tambah} label="Tambah" onClick={add} disabled={can.create === false} title="Tambah (F9)" />
                        <FooterButton icon={BITMAPS.edit} label="Edit" onClick={edit} disabled={!selectedRow || can.edit === false} title="Edit (F11)" />
                        <FooterButton icon={BITMAPS.hapus} label="Hapus" onClick={remove} disabled={!selectedRow || !can.delete} title="Hapus (F12)" />
                    </div>
                    <div className="ml-auto">
                        <FooterButton icon={BITMAPS.tutup} label="Tutup" onClick={() => closeWorkspaceTab(tab)} title="Tutup (Ctrl+End)" />
                    </div>
                </div>
            </div>
            <DesktopConfirm
                open={confirmDelete}
                message={`Apakah data ${selectedRow?.no_transaksi ?? ''} akan dihapus ?`}
                onYes={doRemove}
                onNo={() => setConfirmDelete(false)}
            />
        </RibbonLayout>
    );
}
