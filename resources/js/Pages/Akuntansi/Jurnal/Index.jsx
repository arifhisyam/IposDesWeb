import React, { useEffect, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import { BITMAPS } from '@/Components/Desktop/AssetMap';
import { FooterButton, inputCls } from '@/Components/Desktop/InventoryShell';
import { fmt } from '@/Components/Desktop/InvDetailGrid';

const TAB = 'Daftar Jurnal';
const BASE = '/akuntansi/jurnal';
const SHORTCUTS = '[F9] : Baru, [F11] : Edit, [F12] : Hapus, [F5] : Periode Jurnal, [F6] : Grid, [CTRL+END] : Keluar';

/**
 * Daftar Jurnal (Akutansi/13): semua jurnal manual dan otomatis, filter Periode, Kata Kunci dan
 * Sumber. Kolom: Kode Acc, Nama Acc, Keterangan, Debet, Kredit. Hanya jurnal manual yang bisa diubah/dihapus.
 */
export default function Index({ rows, filters, sources, can }) {
    const { errors = {}, flash = {} } = usePage().props;
    const err = Object.values(errors)[0];
    const [f, setF] = useState(filters);
    const [selected, setSelected] = useState(null);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const gridRef = useRef(null);
    const dariRef = useRef(null);
    const data = rows?.data ?? [];
    const sel = data.find((j) => j.id === selected) || null;

    const apply = (next = f) => router.get(BASE, next, { preserveState: true, replace: true });
    const change = (patch, run = true) => {
        const next = { ...f, ...patch };
        setF(next);
        if (run) apply(next);
    };
    const add = () => can.create && router.visit(`${BASE}/baru`);
    const edit = () => sel?.manual && can.edit && router.visit(`${BASE}/${sel.id}/edit`);
    const remove = () => sel?.manual && can.delete && setConfirmDelete(true);

    useEffect(() => {
        const onKey = (e) => {
            if (e.key === 'F9') { e.preventDefault(); add(); }
            else if (e.key === 'F11') { e.preventDefault(); edit(); }
            else if (e.key === 'F12') { e.preventDefault(); remove(); }
            else if (e.key === 'F5') { e.preventDefault(); dariRef.current?.focus(); }
            else if (e.key === 'F6') { e.preventDefault(); gridRef.current?.focus(); }
            else if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(TAB); }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    const th = 'border-r border-b border-[#cbd5e1] px-2 py-[3px] text-center font-normal text-[#1e293b]';
    const td = 'border-r border-b border-[#eef2f6] px-2 py-[2px]';

    return (
        <RibbonLayout title="Daftar Jurnal - i P o s 4.0.9.0" initialRibbon="akuntansi" activeWorkspaceTab={TAB} shortcutHints={SHORTCUTS}>
            <Head title={TAB} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px]">
                <div className="space-y-[5px] px-2 pb-2 pt-3">
                    <div className="flex items-center gap-2">
                        <label className="w-[60px] text-right">Periode :</label>
                        <input ref={dariRef} type="date" value={f.dari} onChange={(e) => change({ dari: e.target.value })} className={`${inputCls} w-[140px]`} />
                        <span>s/d</span>
                        <input type="date" value={f.sampai} onChange={(e) => change({ sampai: e.target.value })} className={`${inputCls} w-[140px]`} />
                        <label className="ml-4">Sumber :</label>
                        <select value={f.sumber} onChange={(e) => change({ sumber: e.target.value })} className={`${inputCls} w-[180px]`}>
                            <option value="">(Semua)</option>
                            <option value="manual">Manual (Jurnal Umum)</option>
                            <option value="otomatis">Otomatis (semua modul)</option>
                            {sources.filter((s) => s !== 'manual').map((s) => <option key={s} value={s}>{s}</option>)}
                        </select>
                    </div>
                    <div className="flex items-center gap-2">
                        <label className="w-[60px] text-right">Kata Kunci :</label>
                        <input value={f.q || ''} onChange={(e) => change({ q: e.target.value }, false)} onKeyDown={(e) => e.key === 'Enter' && apply()} className={`${inputCls} flex-1`} />
                        <button type="button" title="Cari" onClick={() => apply()} className="win-btn flex h-[26px] w-[52px] items-center justify-center rounded-[2px]"><img src={BITMAPS.cari} alt="Cari" className="h-4 w-4 object-contain" /></button>
                        <button type="button" title="Segarkan" onClick={() => { const n = { ...f, q: '', sumber: '' }; setF(n); apply(n); }} className="win-btn mr-2 flex h-[26px] w-[52px] items-center justify-center rounded-[2px]"><img src={BITMAPS.kembali} alt="Segarkan" className="h-4 w-4 object-contain" /></button>
                    </div>
                    {(err || flash.success) && <div className={`pl-[68px] font-semibold ${err ? 'text-[#b91c1c]' : 'text-[#166534]'}`}>{String(err || flash.success)}</div>}
                </div>

                <div ref={gridRef} tabIndex={0} className="mx-px flex-1 overflow-auto border border-[#9fb3c8] bg-white outline-none">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 z-10">
                            <tr className="win-table-header">
                                <th className="w-[20px] border-r border-b border-[#cbd5e1]" />
                                <th className={th} style={{ width: 110 }}>Kode Acc</th>
                                <th className={th} style={{ width: 220 }}>Nama Acc</th>
                                <th className={th}>Keterangan</th>
                                <th className={th} style={{ width: 130 }}>Debet</th>
                                <th className={th} style={{ width: 130 }}>Kredit</th>
                            </tr>
                        </thead>
                        <tbody>
                            {data.length === 0 && (
                                <tr><td colSpan={6} className="py-6 text-center font-bold text-[#111827]">Tidak ada data yang ditemukan.</td></tr>
                            )}
                            {data.map((j) => {
                                const isSel = j.id === selected;

                                return (
                                    <React.Fragment key={j.id}>
                                        <tr onClick={() => setSelected(j.id)} onDoubleClick={() => j.manual && can.edit && router.visit(`${BASE}/${j.id}/edit`)}
                                            className={`cursor-default font-semibold ${isSel ? 'bg-[#cce4ff]' : 'bg-[#eef3f9] hover:bg-[#e2ecf8]'}`}>
                                            <td className="border-r border-b border-[#d8e1ec] text-center text-[9px] text-[#475569]">{isSel ? '▶' : ''}</td>
                                            <td colSpan={3} className="border-b border-[#d8e1ec] px-2 py-[3px]">
                                                {j.no_transaksi} &nbsp; {j.tanggal} &nbsp;
                                                <span className={`rounded px-1 text-[10.5px] font-normal ${j.manual ? 'bg-[#dcfce7] text-[#166534]' : 'bg-[#e2e8f0] text-[#334155]'}`}>{j.manual ? 'MANUAL' : j.jenis}</span>
                                                {j.keterangan ? <span className="ml-2 font-normal text-[#475569]">{j.keterangan}</span> : null}
                                            </td>
                                            <td className="border-b border-[#d8e1ec] px-2 text-right">{fmt(j.total)}</td>
                                            <td className="border-b border-[#d8e1ec] px-2 text-right">{fmt(j.total)}</td>
                                        </tr>
                                        {j.lines.map((l, i) => (
                                            <tr key={i} onClick={() => setSelected(j.id)} className={`cursor-default ${isSel ? 'bg-[#e6f0fd]' : ''}`}>
                                                <td className={td} />
                                                <td className={td}>{l.kode}</td>
                                                <td className={td}>{l.nama}</td>
                                                <td className={td}>{l.keterangan}</td>
                                                <td className={`${td} text-right`}>{l.debit ? fmt(l.debit) : ''}</td>
                                                <td className={`${td} text-right`}>{l.kredit ? fmt(l.kredit) : ''}</td>
                                            </tr>
                                        ))}
                                    </React.Fragment>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                <div className="flex items-center gap-1.5 px-2 py-2">
                    <button type="button" title="Halaman sebelumnya" disabled={!rows?.prev_page_url} onClick={() => router.visit(rows.prev_page_url)} className="win-btn flex h-[28px] w-[38px] items-center justify-center rounded-[2px]"><img src={BITMAPS.navPrev} alt="" className="h-4 w-4 object-contain" /></button>
                    <span className="w-[56px] text-center text-[#334155]">{data.length ? `${rows.current_page}/${rows.last_page}` : '-'}</span>
                    <button type="button" title="Halaman berikutnya" disabled={!rows?.next_page_url} onClick={() => router.visit(rows.next_page_url)} className="win-btn flex h-[28px] w-[38px] items-center justify-center rounded-[2px]"><img src={BITMAPS.navNext} alt="" className="h-4 w-4 object-contain" /></button>
                    <div className="ml-4 flex items-center gap-1.5">
                        <FooterButton icon={BITMAPS.tambah} label="Tambah" onClick={add} disabled={!can.create} title="Tambah (F9)" />
                        <FooterButton icon={BITMAPS.edit} label="Edit" onClick={edit} disabled={!sel?.manual || !can.edit} title={sel && !sel.manual ? 'Jurnal otomatis diubah lewat dokumen sumbernya' : 'Edit (F11)'} />
                        <FooterButton icon={BITMAPS.hapus} label="Hapus" onClick={remove} disabled={!sel?.manual || !can.delete} title="Hapus (F12)" />
                    </div>
                    <div className="ml-auto"><FooterButton icon={BITMAPS.tutup} label="Tutup" onClick={() => closeWorkspaceTab(TAB)} title="Tutup (Ctrl+End)" /></div>
                </div>
            </div>
            <DesktopConfirm open={confirmDelete} message={`Apakah jurnal ${sel?.no_transaksi ?? ''} akan dihapus ?`}
                onYes={() => { setConfirmDelete(false); if (sel) router.delete(`${BASE}/${sel.id}`, { preserveScroll: true }); }}
                onNo={() => setConfirmDelete(false)} />
        </RibbonLayout>
    );
}
