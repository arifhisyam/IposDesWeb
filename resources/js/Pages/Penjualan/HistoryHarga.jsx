import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import RibbonLayout from '../../Components/Desktop/RibbonLayout';
import { rp } from '../Pembelian/Shared/money';

const inp = 'border border-[#9aa7b8] bg-white px-1.5 py-0.5 text-[11.5px]';
const btn = 'rounded-[2px] border border-[#9aa7b8] bg-gradient-to-b from-[#fefefe] to-[#e4e9ef] px-3 py-1 text-[11.5px] font-semibold';

export default function HistoryHargaJual({ rows = [], filters = {}, customers = [] }) {
    const today = new Date().toISOString().slice(0, 10);
    const [f, setF] = useState({
        dari: filters.dari || today.slice(0, 8) + '01',
        sampai: filters.sampai || today,
        item_dari: filters.item_dari || '',
        item_sampai: filters.item_sampai || '',
        customer_id: filters.customer_id || '',
    });

    const submit = (e) => {
        e.preventDefault();
        router.get('/penjualan/history-harga', { ...f, proses: 1 }, { preserveState: true, replace: true });
    };

    return (
        <RibbonLayout title="History Harga Jual" activeWorkspaceTab="History Harga Jual" initialRibbon="penjualan">
            <div className="flex flex-1 flex-col overflow-hidden bg-white">
                <form onSubmit={submit} className="grid grid-cols-1 gap-2 border-b border-[#c5cfd9] bg-[#f4f6f9] p-2.5 text-[11.5px] md:grid-cols-3">
                    <div>Periode : <input type="date" value={f.dari} onChange={(e) => setF({ ...f, dari: e.target.value })} className={inp} /> s/d <input type="date" value={f.sampai} onChange={(e) => setF({ ...f, sampai: e.target.value })} className={inp} /></div>
                    <div>Kode Item : <input value={f.item_dari} onChange={(e) => setF({ ...f, item_dari: e.target.value })} className={`${inp} w-24`} /> s/d <input value={f.item_sampai} onChange={(e) => setF({ ...f, item_sampai: e.target.value })} className={`${inp} w-24`} /></div>
                    <div>Pelanggan : <select value={f.customer_id} onChange={(e) => setF({ ...f, customer_id: e.target.value })} className={`${inp} w-52`}><option value="">Semua</option>{customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}</select></div>
                    <div className="md:col-span-3 flex gap-2">
                        <button type="submit" className={btn}>Proses</button>
                        <button type="button" onClick={() => router.visit('/')} className={btn}>Tutup</button>
                    </div>
                </form>

                <div className="flex-1 overflow-auto">
                    <table className="w-full border-collapse text-[11.5px]">
                        <thead className="sticky top-0 bg-[#dfe6ee]">
                            <tr>{['Pelanggan', 'No Transaksi', 'Tanggal', 'Kode Item', 'Nama Item', 'Satuan', 'Harga', 'Potongan'].map((h) => <th key={h} className="border border-[#c5cfd9] px-2 py-1 text-left">{h}</th>)}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r, i) => (
                                <tr key={i} className="border-b border-[#eef1f5] hover:bg-[#f6f9fd]">
                                    <td className="px-2 py-1">{r.pelanggan}</td>
                                    <td className="px-2 py-1 font-mono">{r.no_transaksi}</td>
                                    <td className="px-2 py-1">{r.tanggal}</td>
                                    <td className="px-2 py-1 font-mono">{r.kode_item}</td>
                                    <td className="px-2 py-1">{r.nama_item}</td>
                                    <td className="px-2 py-1">{r.satuan}</td>
                                    <td className="px-2 py-1 text-right font-medium">{rp(r.harga)}</td>
                                    <td className="px-2 py-1 text-right">{r.potongan}</td>
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan={8} className="p-6 text-center text-[#64748b]">Klik Proses untuk melihat history harga jual.</td></tr>}
                        </tbody>
                    </table>
                </div>
            </div>
        </RibbonLayout>
    );
}
