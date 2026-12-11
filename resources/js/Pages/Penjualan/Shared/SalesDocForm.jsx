import React, { useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import { discountFactor, num, rp } from '../../Pembelian/Shared/money';

const inp = 'border border-[#9aa7b8] bg-white px-1.5 py-0.5 text-[11.5px] focus:border-[#4b78a8] focus:outline-none';
const btn = 'rounded-[2px] border border-[#9aa7b8] bg-gradient-to-b from-[#fefefe] to-[#e4e9ef] px-2.5 py-1 text-[11.5px] hover:border-[#6a90b8]';
const emptyLine = () => ({ key: Math.random(), item_id: '', kode: '', nama: '', unit_id: '', units: [], qty: 1, harga: 0, diskon: '', is_serial: false, serials: [], ref_id: null });

export default function SalesDocForm({ mode, title, basePath, ribbonTab, doc, nextNo, customers, salespeople = [], warehouses, banks = [], eMoneys = [] }) {
    const { errors = {} } = usePage().props;
    const isEdit = Boolean(doc?.id);
    const today = new Date().toISOString().slice(0, 10);

    const [h, setH] = useState({
        tanggal: doc?.tanggal || today,
        tgl_kirim: doc?.tgl_kirim || today,
        customer_id: doc?.customer_id || customers[0]?.id || '',
        salesperson_id: doc?.salesperson_id || '',
        warehouse_id: doc?.warehouse_id || warehouses[0]?.id || '',
        sales_order_id: doc?.sales_order_id || '',
        sale_id: doc?.sale_id || '',
        no_faktur_pajak: doc?.no_faktur_pajak || '',
        keterangan: doc?.keterangan || '',
        potongan: doc?.potongan ?? 0,
        pajak_persen: doc?.pajak_persen ?? 0,
        biaya_lain: doc?.biaya_lain ?? 0,
        cara_bayar: doc?.cara_bayar || 'TUNAI',
        tempo_hari: doc?.tempo_hari ?? 0,
        bayar: doc?.bayar ?? '',
        bank_id: '',
        e_money_id: '',
        no_bg: '',
        tgl_jatuh_tempo_bg: today,
    });

    const [lines, setLines] = useState(() => doc?.items?.length
        ? doc.items.map((i) => ({
            key: i.id,
            item_id: i.item_id,
            kode: i.item?.kode,
            nama: i.item?.nama,
            unit_id: i.unit_id,
            units: i.unit ? [{ unit_id: i.unit_id, nama: i.unit.kode }] : [],
            qty: Number(i.qty),
            harga: Number(i.harga),
            diskon: i.diskon || '',
            is_serial: Boolean(i.item?.is_serial),
            serials: i.serials || [],
            ref_id: i.sales_order_item_id || i.sale_item_id || null,
        }))
        : [emptyLine()]);

    const [pop, setPop] = useState(null);
    const [refList, setRefList] = useState([]);
    const [snIdx, setSnIdx] = useState(null);

    const setF = (k, v) => setH((p) => ({ ...p, [k]: v }));
    const setL = (i, patch) => setLines((p) => p.map((r, x) => (x === i ? { ...r, ...patch } : r)));

    const lineSub = (r) => Math.round(Number(r.qty || 0) * Number(r.harga || 0) * discountFactor(r.diskon) * 100) / 100;
    const subtotal = useMemo(() => lines.reduce((s, r) => s + lineSub(r), 0), [lines]);
    const total = useMemo(() => {
        const pot = Math.min(Number(h.potongan || 0), subtotal);
        const tax = Math.round((subtotal - pot) * Number(h.pajak_persen || 0)) / 100;
        return Math.max(0, Math.round((subtotal - pot + tax + Number(h.biaya_lain || 0)) * 100) / 100);
    }, [subtotal, h.potongan, h.pajak_persen, h.biaya_lain]);

    const searchItem = async (i, q) => {
        setL(i, { kode: q });
        const cust = customers.find((c) => String(c.id) === String(h.customer_id));
        const cg = cust?.customer_group_id ? `&customer_group_id=${cust.customer_group_id}` : '';
        const res = await fetch(`/penjualan/lookup/item?q=${encodeURIComponent(q)}${cg}`);
        setPop({ idx: i, results: await res.json() });
    };

    const choose = (i, it) => {
        setL(i, {
            item_id: it.id,
            kode: it.kode,
            nama: it.nama,
            units: it.units,
            unit_id: it.base_unit_id,
            harga: mode === 'retur' ? lines[i].harga : Number(it.resolved_price ?? it.harga_jual_default ?? 0),
            diskon: mode === 'retur' ? lines[i].diskon : (it.resolved_discount || ''),
            is_serial: Boolean(it.is_serial),
            serials: [],
        });
        setPop(null);
    };

    const loadRefList = async () => {
        if (!h.customer_id) return;
        const url = mode === 'jual' ? `/penjualan/lookup/so?customer_id=${h.customer_id}` : `/penjualan/lookup/faktur?customer_id=${h.customer_id}`;
        const res = await fetch(url);
        setRefList(await res.json());
    };

    const pullRef = async (id) => {
        const url = mode === 'jual' ? `/penjualan/lookup/so/${id}` : `/penjualan/lookup/faktur/${id}`;
        const d = await (await fetch(url)).json();
        const hdr = d.so || d.sale;
        setH((p) => ({
            ...p,
            warehouse_id: hdr.warehouse_id,
            salesperson_id: hdr.salesperson_id ?? p.salesperson_id,
            sales_order_id: d.so ? hdr.id : '',
            sale_id: d.sale ? hdr.id : '',
            potongan: hdr.potongan ?? 0,
            pajak_persen: hdr.pajak_persen ?? 0,
            biaya_lain: hdr.biaya_lain ?? 0,
        }));
        setLines(d.lines.map((l) => ({
            key: Math.random(),
            ...l,
            units: [{ unit_id: l.unit_id, nama: l.unit_nama }],
        })));
        setRefList([]);
    };

    const submit = (e) => {
        e.preventDefault();
        const payload = {
            ...h,
            bayar: h.cara_bayar === 'KREDIT' ? 0 : (h.bayar === '' ? total : h.bayar),
            lines: lines.filter((l) => l.item_id).map((l) => ({
                item_id: l.item_id,
                unit_id: l.unit_id,
                qty: l.qty,
                harga: l.harga,
                diskon: l.diskon || null,
                ref_id: l.ref_id || null,
                serials: l.serials,
            })),
        };
        if (isEdit) {
            router.put(`${basePath}/${doc.id}`, payload);
        } else {
            router.post(basePath, payload);
        }
    };

    const snLine = snIdx !== null ? lines[snIdx] : null;

    return (
        <RibbonLayout title={title} activeWorkspaceTab={title} initialRibbon="penjualan" shortcutHints="[F11] : Simpan, [ESC] : Batal">
            <form onSubmit={submit} className="flex flex-1 flex-col overflow-hidden bg-[#f4f6f9]">
                {Object.keys(errors).length > 0 && (
                    <div className="border-b border-red-300 bg-red-50 px-3 py-1 text-[11.5px] text-red-700">
                        {Object.values(errors).flat().join(' • ')}
                    </div>
                )}

                <div className="grid grid-cols-1 gap-x-4 gap-y-1.5 border-b border-[#c5cfd9] bg-[#eef2f6] p-2.5 text-[11.5px] md:grid-cols-3">
                    <label className="flex items-center gap-2"><span className="w-24 text-right">No Transaksi :</span><input readOnly value={doc?.no_transaksi || nextNo || 'AUTO'} className={`${inp} w-44 bg-[#e9edf2] font-mono`} /></label>
                    <label className="flex items-center gap-2"><span className="w-24 text-right">Tanggal :</span><input type="date" value={h.tanggal} onChange={(e) => setF('tanggal', e.target.value)} className={`${inp} w-40`} /></label>
                    <label className="flex items-center gap-2"><span className="w-24 text-right">Gudang :</span><select value={h.warehouse_id} onChange={(e) => setF('warehouse_id', e.target.value)} className={`${inp} w-44`}>{warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode} - {w.nama}</option>)}</select></label>

                    <label className="flex items-center gap-2">
                        <span className="w-24 text-right">Pelanggan :</span>
                        <select value={h.customer_id} onChange={(e) => {
                            const cust = customers.find((c) => String(c.id) === e.target.value);
                            setH((p) => ({ ...p, customer_id: e.target.value, tempo_hari: cust?.jatuh_tempo_hari || p.tempo_hari }));
                        }} className={`${inp} flex-1`}>
                            <option value="">- pilih -</option>
                            {customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}
                        </select>
                    </label>

                    {mode !== 'retur' && (
                        <label className="flex items-center gap-2">
                            <span className="w-24 text-right">Sales :</span>
                            <select value={h.salesperson_id} onChange={(e) => setF('salesperson_id', e.target.value)} className={`${inp} w-40`}>
                                <option value="">- Umum -</option>
                                {salespeople.map((s) => <option key={s.id} value={s.id}>{s.kode} - {s.nama}</option>)}
                            </select>
                        </label>
                    )}

                    {mode === 'so' && <label className="flex items-center gap-2"><span className="w-24 text-right">Tgl Kirim :</span><input type="date" value={h.tgl_kirim} onChange={(e) => setF('tgl_kirim', e.target.value)} className={`${inp} w-40`} /></label>}
                    {mode === 'jual' && <label className="flex items-center gap-2"><span className="w-24 text-right">No Faktur Pajak :</span><input value={h.no_faktur_pajak} onChange={(e) => setF('no_faktur_pajak', e.target.value)} className={`${inp} w-44 font-mono`} /></label>}

                    {(mode === 'jual' || mode === 'retur') && (
                        <div className="flex items-center gap-2">
                            <span className="w-24 text-right">{mode === 'jual' ? 'Tarik SO :' : 'Faktur Jual :'}</span>
                            <button type="button" onClick={loadRefList} className={btn}>Pilih {mode === 'jual' ? 'SO' : 'Faktur'}</button>
                        </div>
                    )}
                </div>

                {refList.length > 0 && (
                    <div className="border-b border-[#9aa7b8] bg-[#fffde7] p-2 text-[11.5px]">
                        <div className="mb-1 flex justify-between font-semibold">
                            <span>Pilih dokumen referensi:</span>
                            <button type="button" onClick={() => setRefList([])} className="text-red-600">Tutup</button>
                        </div>
                        <div className="flex flex-wrap gap-1.5">
                            {refList.map((r) => (
                                <button key={r.id} type="button" onClick={() => pullRef(r.id)} className={btn}>
                                    {r.no_transaksi} ({r.tanggal}) — {rp(r.total)}
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                <div className="relative flex-1 overflow-auto bg-white">
                    <table className="w-full border-collapse text-[11.5px]">
                        <thead className="sticky top-0 bg-[#dfe6ee] text-[#1f2937]">
                            <tr>{['#', 'Kode Item', 'Nama Item', 'Qty', 'Satuan', 'Harga', 'Diskon (%)', 'Subtotal', 'Serial', ''].map((t, i) => <th key={i} className="border border-[#c5cfd9] px-2 py-1 text-left font-semibold">{t}</th>)}</tr>
                        </thead>
                        <tbody>
                            {lines.map((l, i) => (
                                <tr key={l.key} className="hover:bg-[#f6f9fd]">
                                    <td className="border border-[#e2e7ed] px-2 text-center text-[#64748b]">{i + 1}</td>
                                    <td className="w-36 border border-[#e2e7ed] p-0.5"><input value={l.kode} onChange={(e) => searchItem(i, e.target.value)} placeholder="Cari kode/nama" className="w-full px-1 py-0.5 focus:bg-[#fffde7] focus:outline-none" /></td>
                                    <td className="border border-[#e2e7ed] px-2">{l.nama}</td>
                                    <td className="w-20 border border-[#e2e7ed] p-0.5"><input type="number" step="0.01" min="0" value={l.qty} onChange={(e) => setL(i, { qty: e.target.value })} className="w-full px-1 py-0.5 text-right focus:outline-none" /></td>
                                    <td className="w-24 border border-[#e2e7ed] p-0.5"><select value={l.unit_id} onChange={(e) => setL(i, { unit_id: e.target.value })} className="w-full bg-transparent py-0.5">{l.units.map((u) => <option key={u.unit_id} value={u.unit_id}>{u.nama}</option>)}</select></td>
                                    <td className="w-28 border border-[#e2e7ed] p-0.5"><input type="number" step="0.01" min="0" value={l.harga} onChange={(e) => setL(i, { harga: e.target.value })} className="w-full px-1 py-0.5 text-right focus:outline-none" /></td>
                                    <td className="w-24 border border-[#e2e7ed] p-0.5"><input value={l.diskon} onChange={(e) => setL(i, { diskon: e.target.value })} placeholder="10+5" className="w-full px-1 py-0.5 text-right focus:outline-none" /></td>
                                    <td className="w-32 border border-[#e2e7ed] px-2 text-right font-medium">{rp(lineSub(l))}</td>
                                    <td className="w-20 border border-[#e2e7ed] text-center">{l.is_serial && <button type="button" onClick={() => setSnIdx(i)} className="text-[11px] text-blue-700 underline">SN ({l.serials.length})</button>}</td>
                                    <td className="w-8 border border-[#e2e7ed] text-center"><button type="button" onClick={() => setLines((p) => (p.length > 1 ? p.filter((_, x) => x !== i) : [emptyLine()]))} className="text-red-600">×</button></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <button type="button" onClick={() => setLines((p) => [...p, emptyLine()])} className={`${btn} m-2`}>+ Tambah Baris</button>

                    {pop && pop.results.length > 0 && (
                        <div className="fixed left-48 top-52 z-40 max-h-60 w-96 overflow-auto border border-[#6a90b8] bg-white shadow-lg">
                            <div className="flex justify-between bg-[#dce6f2] px-2 py-1 text-[11px] font-semibold"><span>Pilih Item</span><button type="button" onClick={() => setPop(null)}>×</button></div>
                            {pop.results.map((it) => <div key={it.id} onClick={() => choose(pop.idx, it)} className="cursor-pointer px-2 py-1 hover:bg-[#cfe3fb]">{it.kode} — {it.nama} <span className="float-right font-mono text-[#475569]">{rp(it.resolved_price ?? it.harga_jual_default)}</span></div>)}
                        </div>
                    )}
                </div>

                <div className="grid grid-cols-1 gap-4 border-t border-[#c5cfd9] bg-[#eef2f6] p-2.5 text-[11.5px] md:grid-cols-2">
                    <div className="space-y-1.5">
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Keterangan :</span><input value={h.keterangan} onChange={(e) => setF('keterangan', e.target.value)} className={`${inp} flex-1`} /></label>
                        {mode === 'jual' && (
                            <div className="flex flex-wrap items-center gap-2">
                                <label className="flex items-center gap-2"><span className="w-24 text-right">Cara Bayar :</span>
                                    <select value={h.cara_bayar} onChange={(e) => setF('cara_bayar', e.target.value)} className={`${inp} w-32`}>
                                        {['TUNAI', 'KREDIT', 'TRANSFER', 'EMONEY', 'BG_CEK'].map((c) => <option key={c} value={c}>{c}</option>)}
                                    </select>
                                </label>
                                {h.cara_bayar === 'KREDIT' && <label className="flex items-center gap-1">Tempo (hari): <input type="number" value={h.tempo_hari} onChange={(e) => setF('tempo_hari', e.target.value)} className={`${inp} w-16 text-right`} /></label>}
                                {h.cara_bayar !== 'KREDIT' && <label className="flex items-center gap-1">Bayar: <input type="number" value={h.bayar} placeholder={total} onChange={(e) => setF('bayar', e.target.value)} className={`${inp} w-28 text-right`} /></label>}
                                {['TRANSFER', 'BG_CEK'].includes(h.cara_bayar) && <label className="flex items-center gap-2"><span className="w-16 text-right">Bank :</span><select value={h.bank_id} onChange={(e) => setF('bank_id', e.target.value)} className={`${inp} w-36`}><option value="">-</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                                {h.cara_bayar === 'EMONEY' && <label className="flex items-center gap-2"><span className="w-16 text-right">E-Money :</span><select value={h.e_money_id} onChange={(e) => setF('e_money_id', e.target.value)} className={`${inp} w-36`}><option value="">-</option>{eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                                {h.cara_bayar === 'BG_CEK' && <>
                                    <label className="flex items-center gap-1">No BG: <input value={h.no_bg} onChange={(e) => setF('no_bg', e.target.value)} className={`${inp} w-28`} /></label>
                                    <label className="flex items-center gap-1">JT BG: <input type="date" value={h.tgl_jatuh_tempo_bg} onChange={(e) => setF('tgl_jatuh_tempo_bg', e.target.value)} className={inp} /></label>
                                </>}
                            </div>
                        )}
                    </div>

                    <div className="ml-auto w-full max-w-xs space-y-1">
                        <div className="flex justify-between"><span>Sub Total :</span><span className="font-semibold">{rp(subtotal)}</span></div>
                        {mode !== 'retur' && <>
                            <div className="flex items-center justify-between"><span>Potongan :</span><input type="number" min="0" value={h.potongan} onChange={(e) => setF('potongan', e.target.value)} className={`${inp} w-28 text-right`} /></div>
                            <div className="flex items-center justify-between"><span>Pajak (%) :</span><input type="number" min="0" max="100" value={h.pajak_persen} onChange={(e) => setF('pajak_persen', e.target.value)} className={`${inp} w-28 text-right`} /></div>
                            <div className="flex items-center justify-between"><span>Biaya Lain :</span><input type="number" min="0" value={h.biaya_lain} onChange={(e) => setF('biaya_lain', e.target.value)} className={`${inp} w-28 text-right`} /></div>
                        </>}
                        <div className="flex justify-between border-t border-[#9aa7b8] pt-1 text-[13px] font-bold"><span>Total Akhir :</span><span>Rp {rp(total)}</span></div>
                    </div>
                </div>

                <div className="flex items-center justify-between border-t border-[#c5cfd9] bg-[#eef2f6] px-3 py-1.5">
                    <div className="flex gap-2">
                        <button type="submit" className={`${btn} font-semibold`}>Simpan</button>
                        {isEdit && <button type="button" onClick={() => window.open(`${basePath}/${doc.id}/cetak`, '_blank')} className={btn}>Cetak</button>}
                        <button type="button" onClick={() => router.visit(basePath)} className={btn}>Kembali</button>
                    </div>
                    <span className="text-[11px] text-[#475569]">{num(lines.filter((l) => l.item_id).length)} item</span>
                </div>
            </form>

            {snLine && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/30">
                    <div className="w-96 border border-[#6a90b8] bg-white p-3 shadow-xl">
                        <div className="mb-2 font-semibold">Nomor Serial: {snLine.kode}</div>
                        <textarea rows={5} value={(snLine.serials || []).join('\n')} onChange={(e) => setL(snIdx, { serials: e.target.value.split(/[\n,]+/).map((s) => s.trim()).filter(Boolean) })} placeholder="Satu nomor serial per baris" className={`${inp} w-full`} />
                        <div className="mt-2 flex justify-end"><button type="button" onClick={() => setSnIdx(null)} className={btn}>Selesai</button></div>
                    </div>
                </div>
            )}
        </RibbonLayout>
    );
}
