import React, { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout from '../../Components/Desktop/RibbonLayout';
import { num, rp, tgl } from '../Pembelian/Shared/money';

const inp = 'border border-[#9aa7b8] bg-white px-1.5 py-0.5 text-[11.5px]';
const btn = 'rounded-[2px] border border-[#9aa7b8] bg-gradient-to-b from-[#fefefe] to-[#e4e9ef] px-3 py-1 text-[11.5px] font-semibold disabled:opacity-50';
const TIPE = { EARN: 'Penjualan (+)', REDEEM: 'Tukar di Kasir (-)', AMBIL: 'Ambil Point (-)' };

export default function PointTransaksi({ rows = [], sisaPoint = 0, filters = {}, customers = [] }) {
    const { errors = {}, flash = {} } = usePage().props;
    const [f, setF] = useState({
        dari: filters.dari || '',
        sampai: filters.sampai || '',
        customer_id: filters.customer_id || '',
    });
    const [selId, setSelId] = useState(null);
    const [ambil, setAmbil] = useState(null); // { points, keterangan }
    const sel = rows.find((r) => r.id === selId);

    const proses = (e) => {
        e?.preventDefault();
        setSelId(null);
        router.get('/penjualan/point', f, { preserveState: true, replace: true });
    };

    const submitAmbil = (e) => {
        e.preventDefault();
        router.post('/penjualan/point/ambil', { customer_id: f.customer_id, points: ambil.points, keterangan: ambil.keterangan, tanggal: f.sampai || undefined }, {
            preserveScroll: true,
            onSuccess: () => setAmbil(null),
        });
    };

    const hapusAmbil = () => {
        if (!sel || sel.tipe !== 'AMBIL') return;
        if (window.confirm(`Hapus Ambil Point ${sel.no_transaksi}? Saldo point pelanggan akan dikembalikan.`)) {
            router.delete(`/penjualan/point/${sel.id}`, { preserveScroll: true, onSuccess: () => setSelId(null) });
        }
    };

    const err = Object.values(errors).flat()[0];

    return (
        <RibbonLayout title="Point Transaksi" activeWorkspaceTab="Point Transaksi" initialRibbon="penjualan">
            <div className="flex flex-1 flex-col overflow-hidden bg-white">
                <form onSubmit={proses} className="flex flex-wrap items-center gap-3 border-b border-[#c5cfd9] bg-[#f4f6f9] p-2.5 text-[11.5px]">
                    <label>Periode Point : <input type="date" value={f.dari} onChange={(e) => setF({ ...f, dari: e.target.value })} className={inp} /> s/d <input type="date" value={f.sampai} onChange={(e) => setF({ ...f, sampai: e.target.value })} className={inp} /></label>
                    <label>Pelanggan : <select value={f.customer_id} onChange={(e) => setF({ ...f, customer_id: e.target.value })} className={`${inp} w-52`}><option value="">Semua</option>{customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}</select></label>
                    <button type="submit" className={btn}>Proses</button>
                </form>

                {(err || flash.success) && <div className={`px-3 py-1 text-[11.5px] ${err ? 'bg-red-50 text-red-700' : 'bg-green-50 text-green-700'}`}>{err || flash.success}</div>}

                <div className="flex-1 overflow-auto">
                    <table className="w-full border-collapse text-[11.5px]">
                        <thead className="sticky top-0 bg-[#dfe6ee]">
                            <tr>{['No Transaksi', 'Tipe Transaksi', 'Tanggal', 'Pelanggan', 'Total Transaksi', 'Point Transaksi', 'Keterangan'].map((h) => <th key={h} className="border border-[#c5cfd9] px-2 py-1 text-left">{h}</th>)}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} onClick={() => setSelId(r.id)} className={`cursor-pointer border-b border-[#eef1f5] ${r.id === selId ? 'bg-[#cfe3f7]' : 'hover:bg-[#f6f9fd]'}`}>
                                    <td className="px-2 py-1 font-mono">{r.no_transaksi}</td>
                                    <td className="px-2 py-1">{TIPE[r.tipe] || r.tipe}</td>
                                    <td className="px-2 py-1">{tgl(r.tanggal)}</td>
                                    <td className="px-2 py-1">{r.customer?.nama}</td>
                                    <td className="px-2 py-1 text-right">{rp(r.total_transaksi)}</td>
                                    <td className={`px-2 py-1 text-right font-semibold ${num(r.points) < 0 ? 'text-red-700' : ''}`}>{num(r.points)}</td>
                                    <td className="px-2 py-1">{r.keterangan}</td>
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan={7} className="p-6 text-center text-[#64748b]">Belum ada data point transaksi.</td></tr>}
                        </tbody>
                    </table>
                </div>

                <div className="flex items-center gap-3 border-t border-[#c5cfd9] bg-[#eef2f6] px-3 py-2 text-[12px]">
                    <span className="font-bold">Sisa Point :</span>
                    <span className="min-w-[150px] border border-[#9aa7b8] bg-white px-2 py-1 text-right text-[20px] font-bold">{rp(sisaPoint)}</span>
                    <button type="button" className={btn} disabled={!f.customer_id || num(sisaPoint) <= 0} title={f.customer_id ? 'Potong point untuk hadiah / voucher' : 'Pilih pelanggan lalu Proses'} onClick={() => setAmbil({ points: '', keterangan: '' })}>Ambil Point</button>
                    <button type="button" className={btn} disabled={!sel || sel.tipe !== 'AMBIL'} onClick={hapusAmbil}>Hapus Ambil Point</button>
                    <button type="button" onClick={() => router.visit('/')} className={`${btn} ml-auto`}>Tutup</button>
                </div>
            </div>

            {ambil && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
                    <form onSubmit={submitAmbil} className="w-[360px] border border-[#6a90b8] bg-[#f4f6f9] p-3 text-[12px] shadow-xl">
                        <div className="mb-2 font-bold">Ambil Point — {customers.find((c) => String(c.id) === String(f.customer_id))?.nama}</div>
                        <div className="mb-2">Sisa point: <b>{rp(sisaPoint)}</b></div>
                        <label className="mb-2 block">Jumlah point<input autoFocus type="number" min="1" step="1" max={sisaPoint} value={ambil.points} onChange={(e) => setAmbil({ ...ambil, points: e.target.value })} className={`${inp} mt-0.5 w-full text-right`} /></label>
                        <label className="mb-3 block">Keterangan / hadiah<input value={ambil.keterangan} onChange={(e) => setAmbil({ ...ambil, keterangan: e.target.value })} className={`${inp} mt-0.5 w-full`} placeholder="mis. Payung cantik" /></label>
                        <div className="flex justify-end gap-2"><button type="button" className={btn} onClick={() => setAmbil(null)}>Batal</button><button type="submit" className={btn} disabled={!(num(ambil.points) > 0)}>Ambil</button></div>
                    </form>
                </div>
            )}
        </RibbonLayout>
    );
}
