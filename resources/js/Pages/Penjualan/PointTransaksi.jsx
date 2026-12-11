import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import RibbonLayout from '../../Components/Desktop/RibbonLayout';
import { num, rp } from '../Pembelian/Shared/money';

const inp = 'border border-[#9aa7b8] bg-white px-1.5 py-0.5 text-[11.5px]';
const btn = 'rounded-[2px] border border-[#9aa7b8] bg-gradient-to-b from-[#fefefe] to-[#e4e9ef] px-3 py-1 text-[11.5px] font-semibold';

export default function PointTransaksi({ rows = [], sisaPoint = 0, filters = {}, customers = [] }) {
    const [f, setF] = useState({
        dari: filters.dari || '',
        sampai: filters.sampai || '',
        customer_id: filters.customer_id || '',
    });

    const proses = (e) => {
        e.preventDefault();
        router.get('/penjualan/point', f, { preserveState: true, replace: true });
    };

    return (
        <RibbonLayout title="Point Transaksi" activeWorkspaceTab="Point Transaksi" initialRibbon="penjualan">
            <div className="flex flex-1 flex-col overflow-hidden bg-white">
                <form onSubmit={proses} className="flex flex-wrap items-center gap-3 border-b border-[#c5cfd9] bg-[#f4f6f9] p-2.5 text-[11.5px]">
                    <label>Periode Point : <input type="date" value={f.dari} onChange={(e) => setF({ ...f, dari: e.target.value })} className={inp} /> s/d <input type="date" value={f.sampai} onChange={(e) => setF({ ...f, sampai: e.target.value })} className={inp} /></label>
                    <label>Pelanggan : <select value={f.customer_id} onChange={(e) => setF({ ...f, customer_id: e.target.value })} className={`${inp} w-52`}><option value="">Semua</option>{customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}</select></label>
                    <button type="submit" className={btn}>Proses</button>
                </form>

                <div className="flex-1 overflow-auto">
                    <table className="w-full border-collapse text-[11.5px]">
                        <thead className="sticky top-0 bg-[#dfe6ee]">
                            <tr>{['No Transaksi', 'Tipe Transaksi', 'Tanggal', 'Pelanggan', 'Total Transaksi', 'Point Transaksi', 'Keterangan'].map((h) => <th key={h} className="border border-[#c5cfd9] px-2 py-1 text-left">{h}</th>)}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} className="border-b border-[#eef1f5] hover:bg-[#f6f9fd]">
                                    <td className="px-2 py-1 font-mono">{r.no_transaksi}</td>
                                    <td className="px-2 py-1">{r.tipe}</td>
                                    <td className="px-2 py-1">{r.tanggal}</td>
                                    <td className="px-2 py-1">{r.customer?.nama}</td>
                                    <td className="px-2 py-1 text-right">{rp(r.total_transaksi)}</td>
                                    <td className="px-2 py-1 text-right font-semibold">{num(r.points)}</td>
                                    <td className="px-2 py-1">{r.keterangan}</td>
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan={7} className="p-6 text-center text-[#64748b]">Belum ada data point transaksi.</td></tr>}
                        </tbody>
                    </table>
                </div>

                <div className="flex items-center justify-between border-t border-[#c5cfd9] bg-[#eef2f6] px-3 py-1.5 text-[12px]">
                    <span className="font-bold">Sisa Point : {num(sisaPoint)}</span>
                    <button type="button" onClick={() => router.visit('/')} className={btn}>Tutup</button>
                </div>
            </div>
        </RibbonLayout>
    );
}
