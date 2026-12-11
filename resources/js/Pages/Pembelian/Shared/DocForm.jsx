import React, { useEffect, useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout from '@/Components/Desktop/RibbonLayout';
import { lineTotal, num, rp, today } from './money';

const CFG = {
    po: { title: 'Pesanan Pembelian', base: '/pembelian/po', tab: 'Daftar Pesanan' },
    beli: { title: 'Pembelian', base: '/pembelian/beli', tab: 'Pembelian' },
    retur: { title: 'Retur Pembelian', base: '/pembelian/retur', tab: 'Retur Pembelian' },
};
const emptyLine = () => ({ key: Math.random(), item_id: null, kode: '', nama: '', unit_id: '', units: [], qty: 1, harga: 0, diskon: '', is_serial: false, serials: [], ref_id: null });
const inp = 'h-6 border border-[#9fb3c8] bg-white px-1';
const btn = 'rounded border border-[#b6c4d4] bg-gradient-to-b from-white to-[#e6edf5] px-3 py-1 text-[12px] hover:bg-[#fff8dc] disabled:opacity-40';

export default function DocForm({ mode, doc, nextNo, kantor, suppliers, warehouses, banks = [], eMoneys = [], fromPo = null }) {
    const cfg = CFG[mode];
    const { errors, flash } = usePage().props;
    const d = doc || {};
    const [h, setH] = useState({
        tanggal: d.tanggal ? String(d.tanggal).slice(0, 10) : today(), tgl_kirim: d.tgl_kirim ? String(d.tgl_kirim).slice(0, 10) : '',
        supplier_id: d.supplier_id || '', warehouse_id: d.warehouse_id || warehouses[0]?.id || '', keterangan: d.keterangan || '',
        purchase_order_id: d.purchase_order_id || '', purchase_id: d.purchase_id || '',
        potongan: d.potongan || 0, pajak_persen: d.pajak_persen || 0, biaya_lain: d.biaya_lain || 0,
        tempo_hari: d.tempo_hari ?? 10, cara_bayar: d.cara_bayar || 'TUNAI', bayar: d.id ? d.bayar : '',
        bank_id: '', e_money_id: '', no_bg: '', tgl_jatuh_tempo_bg: '',
    });
    const [lines, setLines] = useState(() => (d.items?.length ? d.items.map((i) => ({
        key: i.id, item_id: i.item_id, kode: i.item?.kode, nama: i.item?.nama, unit_id: i.unit_id, units: [], qty: Number(i.qty),
        harga: Number(i.harga), diskon: i.diskon || '', is_serial: !!i.item?.is_serial, serials: i.serials || [],
        ref_id: mode === 'beli' ? i.purchase_order_item_id : mode === 'retur' ? i.purchase_item_id : null,
    })) : [emptyLine()]));
    const [pop, setPop] = useState(null); // {idx, results}
    const [refList, setRefList] = useState([]);
    const [busy, setBusy] = useState(false);
    const setF = (k, v) => setH((p) => ({ ...p, [k]: v }));
    const setL = (i, patch) => setLines((p) => p.map((l, x) => (x === i ? { ...l, ...patch } : l)));

    // muat daftar satuan untuk baris hasil edit
    useEffect(() => {
        lines.forEach((l, i) => {
            if (l.item_id && !l.units.length) {
                fetch(`/pembelian/lookup/item?q=${encodeURIComponent(l.kode)}`).then((r) => r.json())
                    .then((res) => { const m = res.find((x) => x.id === l.item_id); if (m) setL(i, { units: m.units }); });
            }
        });
        // eslint-disable-next-line
    }, []);

    // daftar PO terbuka / faktur sesuai supplier
    useEffect(() => {
        if (!h.supplier_id || mode === 'po') return setRefList([]);
        const url = mode === 'beli' ? `/pembelian/lookup/po?supplier_id=${h.supplier_id}` : `/pembelian/lookup/faktur?supplier_id=${h.supplier_id}`;
        fetch(url).then((r) => r.json()).then(setRefList);
    }, [h.supplier_id]);

    useEffect(() => { if (fromPo && mode === 'beli') pullRef(fromPo); /* eslint-disable-next-line */ }, []);

    const pullRef = async (id) => {
        if (!id) { setF(mode === 'beli' ? 'purchase_order_id' : 'purchase_id', ''); return; }
        const url = mode === 'beli' ? `/pembelian/lookup/po/${id}` : `/pembelian/lookup/faktur/${id}`;
        const res = await (await fetch(url)).json();
        const src = res.po || res.purchase;
        setH((p) => ({ ...p, supplier_id: src.supplier_id, warehouse_id: src.warehouse_id,
            ...(mode === 'beli' ? { purchase_order_id: id, potongan: src.potongan, pajak_persen: src.pajak_persen, biaya_lain: src.biaya_lain } : { purchase_id: id }) }));
        const ls = await Promise.all(res.lines.map(async (l) => {
            const m = (await (await fetch(`/pembelian/lookup/item?q=${encodeURIComponent(l.kode)}`)).json()).find((x) => x.id === l.item_id);
            return { ...emptyLine(), ...l, units: m?.units || [] };
        }));
        setLines(ls.length ? ls : [emptyLine()]);
    };

    const search = async (i) => {
        const q = lines[i].kode.trim();
        if (!q) return;
        const res = await (await fetch(`/pembelian/lookup/item?q=${encodeURIComponent(q)}`)).json();
        if (res.length === 1) choose(i, res[0]); else setPop({ idx: i, results: res });
    };
    const choose = (i, it) => {
        setL(i, { item_id: it.id, kode: it.kode, nama: it.nama, units: it.units, unit_id: it.base_unit_id, harga: mode === 'retur' ? lines[i].harga : Number(it.harga_pokok), is_serial: !!it.is_serial, serials: [] });
        setPop(null);
        if (i === lines.length - 1) setLines((p) => [...p, emptyLine()]);
    };

    const real = lines.filter((l) => l.item_id);
    const sub = useMemo(() => real.reduce((s, l) => s + lineTotal(l), 0), [lines]);
    const potongan = Math.min(num(h.potongan), sub);
    const pajak = Math.round((sub - potongan) * num(h.pajak_persen)) / 100;
    const total = sub - potongan + pajak + num(h.biaya_lain);
    const bayar = h.cara_bayar === 'KREDIT' ? 0 : h.bayar === '' ? total : num(h.bayar);
    const kredit = Math.max(0, total - bayar);
    const jt = (() => { const t = new Date(h.tanggal); t.setDate(t.getDate() + num(h.tempo_hari)); return t.toISOString().slice(0, 10); })();

    const submit = () => {
        setBusy(true);
        const payload = {
            ...h, kantor,
            lines: real.map((l) => ({ item_id: l.item_id, unit_id: l.unit_id, qty: l.qty, harga: l.harga, diskon: l.diskon || null, ref_id: l.ref_id, serials: l.serials })),
        };
        if (mode === 'po') { delete payload.purchase_order_id; }
        if (mode === 'retur') { payload.purchase_id = h.purchase_id || null; }
        if (mode === 'beli') { payload.bayar = h.cara_bayar === 'KREDIT' ? 0 : bayar; payload.purchase_order_id = h.purchase_order_id || null; }
        const opt = { onFinish: () => setBusy(false), preserveScroll: true };
        doc ? router.put(`${cfg.base}/${doc.id}`, payload, opt) : router.post(cfg.base, payload, opt);
    };

    const err = Object.values(errors || {})[0];
    return (
        <RibbonLayout title={`${cfg.title} - i P o s 4.0`} initialRibbon="pembelian" activeWorkspaceTab={cfg.tab}
            shortcutHints="[UP/DOWN] : Pilih Item, [DEL] : Hapus Detail, [F11] : Simpan">
            <div className="flex flex-1 flex-col overflow-hidden bg-[#f4f7fb] p-2" onKeyDown={(e) => e.key === 'F11' && (e.preventDefault(), submit())}>
                {/* Header */}
                <div className="grid grid-cols-3 gap-x-6 gap-y-1 pb-2">
                    <div className="space-y-1">
                        <label className="flex items-center gap-2"><span className="w-24 text-right">No Transaksi :</span><input readOnly value={nextNo} className={`${inp} w-44 bg-[#eef2f6]`} /></label>
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Tanggal :</span><input type="date" value={h.tanggal} onChange={(e) => setF('tanggal', e.target.value)} className={`${inp} w-44`} /></label>
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Supplier :</span>
                            <select value={h.supplier_id} onChange={(e) => setF('supplier_id', e.target.value)} className={`${inp} w-64`}>
                                <option value="">- pilih -</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.kode} - {s.nama}</option>)}
                            </select></label>
                    </div>
                    <div className="space-y-1">
                        {mode === 'po' && <label className="flex items-center gap-2"><span className="w-24 text-right">Tgl Kirim :</span><input type="date" value={h.tgl_kirim} onChange={(e) => setF('tgl_kirim', e.target.value)} className={`${inp} w-44`} /></label>}
                        {mode !== 'po' && (
                            <label className="flex items-center gap-2"><span className="w-24 text-right">{mode === 'beli' ? 'Pesanan :' : 'Faktur :'}</span>
                                <select disabled={!!doc} value={mode === 'beli' ? h.purchase_order_id : h.purchase_id} onChange={(e) => pullRef(e.target.value)} className={`${inp} w-64`}>
                                    <option value="">{mode === 'beli' ? '- input langsung -' : '- retur langsung -'}</option>
                                    {refList.map((r) => <option key={r.id} value={r.id}>{r.no_transaksi}</option>)}
                                </select></label>
                        )}
                        <label className="flex items-center gap-2"><span className="w-24 text-right">{mode === 'retur' ? 'Keluar dari :' : 'Masuk ke :'}</span>
                            <select value={h.warehouse_id} onChange={(e) => setF('warehouse_id', e.target.value)} className={`${inp} w-44`}>
                                {warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode}</option>)}
                            </select></label>
                    </div>
                    <div className="text-right text-[11px] text-[#64748b]">User : {usePage().props.auth?.user?.username} · Dept. : {kantor}</div>
                </div>

                {/* Detail */}
                <div className="relative flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 bg-gradient-to-b from-white to-[#dfe8f2]">
                            <tr>{['No', 'Kode Item', 'Keterangan', 'Jumlah', 'Satuan', 'Harga', 'Pot (%)', 'Total', ''].map((c) => <th key={c} className="border border-[#c4d0de] px-2 py-1 font-normal">{c}</th>)}</tr>
                        </thead>
                        <tbody>
                            {lines.map((l, i) => (
                                <React.Fragment key={l.key}>
                                    <tr className="border-b border-[#e5ebf2]">
                                        <td className="w-10 px-2 text-center">{i + 1}</td>
                                        <td className="w-40"><input value={l.kode} readOnly={!!l.ref_id} onChange={(e) => setL(i, { kode: e.target.value, item_id: null })} onKeyDown={(e) => e.key === 'Enter' && search(i)} onBlur={() => l.kode && !l.item_id && search(i)} className={`${inp} w-full`} placeholder="kode / barcode" /></td>
                                        <td className="px-2">{l.nama}</td>
                                        <td className="w-24"><input type="number" step="any" value={l.qty} onChange={(e) => setL(i, { qty: e.target.value })} className={`${inp} w-full text-right`} /></td>
                                        <td className="w-28"><select value={l.unit_id} disabled={!!l.ref_id} onChange={(e) => setL(i, { unit_id: Number(e.target.value) })} className={`${inp} w-full`}>
                                            {l.units.map((u) => <option key={u.unit_id} value={u.unit_id}>{u.nama}</option>)}</select></td>
                                        <td className="w-32"><input type="number" step="any" value={l.harga} onChange={(e) => setL(i, { harga: e.target.value })} className={`${inp} w-full text-right`} /></td>
                                        <td className="w-24"><input value={l.diskon} placeholder="10+5+2" onChange={(e) => setL(i, { diskon: e.target.value })} className={`${inp} w-full text-right`} /></td>
                                        <td className="w-32 px-2 text-right">{rp(lineTotal(l))}</td>
                                        <td className="w-8 text-center"><button title="Hapus Detail" onClick={() => setLines((p) => (p.length > 1 ? p.filter((_, x) => x !== i) : [emptyLine()]))}>✕</button></td>
                                    </tr>
                                    {l.is_serial && mode !== 'po' && (
                                        <tr><td /><td colSpan={8} className="pb-1">
                                            <textarea rows={2} placeholder={mode === 'retur' ? 'Nomor serial yang diretur (satu per baris)' : 'Nomor serial (satu per baris, sejumlah qty dasar)'}
                                                value={(l.serials || []).join('\n')} onChange={(e) => setL(i, { serials: e.target.value.split('\n') })} className="w-full border border-[#9fb3c8] px-1 text-[11px]" />
                                        </td></tr>
                                    )}
                                </React.Fragment>
                            ))}
                        </tbody>
                    </table>
                    {pop && (
                        <div className="absolute left-12 top-10 z-20 max-h-56 w-[460px] overflow-auto border border-[#7f9db9] bg-white shadow">
                            {pop.results.length === 0 && <div className="p-2">Item tidak ditemukan.</div>}
                            {pop.results.map((it) => <div key={it.id} onClick={() => choose(pop.idx, it)} className="cursor-pointer px-2 py-1 hover:bg-[#cfe3fb]">{it.kode} — {it.nama}</div>)}
                        </div>
                    )}
                </div>

                {/* Footer */}
                <div className="grid grid-cols-2 gap-6 pt-2">
                    <div className="space-y-1">
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Keterangan :</span><input value={h.keterangan} onChange={(e) => setF('keterangan', e.target.value)} className={`${inp} w-80`} /></label>
                        {mode === 'beli' && (<>
                            <label className="flex items-center gap-2"><span className="w-24 text-right">Cara Bayar :</span>
                                <select value={h.cara_bayar} onChange={(e) => setF('cara_bayar', e.target.value)} className={`${inp} w-44`}>
                                    <option value="TUNAI">Tunai</option><option value="KREDIT">Kredit</option><option value="TRANSFER">Transfer Bank</option><option value="EMONEY">E-Money</option><option value="BG_CEK">BG / Cek</option></select></label>
                            {['TRANSFER', 'BG_CEK'].includes(h.cara_bayar) && <label className="flex items-center gap-2"><span className="w-24 text-right">Bank :</span><select value={h.bank_id} onChange={(e) => setF('bank_id', e.target.value)} className={`${inp} w-44`}><option value="">-</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                            {h.cara_bayar === 'EMONEY' && <label className="flex items-center gap-2"><span className="w-24 text-right">E-Money :</span><select value={h.e_money_id} onChange={(e) => setF('e_money_id', e.target.value)} className={`${inp} w-44`}><option value="">-</option>{eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                            {h.cara_bayar === 'BG_CEK' && (<>
                                <label className="flex items-center gap-2"><span className="w-24 text-right">No BG/Cek :</span><input value={h.no_bg} onChange={(e) => setF('no_bg', e.target.value)} className={`${inp} w-44`} /></label>
                                <label className="flex items-center gap-2"><span className="w-24 text-right">Jth Tempo BG :</span><input type="date" value={h.tgl_jatuh_tempo_bg} onChange={(e) => setF('tgl_jatuh_tempo_bg', e.target.value)} className={`${inp} w-44`} /></label></>)}
                            {kredit > 0 && <label className="flex items-center gap-2"><span className="w-24 text-right">Jatuh Tempo :</span><input type="number" min="0" value={h.tempo_hari} onChange={(e) => setF('tempo_hari', e.target.value)} className={`${inp} w-14 text-right`} /> hari → {jt}</label>}
                        </>)}
                    </div>
                    <div className="space-y-1 text-right">
                        <Row label="Sub Total :" value={rp(sub)} />
                        {mode !== 'retur' && (<>
                            <Row label="Potongan :" input={<input type="number" value={h.potongan} onChange={(e) => setF('potongan', e.target.value)} className={`${inp} w-32 text-right`} />} />
                            <Row label="Pajak (%) :" input={<><input type="number" value={h.pajak_persen} onChange={(e) => setF('pajak_persen', e.target.value)} className={`${inp} w-16 text-right`} /> <span className="inline-block w-28">{rp(pajak)}</span></>} />
                            <Row label="Biaya Lain :" input={<input type="number" value={h.biaya_lain} onChange={(e) => setF('biaya_lain', e.target.value)} className={`${inp} w-32 text-right`} />} />
                        </>)}
                        <Row label="Total Akhir :" value={rp(total)} bold />
                        {mode === 'beli' && h.cara_bayar !== 'KREDIT' && <Row label="Tunai / DP :" input={<input type="number" value={h.bayar === '' ? total : h.bayar} onChange={(e) => setF('bayar', e.target.value)} className={`${inp} w-32 text-right`} />} />}
                        {mode === 'beli' && <Row label="Kredit :" value={rp(kredit)} />}
                    </div>
                </div>
                {(err || flash?.error) && <div className="mt-1 border border-red-300 bg-red-50 px-2 py-1 text-red-700">{err || flash.error}</div>}
                <div className="flex gap-2 pt-2">
                    <button className={btn} disabled={busy} onClick={submit}>💾 Simpan (F11)</button>
                    <button className={btn} onClick={() => router.visit(cfg.base)}>Batal</button>
                    <button className={`${btn} ml-auto`} onClick={() => router.visit(cfg.base)}>Tutup</button>
                </div>
            </div>
        </RibbonLayout>
    );
}

const Row = ({ label, value, input, bold }) => (
    <div className="flex items-center justify-end gap-2"><span>{label}</span>{input || <span className={`inline-block w-40 border border-[#c4d0de] bg-[#eef2f6] px-1 ${bold ? 'font-semibold' : ''}`}>{value}</span>}</div>
);
