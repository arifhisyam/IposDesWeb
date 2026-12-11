import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import { rp } from '../../Pembelian/Shared/money';

const inp = 'border border-[#9aa7b8] bg-white px-1.5 py-0.5 text-[11.5px]';
const btn = 'rounded-[2px] border border-[#9aa7b8] bg-gradient-to-b from-[#fefefe] to-[#e4e9ef] px-2.5 py-0.5 text-[11.5px]';

export default function StatusBgPiutang({ rows = [], filters = {}, customers = [] }) {
    const [f, setF] = useState({ customer_id: filters.customer_id || '', nomor: filters.nomor || '', status: filters.status || '' });
    const search = (e) => { e?.preventDefault(); router.get('/penjualan/status-bg', f, { preserveState: true, replace: true }); };
    const setStatus = (r, status) => {
        if (!window.confirm(`Ubah status BG/Cek ${r.no_bg || r.no_transaksi} menjadi ${status}?`)) return;
        router.put(`/penjualan/status-bg/${r.id}`, { status });
    };
    const total = rows.reduce((s, r) => s + Number(r.total || 0), 0);

    return (
        <RibbonLayout title="Status Pembayaran BG/Cek Piutang" activeWorkspaceTab="Status BG/Cek Piutang" initialRibbon="penjualan">
            <div className="flex flex-1 flex-col overflow-hidden bg-white">
                <form onSubmit={search} className="flex flex-wrap items-center gap-3 border-b border-[#c5cfd9] bg-[#f4f6f9] p-2 text-[11.5px]">
                    <label>Pelanggan : <select value={f.customer_id} onChange={(e) => setF({ ...f, customer_id: e.target.value })} className={`${inp} w-56`}><option value="">Semua</option>{customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}</select></label>
                    <label>Nomor BG/Cek : <input value={f.nomor} onChange={(e) => setF({ ...f, nomor: e.target.value })} className={`${inp} w-44`} /></label>
                    <label>Status : <select value={f.status} onChange={(e) => setF({ ...f, status: e.target.value })} className={`${inp} w-32`}><option value="">Semua</option><option value="Pending">Pending</option><option value="Jatuh Tempo">Jatuh Tempo</option><option value="Cair">Cair</option><option value="Tolak">Tolak</option></select></label>
                    <button type="submit" className={btn}>Cari</button>
                    <button type="button" onClick={() => router.get('/penjualan/status-bg')} className={btn}>Reset</button>
                </form>

                <div className="flex-1 overflow-auto">
                    <table className="w-full border-collapse text-[11.5px]">
                        <thead className="sticky top-0 bg-[#dfe6ee]">
                            <tr>{['No Transaksi', 'Nama Pelanggan', 'Mata Uang', 'Jumlah Bayar', 'Nomor Cek / BG', 'Status Lunas', 'Tgl JT BG', 'Tgl Cair', 'Aksi'].map((h) => <th key={h} className="border border-[#c5cfd9] px-2 py-1 text-left">{h}</th>)}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} className="border-b border-[#eef1f5] hover:bg-[#f6f9fd]">
                                    <td className="px-2 py-1 font-mono">{r.no_transaksi}</td>
                                    <td className="px-2 py-1">{r.customer?.nama}</td>
                                    <td className="px-2 py-1">{r.mata_uang}</td>
                                    <td className="px-2 py-1 text-right font-medium">{rp(r.total)}</td>
                                    <td className="px-2 py-1 font-mono">{r.no_bg || '-'}</td>
                                    <td className={`px-2 py-1 font-medium ${r.status_tampil === 'Jatuh Tempo' ? 'text-amber-700' : r.status === 'Cair' ? 'text-green-700' : r.status === 'Tolak' ? 'text-red-700' : ''}`}>{r.status_tampil || r.status}</td>
                                    <td className="px-2 py-1">{r.tgl_jatuh_tempo_bg || '-'}</td>
                                    <td className="px-2 py-1">{r.tgl_cair || '-'}</td>
                                    <td className="px-2 py-1 space-x-1">{r.status === 'Pending' ? (<><button type="button" onClick={() => setStatus(r, 'Cair')} className={`${btn} text-green-700`}>Cair</button><button type="button" onClick={() => setStatus(r, 'Tolak')} className={`${btn} text-red-700`}>Tolak</button></>) : '-'}</td>
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan={9} className="p-6 text-center text-[#64748b]">Tidak ada data BG/Cek piutang.</td></tr>}
                        </tbody>
                    </table>
                </div>

                <div className="flex items-center justify-between border-t border-[#c5cfd9] bg-[#eef2f6] px-3 py-1.5 text-[11.5px]">
                    <span className="font-semibold">Total : Rp {rp(total)}</span>
                    <button type="button" onClick={() => router.visit('/')} className={btn}>Tutup</button>
                </div>
            </div>
        </RibbonLayout>
    );
}
