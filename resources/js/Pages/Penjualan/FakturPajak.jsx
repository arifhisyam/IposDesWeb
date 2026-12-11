import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import RibbonLayout from '../../Components/Desktop/RibbonLayout';
import { rp } from '../Pembelian/Shared/money';

const inp = 'border border-[#9aa7b8] bg-white px-1.5 py-0.5 text-[11.5px]';
const btn = 'rounded-[2px] border border-[#9aa7b8] bg-gradient-to-b from-[#fefefe] to-[#e4e9ef] px-3 py-1 text-[11.5px] font-semibold';

export default function FakturPajak({ rows = [], filters = {} }) {
    const [f, setF] = useState({
        dari: filters.dari || '',
        sampai: filters.sampai || '',
        kena_pajak_only: Boolean(filters.kena_pajak_only ?? true),
    });

    const tampilData = (e) => {
        e.preventDefault();
        router.get('/penjualan/faktur-pajak', { ...f, kena_pajak_only: f.kena_pajak_only ? 1 : 0 }, { preserveState: true, replace: true });
    };

    const csvUrl = `/penjualan/faktur-pajak/csv?dari=${encodeURIComponent(f.dari)}&sampai=${encodeURIComponent(f.sampai)}&kena_pajak_only=${f.kena_pajak_only ? 1 : 0}`;

    return (
        <RibbonLayout title="Laporan CSV Faktur Pajak Keluaran" activeWorkspaceTab="Faktur Pajak Keluaran" initialRibbon="penjualan">
            <div className="flex flex-1 flex-col overflow-hidden bg-white">
                <form onSubmit={tampilData} className="flex flex-wrap items-center gap-4 border-b border-[#c5cfd9] bg-[#f4f6f9] p-2.5 text-[11.5px]">
                    <label>Periode : <input type="date" value={f.dari} onChange={(e) => setF({ ...f, dari: e.target.value })} className={inp} /> s/d <input type="date" value={f.sampai} onChange={(e) => setF({ ...f, sampai: e.target.value })} className={inp} /></label>
                    <label className="flex cursor-pointer items-center gap-1.5">
                        <input type="checkbox" checked={f.kena_pajak_only} onChange={(e) => setF({ ...f, kena_pajak_only: e.target.checked })} />
                        <span>Tampil yang Kena Pajak saja</span>
                    </label>
                    <button type="submit" className={btn}>TAMPIL DATA</button>
                    <button type="button" onClick={() => { window.location.href = csvUrl; }} className={btn}>PROSES EXPORT CSV</button>
                </form>

                <div className="flex-1 overflow-auto">
                    <table className="w-full border-collapse text-[11.5px]">
                        <thead className="sticky top-0 bg-[#dfe6ee]">
                            <tr>{['No Transaksi', 'Tanggal', 'Pelanggan', 'NPWP', 'Alamat', 'Email', 'No Faktur Pajak', 'PPN', 'Total'].map((h) => <th key={h} className="border border-[#c5cfd9] px-2 py-1 text-left">{h}</th>)}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} className="border-b border-[#eef1f5] hover:bg-[#f6f9fd]">
                                    <td className="px-2 py-1 font-mono">{r.no_transaksi}</td>
                                    <td className="px-2 py-1">{r.tanggal}</td>
                                    <td className="px-2 py-1">{r.customer?.nama}</td>
                                    <td className="px-2 py-1 font-mono">{r.customer?.npwp || '-'}</td>
                                    <td className="px-2 py-1">{r.customer?.alamat || '-'}</td>
                                    <td className="px-2 py-1">{r.customer?.email || '-'}</td>
                                    <td className="px-2 py-1 font-mono">{r.no_faktur_pajak || '-'}</td>
                                    <td className="px-2 py-1 text-right">{rp(r.pajak_nominal)}</td>
                                    <td className="px-2 py-1 text-right font-semibold">{rp(r.total)}</td>
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan={9} className="p-6 text-center text-[#64748b]">Tidak ada data faktur pajak keluaran.</td></tr>}
                        </tbody>
                    </table>
                </div>
            </div>
        </RibbonLayout>
    );
}
