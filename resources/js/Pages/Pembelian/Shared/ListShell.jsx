import React, { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

/**
 * Kerangka halaman Daftar (Kata Kunci / Dept-Gudang / Tampilkan N hari / Urut berdasarkan)
 * dengan tombol ber-ikon seperti iPos 4.0.
 */
const IconBtn = ({ icon, label, title, onClick, disabled, active, className = '' }) => (
    <button type="button" title={title || label} onClick={onClick} disabled={disabled}
        className={`win-btn flex h-[28px] items-center justify-center gap-1.5 rounded-[2px] ${label ? 'min-w-[96px] px-3' : 'w-[36px]'} disabled:opacity-40 ${active ? 'border-[#5b9bd5] bg-[#cde4f7]' : ''} ${className}`}>
        <img src={icon} alt="" className="h-4 w-4 object-contain" />{label && <span>{label}</span>}
    </button>
);
export default function ListShell({
    title, tab, base, ribbon = "pembelian", rows, filters = {}, columns, warehouses = null, sortOptions = [],
    canEdit = () => true, canDelete = () => true, onAdd = null, printable = true, hint = '', extraActions = null, extraFilters = null,
}) {
    const { flash, errors } = usePage().props;
    const [f, setF] = useState({ q: '', hari: 7, gudang: '', urut: sortOptions[0]?.value || 'tanggal', arah: 'desc', ...filters });
    const [sel, setSel] = useState(null);
    const data = rows.data ?? rows;

    const apply = (next = f) => router.get(base, next, { preserveState: true, replace: true });
    const set = (k, v) => setF((p) => ({ ...p, [k]: v }));
    const add = () => (onAdd ? onAdd() : router.visit(`${base}/baru`));
    const edit = () => sel && router.visit(`${base}/${sel.id}/edit`);
    const del = () => sel && confirm(`Hapus/batalkan ${sel.no_transaksi}?`) && router.delete(`${base}/${sel.id}`, { preserveScroll: true });
    const print = () => sel && window.open(`${base}/${sel.id}/cetak`, '_blank');

    useEffect(() => {
        const h = (e) => {
            if (e.key === 'F9') { e.preventDefault(); add(); }
            if (e.key === 'F11') { e.preventDefault(); edit(); }
            if (e.key === 'F12') { e.preventDefault(); del(); }
            if (e.key === 'F5') { e.preventDefault(); document.getElementById('kata-kunci')?.focus(); }
        };
        window.addEventListener('keydown', h);
        return () => window.removeEventListener('keydown', h);
    });


    return (
        <RibbonLayout title={`${title} - i P o s 4.0.9.0`} initialRibbon={ribbon} activeWorkspaceTab={tab}
            shortcutHints="[F9] : Baru, [F11] : Edit, [F12] : Hapus, [F5] : Kata Kunci, [CTRL+END] : Keluar">
            <div className="flex flex-1 flex-col overflow-hidden bg-[#f4f7fb] p-2">
                <div className="space-y-1.5 pb-2">
                    <div className="flex items-center gap-2">
                        <label className="w-24 text-right">Kata Kunci :</label>
                        <input id="kata-kunci" autoFocus value={f.q || ''} onChange={(e) => set('q', e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && apply()} className="h-6 flex-1 border border-[#9fb3c8] px-1" />
                        <IconBtn icon={BITMAPS.cari} title="Cari (F5)" onClick={() => apply()} className="w-[52px]" />
                        <IconBtn icon={BITMAPS.refresh} title="Segarkan" onClick={() => { const n = { q: '', hari: 7, gudang: '' }; setF({ ...f, ...n }); apply(n); }} className="w-[52px]" />
                    </div>
                    <div className="flex items-center gap-4">
                        {warehouses && (
                            <label className="flex items-center gap-2"><span className="w-24 text-right">Dept./Gudang :</span>
                                <select value={f.gudang || ''} onChange={(e) => { set('gudang', e.target.value); apply({ ...f, gudang: e.target.value }); }} className="h-6 w-40 border border-[#9fb3c8]">
                                    <option value="">Semua</option>
                                    {warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode}</option>)}
                                </select></label>
                        )}
                        <label className="flex items-center gap-1">Tampilkan Data selama :
                            <input type="number" min="0" value={f.hari} onChange={(e) => set('hari', e.target.value)} onBlur={() => apply()} className="h-6 w-14 border border-[#9fb3c8] px-1" /> hari terakhir</label>
                        {extraFilters && extraFilters(f, (k, v) => { const n = { ...f, [k]: v }; setF(n); apply(n); })}
                    </div>
                    <div className="flex items-center gap-2">
                        <span className="w-24 text-right">Urut berdasar :</span>
                        <select value={f.urut} onChange={(e) => { set('urut', e.target.value); apply({ ...f, urut: e.target.value }); }} className="h-6 w-40 border border-[#9fb3c8]">
                            {sortOptions.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                        </select>
                        <IconBtn icon={BITMAPS.sortAsc} title="Urut naik" active={f.arah === 'asc'} onClick={() => { set('arah', 'asc'); apply({ ...f, arah: 'asc' }); }} />
                        <IconBtn icon={BITMAPS.sortDesc} title="Urut turun" active={f.arah === 'desc'} onClick={() => { set('arah', 'desc'); apply({ ...f, arah: 'desc' }); }} />
                        {!data.length && <span className="ml-auto font-semibold">Tidak ada data yang ditemukan.</span>}
                    </div>
                    {(flash?.success || errors?.status || errors?.purchase) && (
                        <div className="border border-[#9fb3c8] bg-white px-2 py-1 text-[12px]">{flash?.success || errors.status || errors.purchase}</div>
                    )}
                </div>

                <div className="flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 bg-gradient-to-b from-white to-[#dfe8f2]">
                            <tr>{columns.map((c) => <th key={c.key} className="border border-[#c4d0de] px-2 py-1 font-normal">{c.label}</th>)}</tr>
                        </thead>
                        <tbody>
                            {data.map((r) => (
                                <tr key={r.id} onClick={() => setSel(r)} onDoubleClick={() => canEdit(r) && router.visit(`${base}/${r.id}/edit`)}
                                    className={`cursor-default ${sel?.id === r.id ? 'bg-[#cfe3fb]' : 'hover:bg-[#f2f7fd]'}`}>
                                    {columns.map((c) => (
                                        <td key={c.key} className={`border-b border-[#e5ebf2] px-2 py-0.5 ${c.right ? 'text-right' : ''}`}>
                                            {c.render ? c.render(r) : r[c.key]}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <div className="flex items-center gap-2 border-t border-[#c4ceda] pt-2">
                    <IconBtn icon={BITMAPS.navPrev} title="Halaman sebelumnya" disabled={!rows.prev_page_url} onClick={() => router.visit(rows.prev_page_url)} />
                    <span className="w-14 text-center text-[11px]">{rows.links ? `${rows.current_page}/${rows.last_page}` : '-'}</span>
                    <IconBtn icon={BITMAPS.navNext} title="Halaman berikutnya" disabled={!rows.next_page_url} onClick={() => router.visit(rows.next_page_url)} />
                    <IconBtn icon={BITMAPS.tambah} label="Tambah" title="Tambah (F9)" onClick={add} className="ml-3" />
                    <IconBtn icon={BITMAPS.edit} label="Edit" title="Edit (F11)" disabled={!sel || !canEdit(sel)} onClick={edit} />
                    <IconBtn icon={BITMAPS.hapus} label="Hapus" title="Hapus (F12)" disabled={!sel || !canDelete(sel)} onClick={del} />
                    {printable && <IconBtn icon={BITMAPS.cetak} label="Cetak" disabled={!sel} onClick={print} />}
                    {extraActions && extraActions(sel, IconBtn)}
                    {hint}
                    <IconBtn icon={BITMAPS.tutup} label="Tutup" title="Tutup (Ctrl+End)" onClick={() => router.visit('/')} className="ml-auto" />
                </div>
            </div>
        </RibbonLayout>
    );
}
