import React, { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout from '@/Components/Desktop/RibbonLayout';
import { rp, tgl, today } from '../Shared/money';

const inp = 'h-6 border border-[#9fb3c8] bg-white px-1';
const btn = 'rounded border border-[#b6c4d4] bg-gradient-to-b from-white to-[#e6edf5] px-2 py-0.5 text-[12px] hover:bg-[#fff8dc]';

export default function StatusBg({ rows, filters, suppliers }) {
    const { flash, errors } = usePage().props;
    const [f, setF] = useState({ supplier_id: '', nomor: '', status: '', ...filters });
    const [tglCair, setTglCair] = useState(today());
    const cari = () => router.get('/pembelian/status-bg', f, { preserveState: true });
    const ubah = (r, status) => confirm(`Tandai BG/Cek ${r.no_bg} sebagai ${status}?`) &&
        router.put(`/pembelian/status-bg/${r.id}`, { status, tgl_cair: tglCair }, { preserveScroll: true });
    const total = rows.filter((r) => r.status === 'Pending').reduce((s, r) => s + Number(r.total), 0);

    return (
        <RibbonLayout title="Status Pembayaran BG/Cek Hutang - i P o s 4.0" initialRibbon="pembelian" activeWorkspaceTab="Status Pembayaran BG/Cek Hutang">
            <div className="flex flex-1 flex-col overflow-hidden bg-[#f4f7fb] p-2">
                <div className="flex flex-wrap items-center gap-3 pb-2">
                    <label>Supplier : <select value={f.supplier_id} onChange={(e) => setF({ ...f, supplier_id: e.target.value })} className={`${inp} w-56`}><option value="">Semua</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.kode} - {s.nama}</option>)}</select></label>
                    <label>Nomor : <input value={f.nomor} onChange={(e) => setF({ ...f, nomor: e.target.value })} onKeyDown={(e) => e.key === 'Enter' && cari()} className={`${inp} w-48`} /></label>
                    <label>Status : <select value={f.status} onChange={(e) => setF({ ...f, status: e.target.value })} className={inp}><option value="">Semua</option><option>Pending</option><option>Cair</option><option>Tolak</option></select></label>
                    <button className={btn} onClick={cari}>Cari</button>
                    <label className="ml-auto">Tgl Cair/Tolak : <input type="date" value={tglCair} onChange={(e) => setTglCair(e.target.value)} className={inp} /></label>
                </div>
                {(flash?.success || errors?.status) && <div className="mb-1 border border-[#9fb3c8] bg-white px-2 py-1">{flash?.success || errors.status}</div>}
                <div className="flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 bg-gradient-to-b from-white to-[#dfe8f2]"><tr>
                            {['No Transaksi', 'Nama Supplier', 'Mata Uang', 'Jumlah Bayar', 'Nomor Cek / BG', 'Jth Tempo BG', 'Status Lunas', 'Tgl Trs / Lunas', ''].map((c) => <th key={c} className="border border-[#c4d0de] px-2 py-1 font-normal">{c}</th>)}</tr></thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} className="border-b border-[#e5ebf2]">
                                    <td className="px-2">{r.no_transaksi}</td><td className="px-2">{r.supplier?.nama}</td><td className="px-2">{r.mata_uang}</td>
                                    <td className="px-2 text-right">{rp(r.total)}</td><td className="px-2">{r.no_bg}</td><td className="px-2">{tgl(r.tgl_jatuh_tempo_bg)}</td>
                                    <td className="px-2 font-medium">{r.status}</td><td className="px-2">{tgl(r.tgl_cair || r.tanggal)}</td>
                                    <td className="w-36 whitespace-nowrap px-1">{r.status === 'Pending' && (<><button className={btn} onClick={() => ubah(r, 'Cair')}>Cairkan</button> <button className={btn} onClick={() => ubah(r, 'Tolak')}>Tolak</button></>)}</td>
                                </tr>
                            ))}
                            {!rows.length && <tr><td colSpan={9} className="p-3 text-center text-[#64748b]">Tidak ada data.</td></tr>}
                        </tbody>
                    </table>
                </div>
                <div className="flex items-center gap-2 pt-2">
                    <span className="ml-auto">Total Pending : <b className="inline-block w-40 border border-[#c4d0de] bg-[#eef2f6] px-1 text-right">{rp(total)}</b></span>
                    <button className={btn} onClick={() => router.visit('/')}>Tutup</button>
                </div>
            </div>
        </RibbonLayout>
    );
}
