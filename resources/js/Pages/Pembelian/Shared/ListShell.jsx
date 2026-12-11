import React, { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout from '@/Components/Desktop/RibbonLayout';

/**
 * Kerangka halaman Daftar (Kata Kunci / Dept-Gudang / Tampilkan N hari / Urut berdasarkan).
 * CATATAN: ActionToolbar & DataTable belum saya terima; ganti <table> & tombol di bawah
 * dengan komponen tersebut bila props-nya berbeda (lihat README).
 */
export default function ListShell({
    title, tab, base, rows, filters = {}, columns, warehouses = null, sortOptions = [],
    canEdit = () => true, canDelete = () => true, onAdd = null, printable = true, hint = '',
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

    const btn = 'rounded border border-[#b6c4d4] bg-gradient-to-b from-white to-[#e6edf5] px-3 py-1 text-[12px] hover:bg-[#fff8dc] disabled:opacity-40';

    return (
        <RibbonLayout title={`${title} - i P o s 4.0`} initialRibbon="pembelian" activeWorkspaceTab={tab}
            shortcutHints="[F9] : Baru, [F11] : Edit, [F12] : Hapus, [F5] : Kata Kunci, [CTRL+END] : Keluar">
            <div className="flex flex-1 flex-col overflow-hidden bg-[#f4f7fb] p-2">
                <div className="space-y-1.5 pb-2">
                    <div className="flex items-center gap-2">
                        <label className="w-24 text-right">Kata Kunci :</label>
                        <input id="kata-kunci" autoFocus value={f.q || ''} onChange={(e) => set('q', e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && apply()} className="h-6 flex-1 border border-[#9fb3c8] px-1" />
                        <button className={btn} onClick={() => apply()}>Cari</button>
                        <button className={btn} onClick={() => { const n = { q: '', hari: 7, gudang: '' }; setF({ ...f, ...n }); apply(n); }}>Refresh</button>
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
                    </div>
                    <div className="flex items-center gap-2">
                        <span className="w-24 text-right">Urut berdasar :</span>
                        <select value={f.urut} onChange={(e) => { set('urut', e.target.value); apply({ ...f, urut: e.target.value }); }} className="h-6 w-40 border border-[#9fb3c8]">
                            {sortOptions.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                        </select>
                        <button className={btn} onClick={() => { set('arah', 'asc'); apply({ ...f, arah: 'asc' }); }}>▲</button>
                        <button className={btn} onClick={() => { set('arah', 'desc'); apply({ ...f, arah: 'desc' }); }}>▼</button>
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

                <div className="flex items-center gap-2 pt-2">
                    {rows.links && (
                        <span className="text-[11px]">
                            <button disabled={!rows.prev_page_url} className={btn} onClick={() => router.visit(rows.prev_page_url)}>◀</button>{' '}
                            {rows.current_page}/{rows.last_page}{' '}
                            <button disabled={!rows.next_page_url} className={btn} onClick={() => router.visit(rows.next_page_url)}>▶</button>
                        </span>
                    )}
                    <button className={btn} onClick={add}>＋ Tambah</button>
                    <button className={btn} disabled={!sel || !canEdit(sel)} onClick={edit}>✎ Edit</button>
                    <button className={btn} disabled={!sel || !canDelete(sel)} onClick={del}>− Hapus</button>
                    {printable && <button className={btn} disabled={!sel} onClick={print}>Cetak</button>}
                    {hint}
                    <button className={`${btn} ml-auto`} onClick={() => router.visit('/')}>Tutup</button>
                </div>
            </div>
        </RibbonLayout>
    );
}
