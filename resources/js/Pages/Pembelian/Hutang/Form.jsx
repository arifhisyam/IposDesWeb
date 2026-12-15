import React, { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout from '@/Components/Desktop/RibbonLayout';
import { num, rp, tgl, today } from '../Shared/money';

const inp = 'h-6 border border-[#9fb3c8] bg-white px-1';
const btn = 'rounded border border-[#b6c4d4] bg-gradient-to-b from-white to-[#e6edf5] px-3 py-1 text-[12px] hover:bg-[#fff8dc] disabled:opacity-40';

export default function Form({ doc, nextNo, kantor, suppliers, banks, eMoneys }) {
    const { errors } = usePage().props;
    const [h, setH] = useState({
        tanggal: doc?.tanggal ? String(doc.tanggal).slice(0, 10) : today(), supplier_id: doc?.supplier_id || '', cara_bayar: doc?.cara_bayar || 'TUNAI',
        bank_id: doc?.bank_id || '', e_money_id: doc?.e_money_id || '', no_bg: doc?.no_bg || '',
        tgl_jatuh_tempo_bg: doc?.tgl_jatuh_tempo_bg ? String(doc.tgl_jatuh_tempo_bg).slice(0, 10) : '', keterangan: doc?.keterangan || '',
    });
    const [invoices, setInvoices] = useState([]);
    const [pay, setPay] = useState(() => Object.fromEntries((doc?.items || []).map((i) => [i.purchase_id, Number(i.jumlah)])));
    const [busy, setBusy] = useState(false);
    const setF = (k, v) => setH((p) => ({ ...p, [k]: v }));

    useEffect(() => {
        if (!h.supplier_id) return setInvoices([]);
        fetch(`/pembelian/lookup/faktur?supplier_id=${h.supplier_id}&hutang=1`).then((r) => r.json()).then((rows) => {
            // saat edit, tambahkan kembali jumlah yang sudah dialokasikan oleh dokumen ini
            const own = Object.fromEntries((doc?.items || []).map((i) => [i.purchase_id, Number(i.jumlah)]));
            setInvoices(rows.map((r) => ({ ...r, bisa_dibayar: r.bisa_dibayar + (own[r.id] || 0) })));
        });
    }, [h.supplier_id]);

    const total = Object.values(pay).reduce((s, v) => s + num(v), 0);
    const submit = () => {
        setBusy(true);
        const allocations = Object.entries(pay).filter(([, v]) => num(v) > 0).map(([purchase_id, jumlah]) => ({ purchase_id: Number(purchase_id), jumlah: num(jumlah) }));
        const payload = { ...h, allocations };
        const opt = { onFinish: () => setBusy(false), preserveScroll: true };
        doc ? router.put(`/pembelian/hutang/${doc.id}`, payload, opt) : router.post('/pembelian/hutang', payload, opt);
    };
    const err = Object.values(errors || {})[0];

    return (
        <RibbonLayout title="Pembayaran Hutang - i P o s 4.0.9.0" initialRibbon="pembelian" activeWorkspaceTab="Pembayaran Hutang">
            <div className="flex flex-1 flex-col overflow-hidden bg-[#f4f7fb] p-2">
                <div className="grid grid-cols-2 gap-6 pb-2">
                    <div className="space-y-1">
                        <label className="flex items-center gap-2"><span className="w-24 text-right">No Transaksi :</span><input readOnly value={nextNo} className={`${inp} w-44 bg-[#eef2f6]`} /></label>
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Tanggal :</span><input type="date" value={h.tanggal} onChange={(e) => setF('tanggal', e.target.value)} className={`${inp} w-44`} /></label>
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Supplier :</span>
                            <select disabled={!!doc} value={h.supplier_id} onChange={(e) => { setF('supplier_id', e.target.value); setPay({}); }} className={`${inp} w-64`}>
                                <option value="">- pilih -</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.kode} - {s.nama}</option>)}</select></label>
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Keterangan :</span><input value={h.keterangan} onChange={(e) => setF('keterangan', e.target.value)} className={`${inp} w-80`} /></label>
                    </div>
                    <div className="space-y-1">
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Cara Bayar :</span>
                            <select value={h.cara_bayar} onChange={(e) => setF('cara_bayar', e.target.value)} className={`${inp} w-44`}>
                                <option value="TUNAI">Tunai</option><option value="TRANSFER">Transfer Bank</option><option value="EMONEY">E-Money</option><option value="BG_CEK">BG / Cek</option></select></label>
                        {['TRANSFER', 'BG_CEK'].includes(h.cara_bayar) && <label className="flex items-center gap-2"><span className="w-24 text-right">Bank :</span><select value={h.bank_id} onChange={(e) => setF('bank_id', e.target.value)} className={`${inp} w-44`}><option value="">-</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                        {h.cara_bayar === 'EMONEY' && <label className="flex items-center gap-2"><span className="w-24 text-right">E-Money :</span><select value={h.e_money_id} onChange={(e) => setF('e_money_id', e.target.value)} className={`${inp} w-44`}><option value="">-</option>{eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                        {h.cara_bayar === 'BG_CEK' && (<>
                            <label className="flex items-center gap-2"><span className="w-24 text-right">No BG/Cek :</span><input value={h.no_bg} onChange={(e) => setF('no_bg', e.target.value)} className={`${inp} w-44`} /></label>
                            <label className="flex items-center gap-2"><span className="w-24 text-right">Jth Tempo BG :</span><input type="date" value={h.tgl_jatuh_tempo_bg} onChange={(e) => setF('tgl_jatuh_tempo_bg', e.target.value)} className={`${inp} w-44`} /></label>
                            <div className="pl-24 text-[11px] text-[#64748b]">Hutang baru berkurang setelah status BG/Cek diubah menjadi Cair.</div></>)}
                    </div>
                </div>
                <div className="flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 bg-gradient-to-b from-white to-[#dfe8f2]"><tr>
                            {['No Faktur', 'Tanggal', 'Jatuh Tempo', 'Total', 'DP / Retur', 'Sudah Dibayar', 'Sisa Dapat Dibayar', 'Bayar', ''].map((c) => <th key={c} className="border border-[#c4d0de] px-2 py-1 font-normal">{c}</th>)}</tr></thead>
                        <tbody>
                            {invoices.map((p) => (
                                <tr key={p.id} className="border-b border-[#e5ebf2]">
                                    <td className="px-2">{p.no_transaksi}{p.is_saldo_awal && <span className="ml-1 rounded bg-[#e0e7ff] px-1 text-[10px] text-[#3730a3]">Saldo Awal{p.no_faktur_supplier ? ` ${p.no_faktur_supplier}` : ''}</span>}</td><td className="px-2">{tgl(p.tanggal)}</td><td className="px-2">{tgl(p.jatuh_tempo)}</td>
                                    <td className="px-2 text-right">{rp(p.total)}</td><td className="px-2 text-right">{rp(Number(p.retur_total) + Number(p.dp_po || 0))}</td><td className="px-2 text-right">{rp(p.terbayar)}</td>
                                    <td className="px-2 text-right">{rp(p.bisa_dibayar)}</td>
                                    <td className="w-36"><input type="number" step="any" value={pay[p.id] ?? ''} onChange={(e) => setPay((x) => ({ ...x, [p.id]: e.target.value }))} className={`${inp} w-full text-right`} /></td>
                                    <td className="w-16 text-center"><button className="text-[11px] underline" onClick={() => setPay((x) => ({ ...x, [p.id]: p.bisa_dibayar }))}>Lunasi</button></td>
                                </tr>
                            ))}
                            {!invoices.length && <tr><td colSpan={9} className="p-3 text-center text-[#64748b]">{h.supplier_id ? 'Tidak ada faktur dengan sisa hutang.' : 'Pilih supplier.'}</td></tr>}
                        </tbody>
                    </table>
                </div>
                {err && <div className="mt-1 border border-red-300 bg-red-50 px-2 py-1 text-red-700">{err}</div>}
                <div className="flex items-center gap-2 pt-2">
                    <button className={btn} disabled={busy || total <= 0} onClick={submit}>💾 Simpan</button>
                    <button className={btn} onClick={() => router.visit('/pembelian/hutang')}>Batal</button>
                    <span className="ml-auto">Total Bayar : <b className="inline-block w-40 border border-[#c4d0de] bg-[#eef2f6] px-1 text-right">{rp(total)}</b></span>
                    <button className={btn} onClick={() => router.visit('/pembelian/hutang')}>Tutup</button>
                </div>
            </div>
        </RibbonLayout>
    );
}
