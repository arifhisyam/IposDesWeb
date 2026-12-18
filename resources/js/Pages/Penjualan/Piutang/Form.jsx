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

    const [sel, setSel] = useState(null);
    const [lunas, setLunas] = useState(false);
    const toggleLunas = (on) => { setLunas(on); setRows((p) => p.map((x) => ({ ...x, jumlah: on ? x.bisa_dibayar : 0 }))); };
    const caraOpts = [['TUNAI', 'Tunai'], ['BG_CEK', 'Cek/BG']];
    if (!caraOpts.some(([v]) => v === h.cara_bayar)) caraOpts.push([h.cara_bayar, h.cara_bayar]);
    const lbl = 'w-24 shrink-0 whitespace-nowrap text-right';
    const ro = `${inp} bg-[#e9edf2]`;
    const cell = 'border border-[#e2e7ed] px-2 whitespace-nowrap';
    const cust = customers.find((c) => String(c.id) === String(h.customer_id));

    return (
        <RibbonLayout title="Pembayaran Piutang" activeWorkspaceTab="Pembayaran Piutang" initialRibbon="penjualan" shortcutHints="[F11] : Simpan, [ESC] : Batal">
            <form onSubmit={submit} className="flex flex-1 flex-col overflow-hidden bg-[#f4f6f9]">
                {Object.keys(errors).length > 0 && (
                    <div className="border-b border-red-300 bg-red-50 px-3 py-1 text-[11.5px] text-red-700">{Object.values(errors).flat().join(' • ')}</div>
                )}

                <div className="grid grid-cols-1 gap-x-6 gap-y-1.5 border-b border-[#c5cfd9] bg-[#eef2f6] p-2.5 text-[11.5px] md:grid-cols-[1.3fr_1fr_0.8fr]">
                    <div className="space-y-1.5">
                        <label className="flex items-center gap-2"><span className={lbl}>No Transaksi :</span><input readOnly value={doc?.no_transaksi || nextNo || 'AUTO'} className={`${ro} w-44 font-mono`} /></label>
                        <label className="flex items-center gap-2"><span className={lbl}>Pelanggan :</span>
                            <select disabled={isEdit} value={h.customer_id} onChange={(e) => setF('customer_id', e.target.value)} className={`${inp} min-w-0 flex-1`}><option value="">- pilih -</option>{customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}</select>
                        </label>
                        <label className="flex items-center gap-2"><span className={lbl}>Nama :</span><input readOnly value={cust?.nama || ''} className={`${ro} flex-1`} /></label>
                    </div>
                    <div className="space-y-1.5">
                        <label className="flex items-center gap-2"><span className={lbl}>Cara Bayar :</span><select value={h.cara_bayar} onChange={(e) => setF('cara_bayar', e.target.value)} className={`${inp} w-36`}>{caraOpts.map(([v, t]) => <option key={v} value={v}>{t}</option>)}</select></label>
                        {h.cara_bayar === 'BG_CEK' ? (<>
                            <label className="flex items-center gap-2"><span className={lbl}>Nomor :</span><input value={h.no_bg} onChange={(e) => setF('no_bg', e.target.value)} className={`${inp} w-40`} /></label>
                            <label className="flex items-center gap-2"><span className={lbl}>Tgl JT BG :</span><input type="date" value={h.tgl_jatuh_tempo_bg} onChange={(e) => setF('tgl_jatuh_tempo_bg', e.target.value)} className={`${inp} w-40`} /></label>
                        </>) : (<div className="h-[52px]" />)}
                        {['TRANSFER', 'BG_CEK'].includes(h.cara_bayar) && <label className="flex items-center gap-2"><span className={lbl}>Bank :</span><select value={h.bank_id} onChange={(e) => setF('bank_id', e.target.value)} className={`${inp} w-44`}><option value="">-</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                        {h.cara_bayar === 'EMONEY' && <label className="flex items-center gap-2"><span className={lbl}>E-Money :</span><select value={h.e_money_id} onChange={(e) => setF('e_money_id', e.target.value)} className={`${inp} w-44`}><option value="">-</option>{eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                    </div>
                    <div className="space-y-1.5">
                        <label className="flex items-center gap-2"><span className={lbl}>Tanggal :</span><input type="date" value={h.tanggal} onChange={(e) => setF('tanggal', e.target.value)} className={`${inp} w-36`} /></label>
                        <label className="flex items-center gap-2"><span className={lbl}>User :</span><input readOnly value={doc?.creator?.username || ''} className={`${ro} w-36`} /></label>
                    </div>
                </div>

                <div className="flex-1 overflow-auto bg-white">
                    <table className="w-full border-collapse text-[11.5px]">
                        <thead className="sticky top-0 bg-[#dfe6ee]">
                            <tr>{[['No Transaksi', 'left'], ['Tanggal', 'left'], ['Tanggal JT', 'left'], ['Sisa', 'right'], ['Potongan', 'right'], ['Total', 'right'], ['Jumlah Bayar', 'right']].map(([t, a]) => <th key={t} className={`border border-[#c5cfd9] px-2 py-1 whitespace-nowrap text-${a}`}>{t}</th>)}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r, i) => (
                                <tr key={r.id} onClick={() => setSel(i)} className={sel === i ? 'bg-[#cfe3f7]' : 'hover:bg-[#f6f9fd]'}>
                                    <td className={`${cell} font-mono`}>{r.no_transaksi}</td>
                                    <td className={cell}>{r.tanggal}</td>
                                    <td className={cell}>{r.jatuh_tempo || '-'}</td>
                                    <td className={`${cell} text-right`}>{rp(r.bisa_dibayar)}</td>
                                    <td className={`${cell} text-right`}>{rp(0)}</td>
                                    <td className={`${cell} text-right`}>{rp(r.bisa_dibayar)}</td>
                                    <td className="w-36 border border-[#e2e7ed] p-0.5"><input type="number" step="0.01" min="0" max={r.bisa_dibayar} value={r.jumlah} onChange={(e) => setRows((p) => p.map((x, idx) => (idx === i ? { ...x, jumlah: e.target.value } : x)))} className="w-full bg-transparent px-1 py-0.5 text-right focus:outline-none" /></td>
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan={7} className="p-6 text-center text-[#64748b]">Tidak ada faktur piutang terbuka untuk pelanggan ini.</td></tr>}
                        </tbody>
                    </table>
                </div>

                <div className="flex items-start justify-between gap-4 border-t border-[#c5cfd9] bg-[#eef2f6] px-3 py-2 text-[11.5px]">
                    <div className="flex flex-1 items-start gap-2">
                        <button type="button" disabled={sel === null} onClick={() => { setRows((p) => p.map((x, idx) => (idx === sel ? { ...x, jumlah: 0 } : x))); }} className={`${btn} disabled:opacity-50`}>Hapus Detail</button>
                        <label className="flex flex-1 items-start gap-2"><span className="whitespace-nowrap pt-1">Keterangan :</span><textarea rows={2} value={h.keterangan} onChange={(e) => setF('keterangan', e.target.value)} className={`${inp} flex-1`} /></label>
                    </div>
                    <div className="text-right">
                        <div className="text-[13px] font-bold">Total Bayar : {rp(total)}</div>
                        <label className="mt-1 inline-flex items-center gap-1 font-bold text-red-700"><span>Lunas :</span><input type="checkbox" checked={lunas} onChange={(e) => toggleLunas(e.target.checked)} /></label>
                    </div>
                </div>

                <div className="flex items-center justify-between border-t border-[#c5cfd9] bg-[#e4e9ef] px-3 py-1.5">
                    <div className="flex gap-2">
                        <button type="button" onClick={() => router.visit('/penjualan/piutang/baru')} className={btn}>Tambah</button>
                        <button type="submit" className={`${btn} font-semibold`}>Simpan</button>
                        <button type="button" onClick={() => router.visit('/penjualan/piutang')} className={btn}>Batal</button>
                        <button type="button" disabled={!isEdit} onClick={() => window.open(`/penjualan/piutang/${doc.id}/cetak`, '_blank')} className={`${btn} disabled:opacity-50`}>Cetak</button>
                    </div>
                    <button type="button" onClick={() => router.visit('/penjualan/piutang')} className={btn}>Tutup</button>
                </div>
            </form>
        </RibbonLayout>
    );
}
