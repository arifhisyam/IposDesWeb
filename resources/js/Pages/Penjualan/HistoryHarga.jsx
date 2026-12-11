import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import RibbonLayout from '../../Components/Desktop/RibbonLayout';
import { BITMAPS } from '../../Components/Desktop/AssetMap';
import { num, rp, tgl } from '../Pembelian/Shared/money';

const inp = 'h-6 border border-[#9fb3c8] bg-white px-1 text-[12px]';
const iconBtn = 'win-btn flex h-[26px] w-[32px] items-center justify-center rounded-[2px]';

/** Tombol cari item (kode) dengan popup hasil dari lookup penjualan. */
function ItemPicker({ value, onChange }) {
    const [res, setRes] = useState(null);
    const search = async () => {
        const r = await fetch(`/penjualan/lookup/item?q=${encodeURIComponent(value || '')}`, { headers: { Accept: 'application/json' } });
        setRes(r.ok ? await r.json() : []);
    };
    return (
        <span className="relative flex items-center gap-1">
            <input value={value} onChange={(e) => onChange(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && (e.preventDefault(), search())} className={`${inp} w-40`} />
            <button type="button" onClick={search} className={iconBtn} title="Cari item"><img src={BITMAPS.cari} alt="" className="h-4 w-4" /></button>
            {res && (
                <div className="absolute left-0 top-7 z-30 max-h-60 w-80 overflow-auto border border-[#6a90b8] bg-white text-[11.5px] shadow-lg">
                    <div className="flex justify-between bg-[#dce6f2] px-2 py-0.5 font-semibold"><span>Pilih Item</span><button type="button" onClick={() => setRes(null)}>×</button></div>
                    {res.length === 0 && <div className="p-2 text-[#94a3b8]">Tidak ditemukan.</div>}
                    {res.map((it) => <div key={it.id} onClick={() => { onChange(it.kode); setRes(null); }} className="cursor-pointer px-2 py-0.5 hover:bg-[#cfe3fb]">{it.kode} — {it.nama}</div>)}
                </div>
            )}
        </span>
    );
}

function SortRow({ n, f, set, options }) {
    return (
        <div className="flex items-center gap-1.5">
            <span className="w-14 text-right">Urut {n} :</span>
            <select value={f[`urut${n}`]} onChange={(e) => set(`urut${n}`, e.target.value)} className={`${inp} w-36`}>
                {options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
            </select>
            <button type="button" onClick={() => set(`arah${n}`, 'asc')} className={`${iconBtn} ${f[`arah${n}`] === 'asc' ? 'border-[#5b9bd5] bg-[#cde4f7]' : ''}`} title="Urut naik"><img src={BITMAPS.sortAsc} alt="" className="h-4 w-4" /></button>
            <button type="button" onClick={() => set(`arah${n}`, 'desc')} className={`${iconBtn} ${f[`arah${n}`] === 'desc' ? 'border-[#5b9bd5] bg-[#cde4f7]' : ''}`} title="Urut turun"><img src={BITMAPS.sortDesc} alt="" className="h-4 w-4" /></button>
        </div>
    );
}

export default function HistoryHargaJual({ rows = [], filters = {}, customers = [], salespeople = [], sortOptions = [] }) {
    const [f, setF] = useState(filters);
    const set = (k, v) => setF((p) => ({ ...p, [k]: v }));
    const proses = (e) => {
        e?.preventDefault();
        router.get('/penjualan/history-harga', { ...f, proses: 1 }, { preserveState: true, replace: true });
    };

    const cols = ['Pelanggan', 'No Transaksi', 'Tanggal', 'Kode Item', 'Nama Item', 'Satuan', 'Qty', 'Harga', 'Potongan', 'Sales 1', 'Sales 2', 'Sales 3', 'Sales 4'];

    return (
        <RibbonLayout title="History Harga Jual" activeWorkspaceTab="History Harga Jual" initialRibbon="penjualan">
            <div className="flex flex-1 flex-col overflow-hidden bg-[#eef3f8] p-2 text-[12px]">
                <form onSubmit={proses} className="flex flex-wrap gap-x-8 gap-y-1.5 pb-2">
                    <div className="space-y-1.5">
                        <div className="flex items-center gap-2"><span className="w-24 text-right">Dari Item :</span><ItemPicker value={f.item_dari || ''} onChange={(v) => set('item_dari', v)} /><span className="w-6 text-center">s/d</span><ItemPicker value={f.item_sampai || ''} onChange={(v) => set('item_sampai', v)} /></div>
                        <div className="flex items-center gap-2"><span className="w-24 text-right">Dari Tanggal :</span><input type="date" value={f.dari} onChange={(e) => set('dari', e.target.value)} className={`${inp} w-40`} /><span className="ml-[34px] w-6 text-center">s/d</span><input type="date" value={f.sampai} onChange={(e) => set('sampai', e.target.value)} className={`${inp} w-40`} /></div>
                        <div className="flex items-center gap-2"><span className="w-24 text-right">Pelanggan :</span>
                            <select value={f.customer_id || ''} onChange={(e) => set('customer_id', e.target.value)} className={`${inp} w-52`}><option value="">Semua</option>{customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}</select>
                        </div>
                        <div className="flex items-center gap-2"><span className="w-24 text-right">Sales :</span>
                            <select value={f.salesperson_id || ''} onChange={(e) => set('salesperson_id', e.target.value)} className={`${inp} w-52`}><option value="">Semua</option>{salespeople.map((s) => <option key={s.id} value={s.id}>{s.kode} - {s.nama}</option>)}</select>
                        </div>
                    </div>
                    <div className="space-y-1.5">
                        {[1, 2, 3].map((n) => <SortRow key={n} n={n} f={f} set={set} options={sortOptions} />)}
                    </div>
                    <div className="flex items-end">
                        <button type="submit" className="win-btn flex h-[34px] items-center gap-2 rounded-[2px] px-4 font-bold text-[#c00000]"><img src={BITMAPS.proses} alt="" className="h-4 w-4" />Proses</button>
                    </div>
                </form>

                <div className="flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 bg-gradient-to-b from-white to-[#dfe8f2]">
                            <tr>{cols.map((c) => <th key={c} className="border border-[#c4d0de] px-2 py-1 font-normal">{c}</th>)}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r, i) => (
                                <tr key={i} className="hover:bg-[#f2f7fd]">
                                    <td className="border-b border-[#e5ebf2] px-2 py-0.5">{r.pelanggan}</td>
                                    <td className="border-b border-[#e5ebf2] px-2 py-0.5">{r.no_transaksi}</td>
                                    <td className="border-b border-[#e5ebf2] px-2 py-0.5">{tgl(r.tanggal)}</td>
                                    <td className="border-b border-[#e5ebf2] px-2 py-0.5">{r.kode_item}</td>
                                    <td className="border-b border-[#e5ebf2] px-2 py-0.5">{r.nama_item}</td>
                                    <td className="border-b border-[#e5ebf2] px-2 py-0.5">{r.satuan}</td>
                                    <td className="border-b border-[#e5ebf2] px-2 py-0.5 text-right">{num(r.qty)}</td>
                                    <td className="border-b border-[#e5ebf2] px-2 py-0.5 text-right">{rp(r.harga)}</td>
                                    <td className="border-b border-[#e5ebf2] px-2 py-0.5 text-right">{r.potongan ? `${r.potongan}%` : ''}</td>
                                    {[1, 2, 3, 4].map((n) => <td key={n} className="border-b border-[#e5ebf2] px-2 py-0.5">{r[`sales_${n}`] || ''}</td>)}
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan={cols.length} className="p-3 text-center text-[#64748b]">{filters.proses ? 'Tidak ada data yang ditemukan.' : 'Isi filter lalu klik Proses.'}</td></tr>}
                        </tbody>
                    </table>
                </div>
                <div className="flex justify-end pt-2">
                    <button type="button" onClick={() => router.visit('/')} className="win-btn flex h-[28px] min-w-[96px] items-center justify-center gap-1.5 rounded-[2px] px-3"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button>
                </div>
            </div>
        </RibbonLayout>
    );
}
