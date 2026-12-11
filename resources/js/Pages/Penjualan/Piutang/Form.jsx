import React, { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import { rp } from '../../Pembelian/Shared/money';

const inp = 'border border-[#9aa7b8] bg-white px-1.5 py-0.5 text-[11.5px] focus:border-[#4b78a8] focus:outline-none';
const btn = 'rounded-[2px] border border-[#9aa7b8] bg-gradient-to-b from-[#fefefe] to-[#e4e9ef] px-2.5 py-1 text-[11.5px] hover:border-[#6a90b8]';

export default function PiutangForm({ doc, nextNo, customers, banks = [], eMoneys = [] }) {
    const { errors = {} } = usePage().props;
    const isEdit = Boolean(doc?.id);
    const today = new Date().toISOString().slice(0, 10);

    const [h, setH] = useState({
        tanggal: doc?.tanggal || today,
        customer_id: doc?.customer_id || customers[0]?.id || '',
        cara_bayar: doc?.cara_bayar || 'TUNAI',
        bank_id: doc?.bank_id || '',
        e_money_id: doc?.e_money_id || '',
        no_bg: doc?.no_bg || '',
        tgl_jatuh_tempo_bg: doc?.tgl_jatuh_tempo_bg || today,
        keterangan: doc?.keterangan || '',
    });

    const [rows, setRows] = useState([]);
    const setF = (k, v) => setH((p) => ({ ...p, [k]: v }));

    useEffect(() => {
        if (!h.customer_id) return setRows([]);
        fetch(`/penjualan/lookup/faktur?customer_id=${h.customer_id}&piutang=1`)
            .then((r) => r.json())
            .then((open) => {
                const prev = Object.fromEntries((doc?.items || []).map((i) => [i.sale_id, Number(i.jumlah)]));
                const merged = open.map((s) => ({ ...s, jumlah: prev[s.id] ?? 0 }));
                (doc?.items || []).forEach((i) => {
                    if (!merged.some((m) => m.id === i.sale_id)) {
                        merged.push({ ...i.sale, bisa_dibayar: Number(i.jumlah), jumlah: Number(i.jumlah) });
                    }
                });
                setRows(merged);
            });
    }, [h.customer_id]);

    const total = rows.reduce((s, r) => s + Number(r.jumlah || 0), 0);

    const submit = (e) => {
        e.preventDefault();
        const payload = {
            ...h,
            allocations: rows.filter((r) => Number(r.jumlah) > 0).map((r) => ({ sale_id: r.id, jumlah: r.jumlah })),
        };
        if (isEdit) {
            router.put(`/penjualan/piutang/${doc.id}`, payload);
        } else {
            router.post('/penjualan/piutang', payload);
        }
    };

    return (
        <RibbonLayout title="Pembayaran Piutang" activeWorkspaceTab="Pembayaran Piutang" initialRibbon="penjualan" shortcutHints="[F11] : Simpan, [ESC] : Batal">
            <form onSubmit={submit} className="flex flex-1 flex-col overflow-hidden bg-[#f4f6f9]">
                {Object.keys(errors).length > 0 && (
                    <div className="border-b border-red-300 bg-red-50 px-3 py-1 text-[11.5px] text-red-700">
                        {Object.values(errors).flat().join(' • ')}
                    </div>
                )}

                <div className="grid grid-cols-1 gap-x-4 gap-y-1.5 border-b border-[#c5cfd9] bg-[#eef2f6] p-2.5 text-[11.5px] md:grid-cols-3">
                    <label className="flex items-center gap-2"><span className="w-24 text-right">No Transaksi :</span><input readOnly value={doc?.no_transaksi || nextNo || 'AUTO'} className={`${inp} w-44 bg-[#e9edf2] font-mono`} /></label>
                    <label className="flex items-center gap-2"><span className="w-24 text-right">Tanggal :</span><input type="date" value={h.tanggal} onChange={(e) => setF('tanggal', e.target.value)} className={`${inp} w-40`} /></label>
                    <label className="flex items-center gap-2"><span className="w-24 text-right">Pelanggan :</span><select disabled={isEdit} value={h.customer_id} onChange={(e) => setF('customer_id', e.target.value)} className={`${inp} flex-1`}><option value="">- pilih -</option>{customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}</select></label>
                    <label className="flex items-center gap-2"><span className="w-24 text-right">Cara Bayar :</span><select value={h.cara_bayar} onChange={(e) => setF('cara_bayar', e.target.value)} className={`${inp} w-36`}>{['TUNAI', 'TRANSFER', 'EMONEY', 'BG_CEK'].map((c) => <option key={c} value={c}>{c}</option>)}</select></label>
                    {['TRANSFER', 'BG_CEK'].includes(h.cara_bayar) && <label className="flex items-center gap-2"><span className="w-24 text-right">Bank :</span><select value={h.bank_id} onChange={(e) => setF('bank_id', e.target.value)} className={`${inp} w-44`}><option value="">-</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                    {h.cara_bayar === 'EMONEY' && <label className="flex items-center gap-2"><span className="w-24 text-right">E-Money :</span><select value={h.e_money_id} onChange={(e) => setF('e_money_id', e.target.value)} className={`${inp} w-44`}><option value="">-</option>{eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                    {h.cara_bayar === 'BG_CEK' && <>
                        <label className="flex items-center gap-2"><span className="w-24 text-right">No BG/Cek :</span><input value={h.no_bg} onChange={(e) => setF('no_bg', e.target.value)} className={`${inp} w-40`} /></label>
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Tgl JT BG :</span><input type="date" value={h.tgl_jatuh_tempo_bg} onChange={(e) => setF('tgl_jatuh_tempo_bg', e.target.value)} className={`${inp} w-40`} /></label>
                    </>}
                    <label className="flex items-center gap-2 md:col-span-2"><span className="w-24 text-right">Keterangan :</span><input value={h.keterangan} onChange={(e) => setF('keterangan', e.target.value)} className={`${inp} flex-1`} /></label>
                </div>

                <div className="flex-1 overflow-auto bg-white">
                    <table className="w-full border-collapse text-[11.5px]">
                        <thead className="sticky top-0 bg-[#dfe6ee]">
                            <tr>{['No Faktur', 'Tanggal', 'Jatuh Tempo', 'Total', 'Retur', 'Terbayar', 'Sisa', 'Bayar Sekarang', ''].map((t, i) => <th key={i} className="border border-[#c5cfd9] px-2 py-1 text-left">{t}</th>)}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r, i) => (
                                <tr key={r.id} className="hover:bg-[#f6f9fd]">
                                    <td className="border border-[#e2e7ed] px-2 font-mono">{r.no_transaksi}</td>
                                    <td className="border border-[#e2e7ed] px-2">{r.tanggal}</td>
                                    <td className="border border-[#e2e7ed] px-2">{r.jatuh_tempo || '-'}</td>
                                    <td className="border border-[#e2e7ed] px-2 text-right">{rp(r.total)}</td>
                                    <td className="border border-[#e2e7ed] px-2 text-right">{rp(r.retur_total)}</td>
                                    <td className="border border-[#e2e7ed] px-2 text-right">{rp(r.terbayar)}</td>
                                    <td className="border border-[#e2e7ed] px-2 text-right font-semibold">{rp(r.bisa_dibayar)}</td>
                                    <td className="w-36 border border-[#e2e7ed] p-0.5"><input type="number" step="0.01" min="0" max={r.bisa_dibayar} value={r.jumlah} onChange={(e) => setRows((p) => p.map((x, idx) => (idx === i ? { ...x, jumlah: e.target.value } : x)))} className="w-full px-1 py-0.5 text-right focus:outline-none" /></td>
                                    <td className="w-16 border border-[#e2e7ed] text-center"><button type="button" onClick={() => setRows((p) => p.map((x, idx) => (idx === i ? { ...x, jumlah: x.bisa_dibayar } : x)))} className="text-[11px] text-blue-700 underline">Lunas</button></td>
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan={9} className="p-6 text-center text-[#64748b]">Tidak ada faktur piutang terbuka untuk pelanggan ini.</td></tr>}
                        </tbody>
                    </table>
                </div>

                <div className="flex items-center justify-between border-t border-[#c5cfd9] bg-[#eef2f6] px-3 py-1.5">
                    <div className="flex gap-2">
                        <button type="submit" className={`${btn} font-semibold`}>Simpan</button>
                        {isEdit && <button type="button" onClick={() => window.open(`/penjualan/piutang/${doc.id}/cetak`, '_blank')} className={btn}>Cetak</button>}
                        <button type="button" onClick={() => router.visit('/penjualan/piutang')} className={btn}>Kembali</button>
                    </div>
                    <div className="text-[13px] font-bold">Total Bayar : Rp {rp(total)}</div>
                </div>
            </form>
        </RibbonLayout>
    );
}
