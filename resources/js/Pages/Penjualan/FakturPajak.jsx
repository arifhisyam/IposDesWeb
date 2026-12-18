import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import RibbonLayout from '../../Components/Desktop/RibbonLayout';
import { rp } from '../Pembelian/Shared/money';

const inp = 'border border-[#9aa7b8] bg-white px-1.5 py-0.5 text-[11.5px]';
const btn = 'rounded-[2px] border border-[#9aa7b8] bg-gradient-to-b from-[#fefefe] to-[#e4e9ef] px-3 py-1 text-[11.5px] font-semibold';

export default function FakturPajak({ rows = [], filters = {}, customers = [], warehouses = [], users = [] }) {
    const [f, setF] = useState({
        dari: filters.dari || '',
        sampai: filters.sampai || '',
        kena_pajak_only: Boolean(filters.kena_pajak_only ?? true),
        no_dari: filters.no_dari || '', no_sampai: filters.no_sampai || '',
        customer_id: filters.customer_id || '', gudang: filters.gudang || '', user_id: filters.user_id || '',
        modul: filters.modul || 'SEMUA', pembulatan: filters.pembulatan ?? 0,
    });
    const params = () => {
        const p = new URLSearchParams();
        Object.entries({ ...f, kena_pajak_only: f.kena_pajak_only ? 1 : 0 }).forEach(([k, v]) => { if (v !== '' && v !== null && v !== undefined) p.set(k, v); });
        return p.toString();
    };

    const tampilData = (e) => {
        e.preventDefault();
        router.get('/penjualan/faktur-pajak', Object.fromEntries(new URLSearchParams(params())), { preserveState: true, replace: true });
    };

    const csvUrl = `/penjualan/faktur-pajak/csv?${params()}`;
    const xmlUrl = `/penjualan/faktur-pajak/xml?${params()}`;

    return (
        <RibbonLayout title="Laporan CSV Faktur Pajak Keluaran" activeWorkspaceTab="Faktur Pajak Keluaran" initialRibbon="penjualan">
            <div className="flex flex-1 flex-col overflow-hidden bg-white">
                <form onSubmit={tampilData} className="flex flex-wrap items-center gap-4 border-b border-[#c5cfd9] bg-[#f4f6f9] p-2.5 text-[11.5px]">
                    <label>Periode : <input type="date" value={f.dari} onChange={(e) => setF({ ...f, dari: e.target.value })} className={inp} /> s/d <input type="date" value={f.sampai} onChange={(e) => setF({ ...f, sampai: e.target.value })} className={inp} /></label>
                    <label>No Transaksi : <input value={f.no_dari} onChange={(e) => setF({ ...f, no_dari: e.target.value })} className={`${inp} w-28`} /> s/d <input value={f.no_sampai} onChange={(e) => setF({ ...f, no_sampai: e.target.value })} className={`${inp} w-28`} /></label>
                    <label>Pelanggan : <select value={f.customer_id} onChange={(e) => setF({ ...f, customer_id: e.target.value })} className={`${inp} w-44`}><option value="">Semua</option>{customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}</select></label>
                    <label>Gudang : <select value={f.gudang} onChange={(e) => setF({ ...f, gudang: e.target.value })} className={`${inp} w-28`}><option value="">Semua</option>{warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode}</option>)}</select></label>
                    <label>User : <select value={f.user_id} onChange={(e) => setF({ ...f, user_id: e.target.value })} className={`${inp} w-28`}><option value="">Semua</option>{users.map((u) => <option key={u.id} value={u.id}>{u.username}</option>)}</select></label>
                    <label>Modul : <select value={f.modul} onChange={(e) => setF({ ...f, modul: e.target.value })} className={`${inp} w-28`}><option value="SEMUA">Semua</option><option value="BACKOFFICE">Back Office</option><option value="KASIR">Kasir</option></select></label>
                    <label>Opsi Pembulatan : <input type="number" min="0" max="4" value={f.pembulatan} onChange={(e) => setF({ ...f, pembulatan: e.target.value })} className={`${inp} w-14 text-right`} /></label>
                    <label className="flex cursor-pointer items-center gap-1.5">
                        <input type="checkbox" checked={f.kena_pajak_only} onChange={(e) => setF({ ...f, kena_pajak_only: e.target.checked })} />
                        <span>Tampil yang Kena Pajak saja</span>
                    </label>
                    <button type="submit" className={btn}>TAMPIL DATA</button>
                    <button type="button" onClick={() => { window.location.href = csvUrl; }} className={btn}>PROSES EXPORT CSV</button>
                    <button type="button" onClick={() => { window.location.href = xmlUrl; }} className={btn}>PROSES EXPORT XML</button>
                </form>

                <div className="flex-1 overflow-auto">
                    <table className="w-full border-collapse text-[11.5px]">
                        <thead className="sticky top-0 bg-[#dfe6ee]">
                            <tr>{['No Transaksi', 'Tanggal', 'Pelanggan', 'NPWP', 'NIK', 'Paspor', 'Dokumen', 'NITKU', 'Alamat', 'Email', 'No Faktur Pajak', 'PPN', 'Total'].map((h) => <th key={h} className="border border-[#c5cfd9] px-2 py-1 text-left">{h}</th>)}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} className="border-b border-[#eef1f5] hover:bg-[#f6f9fd]">
                                    <td className="px-2 py-1 font-mono">{r.no_transaksi}</td>
                                    <td className="px-2 py-1">{r.tanggal}</td>
                                    <td className="px-2 py-1">{r.customer?.nama}</td>
                                    <td className="px-2 py-1 font-mono">{r.customer?.npwp || '-'}</td>
                                    <td className="px-2 py-1 font-mono">{r.customer?.nik || '-'}</td>
                                    <td className="px-2 py-1 font-mono">{r.customer?.paspor || '-'}</td>
                                    <td className="px-2 py-1">{r.customer?.dokumen_pembeli || '-'}</td>
                                    <td className="px-2 py-1 font-mono">{r.customer?.nitku || '-'}</td>
                                    <td className="px-2 py-1">{r.customer?.alamat || '-'}</td>
                                    <td className="px-2 py-1">{r.customer?.email || '-'}</td>
                                    <td className="px-2 py-1 font-mono">{r.no_faktur_pajak || '-'}</td>
                                    <td className="px-2 py-1 text-right">{rp(r.pajak_nominal)}</td>
                                    <td className="px-2 py-1 text-right font-semibold">{rp(r.total)}</td>
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan={13} className="p-6 text-center text-[#64748b]">Tidak ada data faktur pajak keluaran.</td></tr>}
                        </tbody>
                    </table>
                </div>
            </div>
        </RibbonLayout>
    );
}
