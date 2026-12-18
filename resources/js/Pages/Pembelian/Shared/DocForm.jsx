import React, { useEffect, useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout, { useUnsavedGuard } from '@/Components/Desktop/RibbonLayout';
import DesktopModal from '@/Components/Desktop/DesktopModal';
import { BITMAPS } from '@/Components/Desktop/AssetMap';
import { lineTotal, num, rp, today } from './money';

const CFG = {
    po: { title: 'Pesanan Pembelian', base: '/pembelian/po', tab: 'Daftar Pesanan' },
    beli: { title: 'Pembelian', base: '/pembelian/beli', tab: 'Pembelian' },
    retur: { title: 'Retur Pembelian', base: '/pembelian/retur', tab: 'Retur Pembelian' },
};
const PO_STATUS = { Open: 'Dipesan', Sebagian: 'Sebagian Diterima', Selesai: 'Selesai', Batal: 'Batal' };
const emptyLine = () => ({ key: Math.random(), item_id: null, kode: '', nama: '', unit_id: '', units: [], qty: 1, harga: 0, diskon: '', is_serial: false, serials: [], serial_pool: [], image_url: null, ref_id: null });
const inp = 'h-6 border border-[#9fb3c8] bg-white px-1';

const readCookie = (name) => {
    const m = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));
    return m ? decodeURIComponent(m[1]) : '';
};
const jsonFetch = (url, opt = {}) => fetch(url, {
    credentials: 'same-origin', ...opt,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': readCookie('XSRF-TOKEN'), ...(opt.headers || {}) },
}).then(async (r) => { const b = await r.json().catch(() => ({})); if (!r.ok) throw new Error(b.message || `HTTP ${r.status}`); return b; });

const Btn = ({ icon, label, onClick, disabled, title, className = '' }) => (
    <button type="button" onClick={onClick} disabled={disabled} title={title || label}
        className={`win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3 text-[12px] disabled:opacity-40 ${className}`}>
        {icon && <img src={icon} alt="" className="h-4 w-4 object-contain" />}<span>{label}</span>
    </button>
);
const SmallBtn = ({ label, onClick, disabled }) => (
    <button type="button" onClick={onClick} disabled={disabled} className="win-btn h-[24px] rounded-[2px] px-2 text-[12px] disabled:opacity-40">{label}</button>
);

/** Jatuh tempo (hari) milik supplier; bila supplier belum mengisi (0), pakai nilai fallback. */
const supplierTempo = (suppliers, id, fallback) => {
    const t = Number(suppliers?.find((x) => String(x.id) === String(id))?.jatuh_tempo_hari || 0);
    return t > 0 ? t : fallback;
};

export default function DocForm({ mode, doc, prefill = null, nextNo, kantor, suppliers, warehouses, banks = [], eMoneys = [], fromPo = null }) {
    const cfg = CFG[mode];
    const { errors, flash, auth } = usePage().props;
    const d = doc || prefill || {};
    const [h, setH] = useState({
        tanggal: d.tanggal ? String(d.tanggal).slice(0, 10) : today(), tgl_kirim: d.tgl_kirim ? String(d.tgl_kirim).slice(0, 10) : '',
        supplier_id: d.supplier_id || '', warehouse_id: d.warehouse_id || warehouses[0]?.id || '', keterangan: d.keterangan || '',
        purchase_order_id: d.purchase_order_id || '', purchase_id: d.purchase_id || '',
        potongan: d.potongan || 0, pajak_persen: d.pajak_persen || 0, biaya_lain: d.biaya_lain || 0,
        tempo_hari: d.tempo_hari ?? supplierTempo(suppliers, d.supplier_id, 10), cara_bayar: d.cara_bayar || 'TUNAI', bayar: d.id ? d.bayar : '',
        bank_id: '', e_money_id: '', no_bg: '', tgl_jatuh_tempo_bg: '',
        dp: Number(d.dp || 0), dp_cara_bayar: d.dp_cara_bayar || 'TUNAI', dp_bank_id: d.dp_bank_id || '', dp_e_money_id: d.dp_e_money_id || '',
        cara_pengembalian: d.cara_pengembalian || 'HUTANG', retur_bank_id: d.bank_id || '',
    });
    // sisa DP PO yang bisa dipotong pada faktur (mode beli)
    const [dpSisa, setDpSisa] = useState(Number(d.dp_po || 0));
    const [lines, setLines] = useState(() => (d.items?.length ? d.items.map((i) => ({
        ...emptyLine(), key: i.id, item_id: i.item_id, kode: i.item?.kode, nama: i.item?.nama, unit_id: i.unit_id, qty: Number(i.qty),
        harga: Number(i.harga), diskon: i.diskon || '', is_serial: !!i.item?.is_serial, serials: i.serials || [],
        ref_id: mode === 'beli' ? i.purchase_order_item_id : mode === 'retur' ? i.purchase_item_id : null,
    })) : [emptyLine()]));
    const [cur, setCur] = useState(0);       // baris aktif
    const [hover, setHover] = useState(null); // baris yang sedang di-hover (untuk gambar)
    const [pop, setPop] = useState(null);     // {idx, results}
    const [refList, setRefList] = useState([]);
    const [busy, setBusy] = useState(false);
    const [dlg, setDlg] = useState(null);     // {type: 'serial'|'detail'|'harga', ...}
    const setF = (k, v) => setH((p) => ({ ...p, [k]: v }));
    // Pilih supplier => jatuh tempo mengikuti setting supplier (bila diisi).
    const setSupplier = (id) => setH((p) => ({ ...p, supplier_id: id, tempo_hari: supplierTempo(suppliers, id, p.tempo_hari) }));
    const setL = (i, patch) => setLines((p) => p.map((l, x) => (x === i ? { ...l, ...patch } : l)));

    const lookupItem = async (kode, id) => (await (await fetch(`/pembelian/lookup/item?q=${encodeURIComponent(kode)}`)).json()).find((x) => x.id === id);

    // muat satuan & gambar untuk baris hasil edit
    useEffect(() => {
        lines.forEach((l, i) => {
            if (l.item_id && !l.units.length) lookupItem(l.kode, l.item_id).then((m) => m && setL(i, { units: m.units, image_url: m.image_url }));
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
        if (!id) { setF(mode === 'beli' ? 'purchase_order_id' : 'purchase_id', ''); if (mode === 'beli') setDpSisa(0); return; }
        const url = mode === 'beli' ? `/pembelian/lookup/po/${id}` : `/pembelian/lookup/faktur/${id}`;
        const res = await (await fetch(url)).json();
        const src = res.po || res.purchase;
        if (mode === 'beli') setDpSisa(Number(src.dp_sisa || 0));
        setH((p) => ({ ...p, supplier_id: src.supplier_id, tempo_hari: supplierTempo(suppliers, src.supplier_id, p.tempo_hari), warehouse_id: src.warehouse_id,
            ...(mode === 'beli' ? { purchase_order_id: id, potongan: src.potongan, pajak_persen: src.pajak_persen, biaya_lain: src.biaya_lain } : { purchase_id: id }) }));
        const ls = await Promise.all(res.lines.map(async (l) => {
            const m = await lookupItem(l.kode, l.item_id);
            return { ...emptyLine(), ...l, units: m?.units || [], image_url: m?.image_url || null };
        }));
        setLines(ls.length ? ls : [emptyLine()]);
        setCur(0);
    };

    const search = async (i) => {
        const q = lines[i].kode.trim();
        if (!q) return;
        const res = await (await fetch(`/pembelian/lookup/item?q=${encodeURIComponent(q)}`)).json();
        if (res.length === 1) choose(i, res[0]); else setPop({ idx: i, results: res });
    };
    const choose = (i, it) => {
        setL(i, { item_id: it.id, kode: it.kode, nama: it.nama, units: it.units, unit_id: it.base_unit_id, image_url: it.image_url,
            harga: mode === 'retur' ? lines[i].harga : Number(it.harga_pokok), is_serial: !!it.is_serial, serials: [] });
        setPop(null);
        setCur(i);
        if (i === lines.length - 1) setLines((p) => [...p, emptyLine()]);
    };
    const hapusDetail = (i = cur) => {
        setLines((p) => (p.length > 1 ? p.filter((_, x) => x !== i) : [emptyLine()]));
        setCur((c) => Math.max(0, Math.min(c, lines.length - 2)));
    };

    const real = lines.filter((l) => l.item_id);
    const sub = useMemo(() => real.reduce((s, l) => s + lineTotal(l), 0), [lines]);
    const potongan = Math.min(num(h.potongan), sub);
    const pajak = Math.round((sub - potongan) * num(h.pajak_persen)) / 100;
    const total = sub - potongan + pajak + num(h.biaya_lain);
    const dpPo = mode === 'beli' && h.purchase_order_id ? Math.min(dpSisa, total) : 0;
    const tagihan = total - dpPo;
    const bayar = h.cara_bayar === 'KREDIT' ? 0 : h.bayar === '' ? tagihan : num(h.bayar);
    const kredit = Math.max(0, tagihan - bayar);
    const jt = (() => { const t = new Date(h.tanggal); t.setDate(t.getDate() + num(h.tempo_hari)); return Number.isNaN(t.getTime()) ? '' : t.toISOString().slice(0, 10); })();

    const submit = () => {
        setBusy(true);
        const payload = {
            ...h, kantor,
            lines: real.map((l) => ({ item_id: l.item_id, unit_id: l.unit_id, qty: l.qty, harga: l.harga, diskon: l.diskon || null, ref_id: l.ref_id,
                serials: (l.serials || []).map((s) => String(s).trim()).filter(Boolean) })),
        };
        if (mode === 'po') {
            delete payload.purchase_order_id;
            if (num(h.dp) <= 0) Object.assign(payload, { dp: 0, dp_cara_bayar: null, dp_bank_id: null, dp_e_money_id: null });
        } else {
            ['dp', 'dp_cara_bayar', 'dp_bank_id', 'dp_e_money_id'].forEach((k) => delete payload[k]);
        }
        if (mode === 'retur') { payload.purchase_id = h.purchase_id || null; payload.bank_id = h.cara_pengembalian === 'TRANSFER' ? h.retur_bank_id : null; }
        if (mode === 'beli') { payload.bayar = h.cara_bayar === 'KREDIT' ? 0 : bayar; payload.purchase_order_id = h.purchase_order_id || null; }
        delete payload.retur_bank_id;
        const opt = { onFinish: () => setBusy(false), preserveScroll: true };
        doc ? router.put(`${cfg.base}/${doc.id}`, payload, opt) : router.post(cfg.base, payload, opt);
    };

    const baseline = useMemo(() => JSON.stringify([h, lines]), []);
    useUnsavedGuard(cfg.tab, JSON.stringify([h, lines]) !== baseline && !busy, submit);

    const line = lines[cur] || {};
    const shown = lines[hover ?? cur] || {};
    const err = Object.values(errors || {})[0];

    // ---- dialog Data Serial
    const openSerial = async (idx = cur) => {
        const ln = lines[idx];
        if (!ln?.item_id || !ln.is_serial) return;
        let pool = [];
        if (mode === 'retur') {
            const avail = await (await fetch(`/pembelian/lookup/serial?item_id=${ln.item_id}&warehouse_id=${h.warehouse_id}`)).json();
            const own = ln.serials || []; // saat edit, serial milik retur ini sedang berstatus 'returned'
            pool = ln.serial_pool?.length ? ln.serial_pool.filter((s) => avail.includes(s) || own.includes(s)) : [...new Set([...own, ...avail])];
        }
        const conv = (ln.units.find((u) => String(u.unit_id) === String(ln.unit_id))?.konversi) || 1;
        setDlg({ type: 'serial', idx, need: Math.round(num(ln.qty) * num(conv)), pool, text: (ln.serials || []).join('\n'), picked: ln.serials || [] });
    };
    const saveSerial = () => {
        const list = mode === 'retur' ? dlg.picked : dlg.text.split('\n').map((s) => s.trim()).filter(Boolean);
        setL(dlg.idx, { serials: list });
        setDlg(null);
    };

    // ---- dialog Detail Item & Ubah Harga Jual
    const openDetail = async (type) => {
        if (!line.item_id) return;
        setDlg({ type, loading: true });
        try {
            const res = await jsonFetch(`/pembelian/lookup/item/${line.item_id}/detail`);
            setDlg({ type, ...res, harga_baru: Number(res.item.harga_jual_default || 0) });
        } catch (e) { setDlg({ type, error: e.message }); }
    };
    const saveHarga = async () => {
        try {
            await jsonFetch(`/pembelian/lookup/item/${dlg.item.id}/harga-jual`, { method: 'PUT', body: JSON.stringify({ harga_jual: num(dlg.harga_baru) }) });
            setDlg(null);
        } catch (e) { setDlg((p) => ({ ...p, error: e.message })); }
    };
    const hargaBeliBase = (() => {
        const conv = (line.units?.find((u) => String(u.unit_id) === String(line.unit_id))?.konversi) || 1;
        return num(line.qty) > 0 ? lineTotal(line) / (num(line.qty) * num(conv)) : 0;
    })();

    const onKey = (e) => {
        if (dlg) return;
        if (e.key === 'F11') { e.preventDefault(); submit(); }
        if (e.key === 'Delete' && e.target.tagName !== 'INPUT') { e.preventDefault(); hapusDetail(); }
        if (e.key === 'ArrowDown' && e.ctrlKey) { e.preventDefault(); setCur((c) => Math.min(c + 1, lines.length - 1)); }
        if (e.key === 'ArrowUp' && e.ctrlKey) { e.preventDefault(); setCur((c) => Math.max(c - 1, 0)); }
    };

    return (
        <RibbonLayout title={`${cfg.title} - i P o s 4.0.9.0`} initialRibbon="pembelian" activeWorkspaceTab={cfg.tab}
            shortcutHints="[CTRL+UP/DOWN] : Pilih Item, [DEL] : Hapus Detail, [F11] : Simpan">
            <div className="flex flex-1 flex-col overflow-hidden bg-[#f4f7fb] p-2 text-[12px]" onKeyDown={onKey}>
                {/* Header */}
                <div className="grid grid-cols-3 gap-x-6 gap-y-1 pb-2">
                    <div className="space-y-1">
                        <label className="flex items-center gap-2"><span className="w-24 text-right">No Transaksi :</span><input readOnly value={nextNo} className={`${inp} w-44 bg-[#eef2f6]`} /></label>
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Tanggal :</span><input type="date" value={h.tanggal} onChange={(e) => setF('tanggal', e.target.value)} className={`${inp} w-44`} /></label>
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Supplier :</span>
                            <select value={h.supplier_id} onChange={(e) => setSupplier(e.target.value)} className={`${inp} w-64`}>
                                <option value="">- pilih -</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.kode} - {s.nama}</option>)}
                            </select></label>
                    </div>
                    <div className="space-y-1">
                        {mode === 'po' && <label className="flex items-center gap-2"><span className="w-24 text-right">Tgl Kirim :</span><input type="date" value={h.tgl_kirim} onChange={(e) => setF('tgl_kirim', e.target.value)} className={`${inp} w-44`} /></label>}
                        {mode !== 'po' && (
                            <label className="flex items-center gap-2"><span className="w-24 text-right">{mode === 'beli' ? 'Pesanan :' : 'No Trs Beli :'}</span>
                                <select disabled={!!doc} value={mode === 'beli' ? h.purchase_order_id : h.purchase_id} onChange={(e) => pullRef(e.target.value)} className={`${inp} w-64`}>
                                    <option value="">{mode === 'beli' ? '- input langsung -' : '- retur langsung -'}</option>
                                    {refList.map((r) => (
                                        <option key={r.id} value={r.id}>
                                            {r.no_transaksi}{mode === 'beli' ? ` · ${PO_STATUS[r.status] || r.status}${num(r.dp) - num(r.dp_terpakai) > 0 ? ` · DP ${rp(num(r.dp) - num(r.dp_terpakai))}` : ''}` : ''}
                                        </option>
                                    ))}
                                </select>
                                {mode === 'retur' && <button type="button" disabled={!h.purchase_id || !!doc} onClick={() => pullRef(h.purchase_id)} className="win-btn h-[24px] rounded-[2px] px-2 text-[12px]">Pilih Item Retur</button>}</label>
                        )}
                        <label className="flex items-center gap-2"><span className="w-24 text-right">{mode === 'retur' ? 'Keluar dari :' : 'Masuk ke :'}</span>
                            <select value={h.warehouse_id} onChange={(e) => setF('warehouse_id', e.target.value)} className={`${inp} w-44`}>
                                {warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode}</option>)}
                            </select></label>
                    </div>
                    <div className="space-y-1 justify-self-end">
                        <label className="flex items-center gap-2"><span className="w-14 text-right">User :</span><input readOnly value={auth?.user?.username || ''} className={`${inp} w-28 bg-[#eef2f6]`} /></label>
                        <label className="flex items-center gap-2"><span className="w-14 text-right">Dept. :</span><input readOnly value={kantor} className={`${inp} w-28 bg-[#eef2f6]`} /></label>
                    </div>
                </div>

                <div className="px-1 text-[13px] font-bold leading-none text-red-600">.:: VERSI TRIAL ::.</div>

                {/* Detail + gambar item */}
                <div className="flex min-h-0 flex-1 gap-2">
                    <div className="relative flex-1 overflow-auto border border-[#9fb3c8] bg-white" onMouseLeave={() => setHover(null)}>
                        <table className="w-full border-collapse">
                            <thead className="sticky top-0 z-10 bg-gradient-to-b from-white to-[#dfe8f2]">
                                <tr>{['No', 'Kode Item', 'Keterangan', 'Jumlah', 'Satuan', 'Harga', 'Pot (%)', 'Total', ''].map((c) => <th key={c} className="border border-[#c4d0de] px-2 py-1 font-normal">{c}</th>)}</tr>
                            </thead>
                            <tbody>
                                {lines.map((l, i) => {
                                    const conv = (l.units.find((u) => String(u.unit_id) === String(l.unit_id))?.konversi) || 1;
                                    const need = Math.round(num(l.qty) * num(conv));
                                    return (
                                        <tr key={l.key} onClick={() => setCur(i)} onMouseEnter={() => setHover(i)}
                                            className={`border-b border-[#e5ebf2] ${i === cur ? 'bg-[#cce4ff]' : 'hover:bg-[#f2f7fd]'}`}>
                                            <td className="w-10 px-2 text-center">{i === cur ? '▶' : i + 1}</td>
                                            <td className="w-40"><input value={l.kode} readOnly={!!l.ref_id} onFocus={() => setCur(i)} onChange={(e) => setL(i, { kode: e.target.value, item_id: null })} onKeyDown={(e) => e.key === 'Enter' && search(i)} onBlur={() => l.kode && !l.item_id && search(i)} className={`${inp} w-full`} placeholder="kode / barcode" /></td>
                                            <td className="px-2">
                                                {l.nama}
                                                {l.is_serial && mode !== 'po' && (
                                                    <button type="button" onClick={(e) => { e.stopPropagation(); setCur(i); openSerial(i); }}
                                                        className={`ml-2 rounded px-1 text-[10px] ${(l.serials || []).length === need ? 'bg-[#dcfce7] text-[#166534]' : 'bg-[#fee2e2] text-[#991b1b]'}`}>
                                                        Serial {(l.serials || []).length}/{need}
                                                    </button>
                                                )}
                                            </td>
                                            <td className="w-24"><input type="number" step="any" value={l.qty} onFocus={() => setCur(i)} onChange={(e) => setL(i, { qty: e.target.value })} className={`${inp} w-full text-right`} /></td>
                                            <td className="w-28"><select value={l.unit_id} disabled={!!l.ref_id} onFocus={() => setCur(i)} onChange={(e) => setL(i, { unit_id: Number(e.target.value) })} className={`${inp} w-full`}>
                                                {l.units.map((u) => <option key={u.unit_id} value={u.unit_id}>{u.nama}</option>)}</select></td>
                                            <td className="w-32"><input type="number" step="any" value={l.harga} onFocus={() => setCur(i)} onChange={(e) => setL(i, { harga: e.target.value })} className={`${inp} w-full text-right`} /></td>
                                            <td className="w-24"><input value={l.diskon} placeholder="10+5+2" onFocus={() => setCur(i)} onChange={(e) => setL(i, { diskon: e.target.value })} className={`${inp} w-full text-right`} /></td>
                                            <td className="w-32 px-2 text-right">{rp(lineTotal(l))}</td>
                                            <td className="w-8 text-center"><button type="button" title="Hapus Detail" onClick={(e) => { e.stopPropagation(); hapusDetail(i); }}>✕</button></td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                        {pop && (
                            <div className="absolute left-12 top-10 z-20 max-h-56 w-[460px] overflow-auto border border-[#7f9db9] bg-white shadow">
                                {pop.results.length === 0 && <div className="p-2">Item tidak ditemukan.</div>}
                                {pop.results.map((it) => (
                                    <div key={it.id} onClick={() => choose(pop.idx, it)} className="flex cursor-pointer items-center gap-2 px-2 py-1 hover:bg-[#cfe3fb]">
                                        {it.image_url ? <img src={it.image_url} alt="" className="h-8 w-8 object-cover" /> : <span className="h-8 w-8 bg-[#eef2f6]" />}
                                        <span>{it.kode} — {it.nama}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                    <div className="flex w-44 shrink-0 flex-col border border-[#9fb3c8] bg-white">
                        <div className="border-b border-[#c4d0de] bg-gradient-to-b from-white to-[#dfe8f2] px-2 py-1 text-center">Gambar Item</div>
                        <div className="flex flex-1 items-center justify-center p-2">
                            {shown.image_url ? <img src={shown.image_url} alt={shown.nama} className="max-h-40 max-w-full object-contain" />
                                : <span className="text-center text-[11px] text-[#94a3b8]">{shown.item_id ? 'Item belum punya gambar' : 'Pilih item'}</span>}
                        </div>
                        {shown.item_id && <div className="border-t border-[#e5ebf2] px-2 py-1 text-[11px]"><b>{shown.kode}</b><br />{shown.nama}</div>}
                    </div>
                </div>

                {/* Footer */}
                <div className="grid grid-cols-2 gap-6 pt-2">
                    <div className="space-y-1">
                        <div className="flex gap-1 pb-1">
                            <SmallBtn label="Hapus Detail" onClick={() => hapusDetail()} disabled={!line.item_id} />
                            <SmallBtn label="Detail Item" onClick={() => openDetail('detail')} disabled={!line.item_id} />
                            {mode !== 'po' && <SmallBtn label="Data Serial" onClick={() => openSerial()} disabled={!line.item_id || !line.is_serial} />}
                            {mode === 'beli' && <SmallBtn label="Ubah Harga Jual" onClick={() => openDetail('harga')} disabled={!line.item_id} />}
                        </div>
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Keterangan :</span><input value={h.keterangan} onChange={(e) => setF('keterangan', e.target.value)} className={`${inp} w-80`} /></label>
                        {mode === 'po' && (<>
                            <label className="flex items-center gap-2"><span className="w-24 text-right">DP Pesanan :</span>
                                <input type="number" min="0" value={h.dp} onChange={(e) => setF('dp', e.target.value)} className={`${inp} w-32 text-right`} />
                                <select value={h.dp_cara_bayar} disabled={num(h.dp) <= 0} onChange={(e) => setF('dp_cara_bayar', e.target.value)} className={`${inp} w-36`}>
                                    <option value="TUNAI">Tunai</option><option value="TRANSFER">Transfer Bank</option><option value="EMONEY">E-Money</option></select></label>
                            {num(h.dp) > 0 && h.dp_cara_bayar === 'TRANSFER' && <label className="flex items-center gap-2"><span className="w-24 text-right">Bank DP :</span><select value={h.dp_bank_id} onChange={(e) => setF('dp_bank_id', e.target.value)} className={`${inp} w-44`}><option value="">-</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                            {num(h.dp) > 0 && h.dp_cara_bayar === 'EMONEY' && <label className="flex items-center gap-2"><span className="w-24 text-right">E-Money DP :</span><select value={h.dp_e_money_id} onChange={(e) => setF('dp_e_money_id', e.target.value)} className={`${inp} w-44`}><option value="">-</option>{eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                        </>)}
                        {mode === 'retur' && (<>
                            <label className="flex items-center gap-2"><span className="w-24 text-right">Pengembalian :</span>
                                <select value={h.cara_pengembalian} onChange={(e) => setF('cara_pengembalian', e.target.value)} className={`${inp} w-56`}>
                                    <option value="HUTANG" disabled={!h.purchase_id}>Potong hutang faktur</option>
                                    <option value="TUNAI">Uang kembali tunai (kas masuk)</option>
                                    <option value="TRANSFER">Uang kembali via transfer bank</option></select></label>
                            {h.cara_pengembalian === 'TRANSFER' && <label className="flex items-center gap-2"><span className="w-24 text-right">Bank :</span><select value={h.retur_bank_id} onChange={(e) => setF('retur_bank_id', e.target.value)} className={`${inp} w-44`}><option value="">-</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select></label>}
                            {h.cara_pengembalian === 'HUTANG' && <p className="pl-[104px] text-[11px] text-[#64748b]">Nilai retur yang melebihi sisa hutang faktur otomatis dicatat sebagai kas masuk.</p>}
                        </>)}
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
                        {(<>
                            <Row label="Potongan :" input={<input type="number" value={h.potongan} onChange={(e) => setF('potongan', e.target.value)} className={`${inp} w-32 text-right`} />} />
                            <Row label="Pajak (%) :" input={<><input type="number" value={h.pajak_persen} onChange={(e) => setF('pajak_persen', e.target.value)} className={`${inp} w-16 text-right`} /> <span className="inline-block w-28">{rp(pajak)}</span></>} />
                            <Row label="Biaya Lain :" input={<input type="number" value={h.biaya_lain} onChange={(e) => setF('biaya_lain', e.target.value)} className={`${inp} w-32 text-right`} />} />
                        </>)}
                        <Row label="Total Akhir :" value={rp(total)} bold />
                        {mode === 'retur' && (() => {
                            const ref = refList.find((r) => String(r.id) === String(h.purchase_id));
                            const potong = h.cara_pengembalian === 'HUTANG' && ref ? Math.min(Math.max(total, 0), num(ref.bisa_dibayar)) : 0;
                            return (<>
                                <Row label="Tunai :" value={rp(Math.max(total, 0) - potong)} />
                                <Row label="Pot Hutang :" value={rp(potong)} />
                            </>);
                        })()}
                        {mode === 'po' && num(h.dp) > 0 && <Row label="Sisa setelah DP :" value={rp(Math.max(0, total - num(h.dp)))} />}
                        {mode === 'beli' && <Row label="DP PO :" value={rp(dpPo)} />}
                        {mode === 'beli' && h.cara_bayar !== 'KREDIT' && <Row label="Tunai / DP :" input={<input type="number" value={h.bayar === '' ? tagihan : h.bayar} onChange={(e) => setF('bayar', e.target.value)} className={`${inp} w-32 text-right`} />} />}
                        {mode === 'beli' && <Row label="Kredit :" value={rp(kredit)} />}
                    </div>
                </div>
                {(err || flash?.error) && <div className="mt-1 border border-red-300 bg-red-50 px-2 py-1 text-red-700">{err || flash.error}</div>}
                <div className="mt-2 flex gap-2 border-t border-[#c4ceda] pt-2">
                    <Btn icon={BITMAPS.tambah} label="Tambah" title="Transaksi baru" onClick={() => router.visit(`${cfg.base}/baru`)} disabled={!doc} />
                    <Btn icon={BITMAPS.simpan} label={busy ? 'Menyimpan...' : 'Simpan'} title="Simpan (F11)" disabled={busy} onClick={submit} />
                    <Btn icon={BITMAPS.batal} label="Batal" onClick={() => router.visit(cfg.base)} />
                    <Btn icon={BITMAPS.cetak} label="Cetak" disabled={!doc} onClick={() => window.open(`${cfg.base}/${doc.id}/cetak`, '_blank')} />
                    {mode === 'beli' && <Btn icon={BITMAPS.barcode} label="Cetak Barcode" disabled={!real.length}
                        onClick={() => router.visit(`/master/barcode?items=${real.map((l) => l.item_id).join(',')}`)} />}
                    <Btn icon={BITMAPS.tutup} label="Tutup" className="ml-auto" onClick={() => router.visit(cfg.base)} />
                </div>
            </div>

            {/* Dialog Data Serial */}
            <DesktopModal open={dlg?.type === 'serial'} onClose={() => setDlg(null)} title={`Data Serial - ${lines[dlg?.idx]?.kode || ''}`} widthClass="w-[460px]">
                {dlg?.type === 'serial' && (
                    <div className="space-y-2 p-3 text-[12px]">
                        <div>{lines[dlg.idx]?.nama} · dibutuhkan <b>{dlg.need}</b> nomor serial</div>
                        {mode === 'retur' ? (
                            <div className="max-h-64 overflow-auto border border-[#9fb3c8] bg-white p-1">
                                {!dlg.pool.length && <div className="p-2 text-[#64748b]">Tidak ada nomor serial tersedia di gudang ini.</div>}
                                {dlg.pool.map((s) => (
                                    <label key={s} className="flex items-center gap-2 px-1 py-0.5 hover:bg-[#f2f7fd]">
                                        <input type="checkbox" checked={dlg.picked.includes(s)}
                                            onChange={(e) => setDlg((p) => ({ ...p, picked: e.target.checked ? [...p.picked, s] : p.picked.filter((x) => x !== s) }))} />
                                        <span className="font-mono">{s}</span>
                                    </label>
                                ))}
                            </div>
                        ) : (
                            <textarea rows={10} autoFocus value={dlg.text} onChange={(e) => setDlg((p) => ({ ...p, text: e.target.value }))}
                                placeholder="Satu nomor serial per baris (bisa scan barcode)" className="w-full border border-[#9fb3c8] p-1 font-mono" />
                        )}
                        <div className="flex items-center justify-between">
                            <span>Terisi : <b>{mode === 'retur' ? dlg.picked.length : dlg.text.split('\n').filter((s) => s.trim()).length}</b> / {dlg.need}</span>
                            <div className="flex gap-2">
                                <Btn icon={BITMAPS.simpan} label="OK" onClick={saveSerial} />
                                <Btn icon={BITMAPS.tutup} label="Batal" onClick={() => setDlg(null)} />
                            </div>
                        </div>
                    </div>
                )}
            </DesktopModal>

            {/* Dialog Detail Item / Ubah Harga Jual */}
            <DesktopModal open={dlg?.type === 'detail' || dlg?.type === 'harga'} onClose={() => setDlg(null)}
                title={dlg?.type === 'harga' ? 'Ubah Harga Jual' : 'Detail Item'} widthClass="w-[520px]">
                {(dlg?.type === 'detail' || dlg?.type === 'harga') && (
                    <div className="p-3 text-[12px]">
                        {dlg.loading && <div>Memuat...</div>}
                        {dlg.error && <div className="mb-2 border border-red-300 bg-red-50 px-2 py-1 text-red-700">{dlg.error}</div>}
                        {dlg.item && (
                            <div className="flex gap-3">
                                <div className="flex h-32 w-32 shrink-0 items-center justify-center border border-[#c4d0de] bg-white">
                                    {dlg.item.image_url ? <img src={dlg.item.image_url} alt="" className="max-h-full max-w-full object-contain" /> : <span className="text-[11px] text-[#94a3b8]">Tanpa gambar</span>}
                                </div>
                                <div className="flex-1 space-y-1">
                                    <div className="text-[13px] font-semibold">{dlg.item.kode} — {dlg.item.nama}</div>
                                    <div>Satuan dasar : {dlg.item.satuan} · Rak : {dlg.item.rak || '-'}</div>
                                    <div>HPP (Average) : <b>{rp(dlg.item.harga_pokok)}</b></div>
                                    <div>Harga jual : <b>{rp(dlg.item.harga_jual_default)}</b> (margin {rp(dlg.item.margin_persen)}%)</div>
                                    {dlg.beli_terakhir && <div>Beli terakhir : {rp(dlg.beli_terakhir.harga)} {dlg.beli_terakhir.diskon ? `(pot ${dlg.beli_terakhir.diskon})` : ''} · {dlg.beli_terakhir.no_transaksi}</div>}
                                    {dlg.type === 'detail' && (
                                        <table className="mt-1 w-full border-collapse">
                                            <thead><tr><th className="border border-[#c4d0de] px-1 font-normal">Gudang</th><th className="border border-[#c4d0de] px-1 font-normal">Stok</th></tr></thead>
                                            <tbody>{dlg.stok.map((s) => <tr key={s.gudang}><td className="border border-[#e5ebf2] px-1">{s.gudang}</td><td className="border border-[#e5ebf2] px-1 text-right">{rp(s.stok)}</td></tr>)}</tbody>
                                        </table>
                                    )}
                                    {dlg.type === 'harga' && (
                                        <div className="mt-2 space-y-1 border-t border-[#e5ebf2] pt-2">
                                            <div>Harga beli di faktur ini (per satuan dasar) : <b>{rp(hargaBeliBase)}</b></div>
                                            <label className="flex items-center gap-2">Harga jual baru :
                                                <input type="number" min="0" autoFocus value={dlg.harga_baru} onChange={(e) => setDlg((p) => ({ ...p, harga_baru: e.target.value }))} className={`${inp} w-36 text-right`} /></label>
                                            <div className="text-[11px] text-[#64748b]">
                                                Margin terhadap HPP : {num(dlg.item.harga_pokok) > 0 ? rp(((num(dlg.harga_baru) - num(dlg.item.harga_pokok)) / num(dlg.item.harga_pokok)) * 100) : '-'}%
                                                {dlg.item.price_mode && dlg.item.price_mode !== 'single' && ' · Item ini memakai harga bertingkat; ubah detailnya di Master Item.'}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}
                        <div className="mt-3 flex justify-end gap-2">
                            {dlg.type === 'harga' && dlg.item && <Btn icon={BITMAPS.simpan} label="Simpan" onClick={saveHarga} />}
                            <Btn icon={BITMAPS.tutup} label="Tutup" onClick={() => setDlg(null)} />
                        </div>
                    </div>
                )}
            </DesktopModal>
        </RibbonLayout>
    );
}

const Row = ({ label, value, input, bold }) => (
    <div className="flex items-center justify-end gap-2"><span>{label}</span>{input || <span className={`inline-block w-40 border border-[#c4d0de] bg-[#eef2f6] px-1 ${bold ? 'font-semibold' : ''}`}>{value}</span>}</div>
);
