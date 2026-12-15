import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import RibbonLayout from '@/Components/Desktop/RibbonLayout';
import { rp, tgl } from './Shared/money';

const inp = 'h-6 border border-[#9fb3c8] bg-white px-1';
const SORTS = ['Supplier', 'Kode Item', 'Tanggal', 'No Transaksi', 'Nama Item', 'Harga'];
const month = () => new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().slice(0, 10);

export default function HistoryHarga({ rows, filters, suppliers }) {
    const [f, setF] = useState({ dari: month(), sampai: new Date().toISOString().slice(0, 10), item_dari: '', item_sampai: '', supplier_id: '',
        urut1: 'Supplier', arah1: 'asc', urut2: 'Kode Item', arah2: 'asc', urut3: 'Tanggal', arah3: 'desc', ...filters });
    const set = (k, v) => setF((p) => ({ ...p, [k]: v }));
    const proses = () => router.get('/pembelian/history-harga', { ...f, proses: 1 }, { preserveState: true });

    return (
        <RibbonLayout title="History Harga Beli - i P o s 4.0.9.0" initialRibbon="pembelian" activeWorkspaceTab="History Harga Beli">
            <div className="flex flex-1 flex-col overflow-hidden bg-[#f4f7fb] p-2">
                <div className="flex flex-wrap items-start gap-6 pb-2">
                    <div className="space-y-1">
                        <div>Dari Item : <input value={f.item_dari} onChange={(e) => set('item_dari', e.target.value)} className={`${inp} w-32`} /> s/d <input value={f.item_sampai} onChange={(e) => set('item_sampai', e.target.value)} className={`${inp} w-32`} /></div>
                        <div>Dari Tanggal : <input type="date" value={f.dari} onChange={(e) => set('dari', e.target.value)} className={inp} /> s/d <input type="date" value={f.sampai} onChange={(e) => set('sampai', e.target.value)} className={inp} /></div>
                        <div>Supplier : <select value={f.supplier_id} onChange={(e) => set('supplier_id', e.target.value)} className={`${inp} w-56`}><option value="">Semua</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.kode} - {s.nama}</option>)}</select></div>
                    </div>
                    <div className="space-y-1">
                        {[1, 2, 3].map((n) => (
                            <div key={n}>Urut {n} : <select value={f[`urut${n}`]} onChange={(e) => set(`urut${n}`, e.target.value)} className={`${inp} w-32`}>{SORTS.map((s) => <option key={s}>{s}</option>)}</select>{' '}
                                <button onClick={() => set(`arah${n}`, 'asc')} className={f[`arah${n}`] === 'asc' ? 'font-bold' : ''}>▲</button>{' '}
                                <button onClick={() => set(`arah${n}`, 'desc')} className={f[`arah${n}`] === 'desc' ? 'font-bold' : ''}>▼</button></div>
                        ))}
                    </div>
                    <button onClick={proses} className="rounded border border-[#b6c4d4] bg-white px-4 py-2 font-semibold text-red-700">⚙ Proses</button>
                </div>
                <div className="flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 bg-gradient-to-b from-white to-[#dfe8f2]"><tr>
                            {['Supplier', 'No Transaksi', 'Tanggal', 'Kode Item', 'Nama Item', 'Satuan', 'Harga', 'Potongan'].map((c) => <th key={c} className="border border-[#c4d0de] px-2 py-1 font-normal">{c}</th>)}</tr></thead>
                        <tbody>
                            {rows.map((r, i) => (
                                <tr key={i} className="border-b border-[#e5ebf2]">
                                    <td className="px-2">{r.supplier}</td><td className="px-2">{r.no_transaksi}</td><td className="px-2">{tgl(r.tanggal)}</td><td className="px-2">{r.kode_item}</td>
                                    <td className="px-2">{r.nama_item}</td><td className="px-2">{r.satuan}</td><td className="px-2 text-right">{rp(r.harga)}</td><td className="px-2 text-right">{r.potongan}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div className="pt-2 text-right"><button className="rounded border border-[#b6c4d4] bg-white px-3 py-1" onClick={() => router.visit('/')}>Tutup</button></div>
            </div>
        </RibbonLayout>
    );
}
