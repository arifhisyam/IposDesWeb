import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import { rp } from '../../Pembelian/Shared/money';

const inp = 'border border-[#9aa7b8] bg-white px-1.5 py-0.5 text-[11.5px]';
const btn = 'rounded-[2px] border border-[#9aa7b8] bg-gradient-to-b from-[#fefefe] to-[#e4e9ef] px-2.5 py-0.5 text-[11.5px]';

export default function StatusBgPiutang({ rows = [], filters = {}, customers = [] }) {
    const [f, setF] = useState({ customer_id: filters.customer_id || '', nomor: filters.nomor || '' });
    const [edit, setEdit] = useState({});
    const search = (e, next = f) => { e?.preventDefault(); setEdit({}); router.get('/penjualan/status-bg', next, { preserveState: true, replace: true }); };
    const statusOf = (r) => edit[r.id] ?? r.status;
    const changed = rows.filter((r) => edit[r.id] && edit[r.id] !== r.status);
    const simpan = () => {
        if (!changed.length) return;
        if (!window.confirm(`Simpan perubahan status ${changed.length} BG/Cek?`)) return;
        const [first, ...rest] = changed;
        const run = (r, more) => router.put(`/penjualan/status-bg/${r.id}`, { status: edit[r.id] }, {
            preserveScroll: true,
            onSuccess: () => { if (more.length) run(more[0], more.slice(1)); else setEdit({}); },
        });
        run(first, rest);
    };
    const total = rows.reduce((t, r) => t + Number(r.total || 0), 0);
    const lbl = 'whitespace-nowrap';

    return (
        <RibbonLayout title="Status Pembayaran BG/Cek Piutang" activeWorkspaceTab="Status BG/Cek Piutang" initialRibbon="penjualan">
            <div className="flex flex-1 flex-col overflow-hidden bg-[#f4f6f9]">
                <form onSubmit={search} className="space-y-1.5 border-b border-[#c5cfd9] bg-[#eef2f6] p-2 text-[11.5px]">
                    <div className="flex items-center gap-2">
                        <span className={`w-20 text-right ${lbl}`}>Pelanggan :</span>
                        <select value={f.customer_id} onChange={(e) => setF({ ...f, customer_id: e.target.value })} className={`${inp} w-72`}><option value="">Semua</option>{customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}</select>
                    </div>
                    <div className="flex items-center gap-2">
                        <span className={`w-20 text-right ${lbl}`}>Nomor :</span>
                        <input value={f.nomor} onChange={(e) => setF({ ...f, nomor: e.target.value })} className={`${inp} w-72`} />
                        <button type="submit" className={btn}>Cari</button>
                        <button type="button" title="Segarkan" onClick={() => { const n = { customer_id: '', nomor: '' }; setF(n); search(null, n); }} className={btn}>⟳</button>
                    </div>
                </form>

                <div className="flex-1 overflow-auto bg-white">
                    <table className="w-full border-collapse text-[11.5px]">
                        <thead className="sticky top-0 bg-[#dfe6ee]">
                            <tr>{['No Transaksi', 'Nama Pelanggan', 'Mata Uang', 'Jumlah Bayar', 'Nomor Cek / BG', 'Status Lunas', 'Tgl Trs / Lunas'].map((h) => <th key={h} className="whitespace-nowrap border border-[#c5cfd9] px-2 py-1 text-left font-normal">{h}</th>)}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} className="border-b border-[#eef1f5] hover:bg-[#f6f9fd]">
                                    <td className="px-2 py-0.5 font-mono">{r.no_transaksi}</td>
                                    <td className="px-2 py-0.5">{r.customer?.nama}</td>
                                    <td className="px-2 py-0.5">{r.mata_uang || 'IDR'}</td>
                                    <td className="px-2 py-0.5 text-right">{rp(r.total)}</td>
                                    <td className="px-2 py-0.5 font-mono">{r.no_bg || '-'}</td>
                                    <td className="px-2 py-0.5">
                                        {r.status === 'Pending' ? (
                                            <select value={statusOf(r)} onChange={(e) => setEdit((p) => ({ ...p, [r.id]: e.target.value }))} className={`${inp} py-0`}><option value="Pending">Pending</option><option value="Cair">Cair</option><option value="Tolak">Tolak</option></select>
                                        ) : <span className={r.status === 'Cair' ? 'text-green-700' : 'text-red-700'}>{r.status}</span>}
                                        {r.status_tampil === 'Jatuh Tempo' && <span className="ml-1 text-amber-700">(Jatuh Tempo)</span>}
                                    </td>
                                    <td className="px-2 py-0.5">{r.tgl_cair || r.tgl_jatuh_tempo_bg || r.tanggal || '-'}</td>
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan={7} className="p-6 text-center text-[#64748b]">Tidak ada data BG/Cek piutang.</td></tr>}
                        </tbody>
                    </table>
                </div>

                <div className="flex items-center justify-end gap-2 border-t border-[#c5cfd9] bg-[#eef2f6] px-3 py-1 text-[11.5px]">
                    <span>Total :</span><input readOnly value={rp(total)} className={`${inp} w-40 bg-[#e9edf2] text-right`} />
                </div>
                <div className="flex items-center justify-between border-t border-[#c5cfd9] bg-[#e4e9ef] px-3 py-1.5">
                    <div className="flex gap-2">
                        <button type="button" onClick={simpan} disabled={!changed.length} className={`${btn} disabled:opacity-50`}>Simpan</button>
                        <button type="button" onClick={() => setEdit({})} className={btn}>Batal</button>
                        <button type="button" onClick={() => window.print()} className={btn}>Cetak</button>
                        <button type="button" disabled className={`${btn} opacity-50`}>Disain</button>
                    </div>
                    <button type="button" onClick={() => router.visit('/')} className={btn}>Tutup</button>
                </div>
            </div>
        </RibbonLayout>
    );
}
