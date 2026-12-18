import React, { useEffect, useMemo, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout, { useUnsavedGuard } from '../../../Components/Desktop/RibbonLayout';
import { discountFactor, num, rp } from '../../Pembelian/Shared/money';

/**
 * Form dokumen penjualan bersama: Pesanan Penjualan (so), Faktur Penjualan Back Office (jual), Retur (retur).
 *
 * Fase 5A:
 *  - SO   : DP saat pesanan (Tunai/Transfer/E-Money), diskon nota, masa berlaku penawaran, cetak Pesanan / Penawaran.
 *  - Jual : tarik SO (DP dipotong otomatis), gambar item, multi satuan, Multi Harga Jual otomatis
 *           (qty / level pelanggan / satuan), diskon bertingkat per item + diskon nota, hingga 4 sales + porsi komisi,
 *           pilih multi serial number keluar dari stok tersedia, info stok & rakitan.
 */
const inp = 'border border-[#9aa7b8] bg-white px-1.5 py-0.5 text-[11.5px] focus:border-[#4b78a8] focus:outline-none';
const btn = 'rounded-[2px] border border-[#9aa7b8] bg-gradient-to-b from-[#fefefe] to-[#e4e9ef] px-2.5 py-1 text-[11.5px] hover:border-[#6a90b8] disabled:opacity-50';
const MAX_SALES = 4;
const SUMBER = { DEFAULT: 'Default', QTY: 'Grosir (Qty)', LEVEL: 'Level Pelanggan', SATUAN: 'Per Satuan', MANUAL: 'Manual', SO: 'Dari SO' };

const emptyLine = () => ({
    key: Math.random(), item_id: '', kode: '', nama: '', tipe: '', image_url: null, unit_id: '', units: [], qty: 1,
    harga: 0, diskon: '', sumber_harga: '', harga_manual: false, is_serial: false, serials: [], ref_id: null, stok: null,
});

const round2 = (v) => Math.round(v * 100) / 100;

export default function SalesDocForm({ mode, title, basePath, doc, nextNo, customers, salespeople = [], warehouses, banks = [], eMoneys = [] }) {
    const { errors = {}, flash = {}, auth } = usePage().props;
    const authUser = auth?.user;
    const isEdit = Boolean(doc?.id);
    const today = new Date().toISOString().slice(0, 10);
    const isSO = mode === 'so';
    const isJual = mode === 'jual';

    const initialTeam = () => {
        if (doc?.sales_team?.length) {
            return doc.sales_team.map((t) => ({ salesperson_id: t.salesperson_id, porsi_persen: Number(t.porsi_persen) }));
        }
        return doc?.salesperson_id ? [{ salesperson_id: doc.salesperson_id, porsi_persen: 100 }] : [];
    };

    const [h, setH] = useState({
        tanggal: doc?.tanggal || today,
        tgl_kirim: doc?.tgl_kirim || today,
        berlaku_sampai: doc?.berlaku_sampai || '',
        customer_id: doc?.customer_id || customers[0]?.id || '',
        salesperson_id: doc?.salesperson_id || '',
        warehouse_id: doc?.warehouse_id || warehouses[0]?.id || '',
        sales_order_id: doc?.sales_order_id || '',
        so_no: doc?.sales_order?.no_transaksi || '',
        sale_id: doc?.sale_id || '',
        no_faktur_pajak: doc?.no_faktur_pajak || '',
        keterangan: doc?.keterangan || '',
        diskon_nota: doc?.diskon_nota || '',
        potongan: doc?.potongan ?? 0,
        pajak_persen: doc?.pajak_persen ?? 0,
        biaya_lain: doc?.biaya_lain ?? 0,
        cara_bayar: doc?.cara_bayar || 'TUNAI',
        tempo_hari: doc?.tempo_hari ?? 0,
        bayar: doc?.bayar ?? '',
        bank_id: doc?.bank_id || '',
        e_money_id: doc?.e_money_id || '',
        no_bg: '',
        tgl_jatuh_tempo_bg: today,
        cara_refund: doc?.cara_refund || 'TUNAI',
        // DP pesanan
        dp: doc?.dp ?? 0,
        dp_cara_bayar: doc?.dp_cara_bayar || 'TUNAI',
        dp_bank_id: doc?.dp_bank_id || '',
        dp_e_money_id: doc?.dp_e_money_id || '',
        // potong DP di faktur
        dp_so: doc?.dp_so ?? '',
    });
    // Sisa DP SO yang masih bisa dipotong pada faktur ini (edit: termasuk DP yang sudah dipotong faktur ini).
    const [dpAvail, setDpAvail] = useState(() => (doc?.sales_order
        ? round2(num(doc.sales_order.dp) - num(doc.sales_order.dp_terpakai) + num(doc.dp_so))
        : 0));
    const [team, setTeam] = useState(initialTeam);

    const [lines, setLines] = useState(() => (doc?.items?.length
        ? doc.items.map((i) => ({
            ...emptyLine(),
            key: i.id,
            item_id: i.item_id,
            kode: i.item?.kode,
            nama: i.item?.nama,
            tipe: i.item?.tipe,
            image_url: i.item?.image_url || null,
            unit_id: i.unit_id,
            units: i.unit ? [{ unit_id: i.unit_id, nama: i.unit.kode, konversi: 1 }] : [],
            qty: Number(i.qty),
            harga: Number(i.harga),
            diskon: i.diskon || '',
            sumber_harga: i.sumber_harga || '',
            harga_manual: true, // dokumen lama: harga tidak diubah otomatis sampai user mengganti qty/satuan
            is_serial: Boolean(i.item?.is_serial),
            serials: i.serials || [],
            ref_id: i.sales_order_item_id || i.sale_item_id || null,
        }))
        : [emptyLine()]));

    const [active, setActive] = useState(0);
    const [pop, setPop] = useState(null);
    const [refList, setRefList] = useState([]);
    const [snIdx, setSnIdx] = useState(null);
    const [snPool, setSnPool] = useState([]);
    const [snFilter, setSnFilter] = useState('');
    const priceTimer = useRef({});

    const setF = (k, v) => setH((p) => ({ ...p, [k]: v }));
    const setL = (i, patch) => setLines((p) => p.map((r, x) => (x === i ? { ...r, ...patch } : r)));
    const customer = customers.find((c) => String(c.id) === String(h.customer_id));

    // ------------------------------------------------------------------ perhitungan
    const lineSub = (r) => round2(num(r.qty) * num(r.harga) * discountFactor(r.diskon));
    const subtotal = useMemo(() => round2(lines.reduce((s, r) => s + lineSub(r), 0)), [lines]);
    const potongan = useMemo(() => {
        if (String(h.diskon_nota || '').trim() !== '') return round2(subtotal - subtotal * discountFactor(h.diskon_nota));
        return Math.min(num(h.potongan), subtotal);
    }, [subtotal, h.diskon_nota, h.potongan]);
    const pajak = round2((subtotal - potongan) * num(h.pajak_persen) / 100);
    const total = Math.max(0, round2(subtotal - potongan + pajak + num(h.biaya_lain)));
    const dpPotong = isJual && h.sales_order_id ? Math.min(h.dp_so === '' ? dpAvail : num(h.dp_so), dpAvail, total) : 0;
    const tagihan = round2(total - dpPotong);
    const bayar = h.cara_bayar === 'KREDIT' ? 0 : (h.bayar === '' ? tagihan : num(h.bayar));
    const kembali = h.cara_bayar === 'TUNAI' ? Math.max(0, round2(bayar - tagihan)) : 0;
    const sisaPiutang = Math.max(0, round2(tagihan - Math.min(bayar, tagihan)));
    const porsiTotal = round2(team.reduce((s, t) => s + num(t.porsi_persen), 0));

    // ------------------------------------------------------------------ Multi Harga Jual otomatis
    const fetchPrice = (i, line) => {
        if (!line.item_id || !line.unit_id || line.harga_manual || line.ref_id || mode === 'retur') return;
        clearTimeout(priceTimer.current[line.key]);
        priceTimer.current[line.key] = setTimeout(async () => {
            const qs = new URLSearchParams({ item_id: line.item_id, unit_id: line.unit_id, qty: line.qty || 1, ...(h.customer_id ? { customer_id: h.customer_id } : {}) });
            const res = await fetch(`/penjualan/lookup/harga?${qs}`, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const p = await res.json();
            setLines((prev) => prev.map((r) => (r.key === line.key && !r.harga_manual ? { ...r, harga: p.harga, diskon: p.diskon || '', sumber_harga: p.sumber } : r)));
        }, 250);
    };

    // ganti pelanggan => hitung ulang harga semua baris otomatis (level/grup pelanggan)
    useEffect(() => {
        lines.forEach((l, i) => fetchPrice(i, l));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [h.customer_id]);

    // muat daftar satuan & stok untuk baris dokumen lama (multi satuan)
    useEffect(() => {
        lines.forEach(async (l) => {
            if (!l.item_id || l.units.length > 1) return;
            const qs = new URLSearchParams({ q: l.kode, warehouse_id: h.warehouse_id });
            const res = await fetch(`/penjualan/lookup/item?${qs}`, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const it = (await res.json()).find((x) => x.id === l.item_id);
            if (it) setLines((prev) => prev.map((r) => (r.key === l.key ? { ...r, units: it.units, image_url: it.image_url, tipe: it.tipe, stok: it.stok } : r)));
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const searchItem = async (i, q) => {
        setL(i, { kode: q });
        if (!q.trim()) { setPop(null); return; }
        const qs = new URLSearchParams({ q, warehouse_id: h.warehouse_id, ...(h.customer_id ? { customer_id: h.customer_id } : {}) });
        const res = await fetch(`/penjualan/lookup/item?${qs}`, { headers: { Accept: 'application/json' } });
        setPop({ idx: i, results: await res.json() });
    };

    // Enter di Kode Item: pilih item (kode/barcode persis, atau satu-satunya hasil), jangan submit form.
    const enterItem = async (e, i) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const q = (lines[i].kode || '').trim();
        if (!q || lines[i].ref_id) return;
        const qs = new URLSearchParams({ q, warehouse_id: h.warehouse_id, ...(h.customer_id ? { customer_id: h.customer_id } : {}) });
        const res = await fetch(`/penjualan/lookup/item?${qs}`, { headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        const results = await res.json();
        const lc = q.toLowerCase();
        const exact = results.find((x) => String(x.kode || '').toLowerCase() === lc || String(x.barcode || '').toLowerCase() === lc);
        if (exact || results.length === 1) {
            choose(i, exact || results[0]);
        } else {
            setPop({ idx: i, results });
        }
    };

    const choose = (i, it) => {
        setL(i, {
            item_id: it.id,
            kode: it.kode,
            nama: it.nama,
            tipe: it.tipe,
            image_url: it.image_url,
            units: it.units,
            unit_id: it.base_unit_id,
            stok: it.stok,
            harga: mode === 'retur' ? lines[i].harga : Number(it.resolved_price ?? it.harga_jual_default ?? 0),
            diskon: mode === 'retur' ? lines[i].diskon : (it.resolved_discount || ''),
            sumber_harga: it.sumber_harga || 'DEFAULT',
            harga_manual: false,
            is_serial: Boolean(it.is_serial),
            serials: [],
            ref_id: null,
        });
        setActive(i);
        setPop(null);
        if (i === lines.length - 1) setLines((p) => [...p, emptyLine()]);
    };

    const changeQtyOrUnit = (i, patch) => {
        const next = { ...lines[i], ...patch };
        if (patch.unit_id !== undefined) next.harga_manual = false; // ganti satuan => harga satuan baru
        if (patch.qty !== undefined && !next.ref_id && next.sumber_harga !== 'MANUAL') next.harga_manual = false;
        setL(i, next);
        fetchPrice(i, next);
    };

    // ------------------------------------------------------------------ tarik SO / faktur
    const loadRefList = async () => {
        if (!h.customer_id) return;
        const url = isJual ? `/penjualan/lookup/so?customer_id=${h.customer_id}` : `/penjualan/lookup/faktur?customer_id=${h.customer_id}`;
        const res = await fetch(url, { headers: { Accept: 'application/json' } });
        setRefList(await res.json());
    };

    const pullRef = async (id) => {
        const url = isJual ? `/penjualan/lookup/so/${id}` : `/penjualan/lookup/faktur/${id}`;
        const d = await (await fetch(url, { headers: { Accept: 'application/json' } })).json();
        const hdr = d.so || d.sale;
        setH((p) => ({
            ...p,
            warehouse_id: hdr.warehouse_id,
            sales_order_id: d.so ? hdr.id : '',
            so_no: d.so ? hdr.no_transaksi : '',
            sale_id: d.sale ? hdr.id : '',
            diskon_nota: hdr.diskon_nota || '',
            potongan: hdr.potongan ?? 0,
            pajak_persen: hdr.pajak_persen ?? 0,
            biaya_lain: hdr.biaya_lain ?? 0,
            dp_so: '',
        }));
        if (d.so) {
            setDpAvail(num(hdr.dp_sisa));
            if (hdr.salesperson_id && !team.length) setTeam([{ salesperson_id: hdr.salesperson_id, porsi_persen: 100 }]);
        }
        setLines(d.lines.map((l) => ({ ...emptyLine(), key: Math.random(), ...l, harga_manual: true, units: [{ unit_id: l.unit_id, nama: l.unit_nama, konversi: 1 }] })));
        setRefList([]);
        setActive(0);
    };

    const clearSO = () => {
        setH((p) => ({ ...p, sales_order_id: '', so_no: '', dp_so: '' }));
        setDpAvail(0);
        setLines((p) => p.map((l) => ({ ...l, ref_id: null })));
    };

    // ------------------------------------------------------------------ serial number
    const openSerial = async (i) => {
        setSnIdx(i);
        setSnFilter('');
        setSnPool([]);
        if (mode === 'retur') return;
        const l = lines[i];
        const res = await fetch(`/penjualan/lookup/serial?item_id=${l.item_id}&warehouse_id=${h.warehouse_id}`, { headers: { Accept: 'application/json' } });
        const pool = res.ok ? await res.json() : [];
        setSnPool(Array.from(new Set([...(l.serials || []), ...pool])));
    };
    const toggleSerial = (sn) => {
        const cur = lines[snIdx].serials || [];
        setL(snIdx, { serials: cur.includes(sn) ? cur.filter((x) => x !== sn) : [...cur, sn] });
    };

    // ------------------------------------------------------------------ tim sales
    const setTeamRow = (i, patch) => setTeam((p) => p.map((t, x) => (x === i ? { ...t, ...patch } : t)));
    const splitEven = () => setTeam((p) => {
        if (!p.length) return p;
        const even = Math.floor(10000 / p.length) / 100;
        return p.map((t, i) => ({ ...t, porsi_persen: i === p.length - 1 ? round2(100 - even * (p.length - 1)) : even }));
    });

    // ------------------------------------------------------------------ simpan
    const submit = (e) => {
        e?.preventDefault();
        const payload = {
            ...h,
            lines: lines.filter((l) => l.item_id).map((l) => ({
                item_id: l.item_id,
                unit_id: l.unit_id,
                qty: l.qty,
                harga: l.harga,
                diskon: l.diskon || null,
                sumber_harga: l.harga_manual && !l.ref_id && l.sumber_harga !== 'SO' ? (l.sumber_harga || 'MANUAL') : l.sumber_harga || null,
                ref_id: l.ref_id || null,
                serials: l.serials,
            })),
        };
        if (isJual) {
            payload.bayar = h.cara_bayar === 'KREDIT' ? 0 : (h.bayar === '' ? tagihan : h.bayar);
            payload.sales = team.filter((t) => t.salesperson_id);
            payload.salesperson_id = payload.sales[0]?.salesperson_id || '';
            payload.dp_so = h.sales_order_id ? dpPotong : null;
        }
        if (!isSO) {
            ['dp', 'dp_cara_bayar', 'dp_bank_id', 'dp_e_money_id', 'berlaku_sampai'].forEach((k) => delete payload[k]);
        }
        if (isEdit) router.put(`${basePath}/${doc.id}`, payload, { preserveScroll: true });
        else router.post(basePath, payload);
    };

    useEffect(() => {
        const hk = (e) => {
            if (e.key === 'F11') { e.preventDefault(); submit(); }
            if (e.key === 'Escape' && snIdx === null && !pop) router.visit(basePath);
        };
        window.addEventListener('keydown', hk);
        return () => window.removeEventListener('keydown', hk);
    });

    const snLine = snIdx !== null ? lines[snIdx] : null;
    const activeLine = lines[active] && lines[active].item_id ? lines[active] : null;
    const shownSn = snPool.filter((s) => s.toLowerCase().includes(snFilter.toLowerCase()));

    const baseline = useMemo(() => JSON.stringify([h, lines]), []);
    useUnsavedGuard(title, JSON.stringify([h, lines]) !== baseline, submit);

    return (
        <RibbonLayout title={title} activeWorkspaceTab={title} initialRibbon="penjualan" shortcutHints="[F11] : Simpan, [ESC] : Batal">
            <form onSubmit={submit} className="flex flex-1 flex-col overflow-hidden bg-[#f4f6f9]">
                {Object.keys(errors).length > 0 && (
                    <div className="border-b border-red-300 bg-red-50 px-3 py-1 text-[11.5px] text-red-700">
                        {Object.values(errors).flat().join(' • ')}
                    </div>
                )}
                {flash?.success && <div className="border-b border-green-300 bg-green-50 px-3 py-1 text-[11.5px] text-green-800">{flash.success}</div>}

                {/* ------------------------------------------------ header */}
                <div className="grid grid-cols-1 gap-x-4 gap-y-1.5 border-b border-[#c5cfd9] bg-[#eef2f6] p-2.5 text-[11.5px] md:grid-cols-3">
                    <label className="flex items-center gap-2"><span className="w-28 text-right">No Transaksi :</span><input readOnly value={doc?.no_transaksi || nextNo || 'AUTO'} className={`${inp} w-44 bg-[#e9edf2] font-mono`} /></label>
                    <div className="order-last flex items-center gap-3 text-[11px] md:col-span-3 md:justify-end">
                        <span>Jam : <input readOnly value={new Date().toTimeString().slice(0, 8).replace(/:/g, '.')} className={`${inp} w-20 bg-[#e9edf2]`} /></span>
                        <span>User : <input readOnly value={(authUser?.username || '').toUpperCase()} className={`${inp} w-24 bg-[#e9edf2]`} /></span>
                        <span>Dept. : <input readOnly value={warehouses.find((w) => String(w.id) === String(h.warehouse_id))?.kode || ''} className={`${inp} w-20 bg-[#e9edf2]`} /></span>
                    </div>
                    <label className="flex items-center gap-2"><span className="w-28 text-right">Tanggal :</span><input type="date" value={h.tanggal} onChange={(e) => setF('tanggal', e.target.value)} className={`${inp} w-40`} /></label>
                    <label className="flex items-center gap-2"><span className="w-28 text-right">Keluar dari :</span><select value={h.warehouse_id} onChange={(e) => setF('warehouse_id', e.target.value)} className={`${inp} w-44`}>{warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode} - {w.nama}</option>)}</select></label>

                    <label className="flex items-center gap-2">
                        <span className="w-28 text-right">Pelanggan :</span>
                        <select value={h.customer_id} disabled={Boolean(h.sales_order_id)} onChange={(e) => {
                            const cust = customers.find((c) => String(c.id) === e.target.value);
                            setH((p) => ({ ...p, customer_id: e.target.value, tempo_hari: cust?.jatuh_tempo_hari || p.tempo_hari }));
                        }} className={`${inp} flex-1`}>
                            <option value="">- pilih -</option>
                            {customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}
                        </select>
                    </label>
                    <div className="flex items-center gap-2 text-[11px] text-[#475569]">
                        <span className="w-28 text-right">Grup / Level :</span>
                        <span>{customer?.customer_group ? `${customer.customer_group.nama} • Level ${customer.customer_group.level_harga}` : 'Umum'}</span>
                        {isJual && customer && num(customer.limit_piutang) > 0 && <span className="ml-2">Limit: {rp(customer.limit_piutang)} • Piutang: {rp(customer.saldo_piutang)}</span>}
                    </div>

                    {isSO && (
                        <label className="flex items-center gap-2">
                            <span className="w-28 text-right">Sales :</span>
                            <select value={h.salesperson_id} onChange={(e) => setF('salesperson_id', e.target.value)} className={`${inp} w-44`}>
                                <option value="">- Umum -</option>
                                {salespeople.map((s) => <option key={s.id} value={s.id}>{s.kode} - {s.nama}</option>)}
                            </select>
                        </label>
                    )}
                    {isSO && <label className="flex items-center gap-2"><span className="w-28 text-right">Tgl Kirim :</span><input type="date" value={h.tgl_kirim} onChange={(e) => setF('tgl_kirim', e.target.value)} className={`${inp} w-40`} /></label>}
                    {isSO && <label className="flex items-center gap-2"><span className="w-28 text-right">Penawaran s/d :</span><input type="date" value={h.berlaku_sampai || ''} onChange={(e) => setF('berlaku_sampai', e.target.value)} className={`${inp} w-40`} title="Masa berlaku jika dicetak sebagai Penawaran Harga" /></label>}

                    {isJual && <label className="flex items-center gap-2"><span className="w-28 text-right">No Faktur Pajak :</span><input value={h.no_faktur_pajak} onChange={(e) => setF('no_faktur_pajak', e.target.value)} className={`${inp} w-44 font-mono`} /></label>}

                    {(isJual || mode === 'retur') && (
                        <div className="flex items-center gap-2">
                            <span className="w-28 text-right">{isJual ? 'Pesanan (SO) :' : 'Faktur Jual :'}</span>
                            {isJual && h.sales_order_id
                                ? <><span className="font-mono font-semibold">{h.so_no || `#${h.sales_order_id}`}</span>{!isEdit && <button type="button" onClick={clearSO} className="text-red-600">×</button>}</>
                                : <button type="button" onClick={loadRefList} className={btn}>Tarik {isJual ? 'Pesanan' : 'Faktur'}…</button>}
                        </div>
                    )}
                    {mode === 'retur' && (
                        <div className="flex items-center gap-2">
                            <span className="w-28 text-right">Kembalikan Uang :</span>
                            <select value={h.cara_refund} onChange={(e) => setF('cara_refund', e.target.value)} className={`${inp} w-28`}><option value="TUNAI">Tunai</option><option value="TRANSFER">Bank</option><option value="EMONEY">E-Money</option></select>
                            {h.cara_refund === 'TRANSFER' && <select value={h.bank_id} onChange={(e) => setF('bank_id', e.target.value)} className={`${inp} w-36`}><option value="">- Bank -</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select>}
                            {h.cara_refund === 'EMONEY' && <select value={h.e_money_id} onChange={(e) => setF('e_money_id', e.target.value)} className={`${inp} w-36`}><option value="">- E-Money -</option>{eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select>}
                            <span className="text-[10.5px] text-[#64748b]">(hanya untuk porsi yang melebihi sisa piutang)</span>
                        </div>
                    )}
                </div>

                {/* ------------------------------------------------ 4 sales + porsi komisi */}
                {isJual && (
                    <div className="flex flex-wrap items-center gap-2 border-b border-[#c5cfd9] bg-[#f7f9fb] px-2.5 py-1.5 text-[11.5px]">
                        <span className="w-28 text-right font-semibold">Sales :</span>
                        {team.map((t, i) => (
                            <span key={i} className="flex items-center gap-1 rounded border border-[#c5cfd9] bg-white px-1.5 py-0.5">
                                <span className="text-[#64748b]">{i + 1}.</span>
                                <select value={t.salesperson_id} onChange={(e) => setTeamRow(i, { salesperson_id: e.target.value })} className={`${inp} w-36`}>
                                    <option value="">- pilih -</option>
                                    {salespeople.map((s) => <option key={s.id} value={s.id} disabled={team.some((x, xi) => xi !== i && String(x.salesperson_id) === String(s.id))}>{s.kode} - {s.nama}</option>)}
                                </select>
                                <input type="number" min="0" max="100" step="0.01" value={t.porsi_persen} onChange={(e) => setTeamRow(i, { porsi_persen: e.target.value })} className={`${inp} w-16 text-right`} title="Porsi komisi (%)" />%
                                <button type="button" onClick={() => setTeam((p) => p.filter((_, x) => x !== i))} className="text-red-600">×</button>
                            </span>
                        ))}
                        {team.length < MAX_SALES && <button type="button" onClick={() => setTeam((p) => [...p, { salesperson_id: '', porsi_persen: p.length ? 0 : 100 }])} className={btn}>+ Sales</button>}
                        {team.length > 1 && <button type="button" onClick={splitEven} className={btn}>Bagi Rata</button>}
                        {team.length > 0 && <span className={porsiTotal === 100 ? 'text-green-700' : 'font-semibold text-red-600'}>Total porsi: {porsiTotal}%</span>}
                    </div>
                )}

                {refList.length > 0 && (
                    <div className="border-b border-[#9aa7b8] bg-[#fffde7] p-2 text-[11.5px]">
                        <div className="mb-1 flex justify-between font-semibold">
                            <span>Pilih dokumen referensi:</span>
                            <button type="button" onClick={() => setRefList([])} className="text-red-600">Tutup</button>
                        </div>
                        <div className="flex flex-wrap gap-1.5">
                            {refList.map((r) => (
                                <button key={r.id} type="button" onClick={() => pullRef(r.id)} className={btn}>
                                    {r.no_transaksi} ({r.tanggal?.slice(0, 10)}) — {rp(r.total)}{num(r.dp_sisa) > 0 ? ` • DP ${rp(r.dp_sisa)}` : ''}
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                {/* ------------------------------------------------ detail item + gambar */}
                <div className="flex flex-1 overflow-hidden">
                    <div className="relative flex-1 overflow-auto bg-white">
                        <table className="w-full border-collapse text-[11.5px]">
                            <thead className="sticky top-0 z-10 bg-[#dfe6ee] text-[#1f2937]">
                                <tr>{['No', 'Kode Item', 'Keterangan', 'Jumlah', 'Satuan', 'Harga', 'Pot (%)', 'Total', mode === 'retur' ? '' : 'Stok', 'Serial', ''].map((t, i) => <th key={i} className="border border-[#c5cfd9] px-2 py-1 text-left font-semibold">{t}</th>)}</tr>
                            </thead>
                            <tbody>
                                {lines.map((l, i) => (
                                    <tr key={l.key} onClick={() => setActive(i)} className={active === i ? 'bg-[#eaf3fd]' : 'hover:bg-[#f6f9fd]'}>
                                        <td className="border border-[#e2e7ed] px-2 text-center text-[#64748b]">{i + 1}</td>
                                        <td className="w-36 border border-[#e2e7ed] p-0.5"><input value={l.kode} readOnly={Boolean(l.ref_id)} onChange={(e) => searchItem(i, e.target.value)} onKeyDown={(e) => enterItem(e, i)} placeholder="Cari kode/nama/barcode" className="w-full px-1 py-0.5 focus:bg-[#fffde7] focus:outline-none" /></td>
                                        <td className="border border-[#e2e7ed] px-2">
                                            {l.nama}
                                            {l.tipe === 'rakitan' && <span className="ml-1 rounded bg-[#ede9fe] px-1 text-[10px] text-[#6d28d9]">Rakitan</span>}
                                        </td>
                                        <td className="w-20 border border-[#e2e7ed] p-0.5"><input type="number" step="0.01" min="0" value={l.qty} onChange={(e) => changeQtyOrUnit(i, { qty: e.target.value })} className="w-full px-1 py-0.5 text-right focus:outline-none" /></td>
                                        <td className="w-24 border border-[#e2e7ed] p-0.5">
                                            <select value={l.unit_id} disabled={Boolean(l.ref_id)} onChange={(e) => changeQtyOrUnit(i, { unit_id: e.target.value })} className="w-full bg-transparent py-0.5">
                                                {l.units.map((u) => <option key={u.unit_id} value={u.unit_id}>{u.nama}{num(u.konversi) > 1 ? ` (${num(u.konversi)})` : ''}</option>)}
                                            </select>
                                        </td>
                                        <td className="w-32 border border-[#e2e7ed] p-0.5">
                                            <input type="number" step="0.01" min="0" value={l.harga} onChange={(e) => setL(i, { harga: e.target.value, harga_manual: true, sumber_harga: 'MANUAL' })} className="w-full px-1 py-0.5 text-right focus:outline-none" />
                                            {l.sumber_harga && l.sumber_harga !== 'DEFAULT' && <div className="px-1 text-right text-[9.5px] text-[#2563eb]">{SUMBER[l.sumber_harga] || l.sumber_harga}</div>}
                                        </td>
                                        <td className="w-24 border border-[#e2e7ed] p-0.5"><input value={l.diskon} onChange={(e) => setL(i, { diskon: e.target.value })} placeholder="10+5+2" className="w-full px-1 py-0.5 text-right focus:outline-none" /></td>
                                        <td className="w-32 border border-[#e2e7ed] px-2 text-right font-medium">{rp(lineSub(l))}</td>
                                        <td className={`w-16 border border-[#e2e7ed] px-1 text-right ${l.stok !== null && l.stok !== undefined && num(l.stok) < num(l.qty) ? 'font-semibold text-red-600' : 'text-[#475569]'}`}>{mode !== 'retur' && l.stok !== null && l.stok !== undefined ? num(l.stok) : ''}</td>
                                        <td className="w-20 border border-[#e2e7ed] text-center">{l.is_serial && <button type="button" onClick={() => openSerial(i)} className={`text-[11px] underline ${l.serials.length === Math.round(num(l.qty)) ? 'text-blue-700' : 'text-red-600'}`}>SN ({l.serials.length})</button>}</td>
                                        <td className="w-8 border border-[#e2e7ed] text-center"><button type="button" onClick={() => setLines((p) => (p.length > 1 ? p.filter((_, x) => x !== i) : [emptyLine()]))} className="text-red-600">×</button></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <button type="button" onClick={() => setLines((p) => [...p, emptyLine()])} className={`${btn} m-2`}>+ Tambah Baris</button>

                        {pop && pop.results.length > 0 && (
                            <div className="fixed left-48 top-60 z-40 max-h-72 w-[30rem] overflow-auto border border-[#6a90b8] bg-white shadow-lg">
                                <div className="flex justify-between bg-[#dce6f2] px-2 py-1 text-[11px] font-semibold"><span>Pilih Item</span><button type="button" onClick={() => setPop(null)}>×</button></div>
                                {pop.results.map((it) => (
                                    <div key={it.id} onClick={() => choose(pop.idx, it)} className="flex cursor-pointer items-center gap-2 px-2 py-1 hover:bg-[#cfe3fb]">
                                        {it.image_url ? <img src={it.image_url} alt="" className="h-7 w-7 border object-cover" /> : <div className="h-7 w-7 border bg-[#f1f5f9]" />}
                                        <span className="flex-1">{it.kode} — {it.nama}{it.tipe === 'rakitan' ? ' (Rakitan)' : ''}</span>
                                        {it.stok !== null && it.stok !== undefined && <span className="text-[10.5px] text-[#64748b]">stok {num(it.stok)}</span>}
                                        <span className="font-mono text-[#475569]">{rp(it.resolved_price ?? it.harga_jual_default)}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {mode !== 'retur' && (
                        <aside className="hidden w-56 shrink-0 flex-col border-l border-[#c5cfd9] bg-[#f7f9fb] p-2 text-[11px] lg:flex">
                            <div className="mb-1 font-semibold text-[#334155]">Gambar Item</div>
                            <div className="flex h-44 items-center justify-center border border-[#c5cfd9] bg-white">
                                {activeLine?.image_url ? <img src={activeLine.image_url} alt={activeLine.nama} className="max-h-full max-w-full object-contain" /> : <span className="text-[#94a3b8]">Tidak ada gambar</span>}
                            </div>
                            {activeLine && (
                                <div className="mt-2 space-y-0.5">
                                    <div className="font-semibold">{activeLine.kode}</div>
                                    <div>{activeLine.nama}</div>
                                    {activeLine.stok !== null && activeLine.stok !== undefined && <div>Stok gudang: {num(activeLine.stok)}</div>}
                                    {activeLine.sumber_harga && <div>Harga: {SUMBER[activeLine.sumber_harga] || activeLine.sumber_harga}</div>}
                                    {activeLine.tipe === 'rakitan' && <div className="text-[#6d28d9]">Stok komponen rakitan divalidasi saat simpan.</div>}
                                </div>
                            )}
                        </aside>
                    )}
                </div>

                {/* ------------------------------------------------ footer */}
                <div className="grid grid-cols-1 gap-4 border-t border-[#c5cfd9] bg-[#eef2f6] p-2.5 text-[11.5px] md:grid-cols-2">
                    <div className="space-y-1.5">
                        <label className="flex items-center gap-2"><span className="w-24 text-right">Keterangan :</span><input value={h.keterangan} onChange={(e) => setF('keterangan', e.target.value)} className={`${inp} flex-1`} /></label>

                        {isSO && (
                            <div className="flex flex-wrap items-center gap-2 rounded border border-[#c5cfd9] bg-white p-1.5">
                                <span className="w-24 text-right font-semibold">DP Pesanan :</span>
                                <input type="number" min="0" step="0.01" value={h.dp} onChange={(e) => setF('dp', e.target.value)} className={`${inp} w-32 text-right`} />
                                <select value={h.dp_cara_bayar} onChange={(e) => setF('dp_cara_bayar', e.target.value)} className={`${inp} w-28`}>
                                    <option value="TUNAI">Tunai</option><option value="TRANSFER">Transfer</option><option value="EMONEY">E-Money</option>
                                </select>
                                {h.dp_cara_bayar === 'TRANSFER' && <select value={h.dp_bank_id || ''} onChange={(e) => setF('dp_bank_id', e.target.value)} className={`${inp} w-36`}><option value="">- Bank -</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select>}
                                {h.dp_cara_bayar === 'EMONEY' && <select value={h.dp_e_money_id || ''} onChange={(e) => setF('dp_e_money_id', e.target.value)} className={`${inp} w-36`}><option value="">- E-Money -</option>{eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select>}
                                {doc && num(doc.dp_terpakai) > 0 && <span className="text-[#475569]">Terpakai {rp(doc.dp_terpakai)}</span>}
                                <span className="w-full pl-[6.5rem] text-[10.5px] text-[#64748b]">DP dijurnal sebagai Uang Muka Penjualan dan dipotong otomatis saat pesanan ditarik ke faktur.</span>
                            </div>
                        )}

                        {isJual && (
                            <div className="flex flex-wrap items-center gap-2">
                                <label className="flex items-center gap-2"><span className="w-24 text-right">Cara Bayar :</span>
                                    <select value={h.cara_bayar} onChange={(e) => setF('cara_bayar', e.target.value)} className={`${inp} w-32`}>
                                        {[['TUNAI', 'Tunai'], ['KREDIT', 'Kredit (Piutang)'], ['TRANSFER', 'Transfer'], ['EMONEY', 'E-Money'], ['BG_CEK', 'BG / Cek']].map(([v, t]) => <option key={v} value={v}>{t}</option>)}
                                    </select>
                                </label>
                                <label className="flex items-center gap-1">Tempo (hari): <input type="number" min="0" value={h.tempo_hari} onChange={(e) => setF('tempo_hari', e.target.value)} className={`${inp} w-14 text-right`} /></label>
                                {h.cara_bayar !== 'KREDIT' && <label className="flex items-center gap-1">Bayar: <input type="number" min="0" value={h.bayar} placeholder={tagihan} onChange={(e) => setF('bayar', e.target.value)} className={`${inp} w-28 text-right`} /></label>}
                                {['TRANSFER', 'BG_CEK'].includes(h.cara_bayar) && <select value={h.bank_id} onChange={(e) => setF('bank_id', e.target.value)} className={`${inp} w-36`}><option value="">- Bank -</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select>}
                                {h.cara_bayar === 'EMONEY' && <select value={h.e_money_id} onChange={(e) => setF('e_money_id', e.target.value)} className={`${inp} w-36`}><option value="">- E-Money -</option>{eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select>}
                                {h.cara_bayar === 'BG_CEK' && <>
                                    <label className="flex items-center gap-1">No BG: <input value={h.no_bg} onChange={(e) => setF('no_bg', e.target.value)} className={`${inp} w-28`} /></label>
                                    <label className="flex items-center gap-1">JT BG: <input type="date" value={h.tgl_jatuh_tempo_bg} onChange={(e) => setF('tgl_jatuh_tempo_bg', e.target.value)} className={inp} /></label>
                                </>}
                            </div>
                        )}
                    </div>

                    <div className="ml-auto w-full max-w-sm space-y-1">
                        <div className="flex justify-between"><span>Sub Total :</span><span className="font-semibold">{rp(subtotal)}</span></div>
                        {mode !== 'retur' && <>
                            <div className="flex items-center justify-between gap-2"><span>Diskon Nota (%) :</span>
                                <span className="flex items-center gap-1">
                                    <input value={h.diskon_nota} onChange={(e) => setF('diskon_nota', e.target.value)} placeholder="5+2" className={`${inp} w-20 text-right`} />
                                    <input type="number" min="0" value={String(h.diskon_nota || '').trim() ? potongan : h.potongan} disabled={Boolean(String(h.diskon_nota || '').trim())} onChange={(e) => setF('potongan', e.target.value)} className={`${inp} w-28 text-right`} title="Potongan nominal" />
                                </span>
                            </div>
                            <div className="flex items-center justify-between"><span>Pajak (%) :</span><span><input type="number" min="0" max="100" value={h.pajak_persen} onChange={(e) => setF('pajak_persen', e.target.value)} className={`${inp} w-16 text-right`} /> <span className="inline-block w-28 text-right">{rp(pajak)}</span></span></div>
                            <div className="flex items-center justify-between"><span>Biaya Lain :</span><input type="number" min="0" value={h.biaya_lain} onChange={(e) => setF('biaya_lain', e.target.value)} className={`${inp} w-28 text-right`} /></div>
                        </>}
                        <div className="flex justify-between border-t border-[#9aa7b8] pt-1 text-[13px] font-bold"><span>Total Akhir :</span><span>Rp {rp(total)}</span></div>
                        {isSO && num(h.dp) > 0 && <div className="flex justify-between text-[#475569]"><span>DP Diterima :</span><span>{rp(h.dp)} • Sisa {rp(Math.max(0, total - num(h.dp)))}</span></div>}
                        {isJual && h.sales_order_id && (
                            <div className="flex items-center justify-between"><span>Potong DP SO (maks {rp(Math.min(dpAvail, total))}) :</span>
                                <input type="number" min="0" step="0.01" value={h.dp_so === '' ? dpPotong : h.dp_so} onChange={(e) => setF('dp_so', e.target.value)} className={`${inp} w-28 text-right`} />
                            </div>
                        )}
                        {isJual && <>
                            {dpPotong > 0 && <div className="flex justify-between font-semibold"><span>Sisa Tagihan :</span><span>{rp(tagihan)}</span></div>}
                            {h.cara_bayar === 'TUNAI' && kembali > 0 && <div className="flex justify-between"><span>Kembali :</span><span>{rp(kembali)}</span></div>}
                            {sisaPiutang > 0 && <div className="flex justify-between text-[#b45309]"><span>Piutang :</span><span>{rp(sisaPiutang)}</span></div>}
                        </>}
                    </div>
                </div>

                <div className="flex items-center justify-between border-t border-[#c5cfd9] bg-[#e4e9ef] px-3 py-1.5">
                    <div className="flex gap-2">
                        <button type="button" disabled={!isEdit} onClick={() => router.visit(`${basePath}/baru`)} className={btn}>Tambah</button>
                        <button type="submit" className={`${btn} font-semibold`}>Simpan</button>
                        <button type="button" onClick={() => router.visit(basePath)} className={btn}>Batal</button>
                        <button type="button" disabled={!isEdit} onClick={() => window.open(`${basePath}/${doc.id}/cetak`, '_blank')} className={btn}>{isSO ? 'Cetak Pesanan' : 'Cetak'}</button>
                        {isEdit && isSO && <button type="button" onClick={() => window.open(`${basePath}/${doc.id}/cetak?jenis=penawaran`, '_blank')} className={btn}>Cetak Penawaran Harga</button>}
                        {isJual && <button type="submit" className={btn}>Bayar [END]</button>}
                    </div>
                    <div className="flex items-center gap-4">
                        <span className="text-[11px] text-[#475569]">{num(lines.filter((l) => l.item_id).length)} item</span>
                        <span className="text-[12px] font-bold text-red-600">.:: VERSI TRIAL ::.</span>
                        <button type="button" onClick={() => router.visit('/')} className={btn}>Tutup</button>
                    </div>
                </div>
            </form>

            {/* ------------------------------------------------ pilih multi serial number */}
            {snLine && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/30">
                    <div className="w-[26rem] border border-[#6a90b8] bg-white p-3 text-[11.5px] shadow-xl">
                        <div className="mb-2 flex justify-between font-semibold"><span>Nomor Serial: {snLine.kode} — {snLine.nama}</span><span className={snLine.serials.length === Math.round(num(snLine.qty)) ? 'text-green-700' : 'text-red-600'}>{snLine.serials.length}/{Math.round(num(snLine.qty))}</span></div>
                        {mode === 'retur' ? (
                            <textarea rows={6} value={(snLine.serials || []).join('\n')} onChange={(e) => setL(snIdx, { serials: e.target.value.split(/[\n,]+/).map((s) => s.trim()).filter(Boolean) })} placeholder="Satu nomor serial per baris" className={`${inp} w-full`} />
                        ) : (
                            <>
                                <input value={snFilter} onChange={(e) => setSnFilter(e.target.value)} placeholder="Cari nomor serial…" className={`${inp} mb-1.5 w-full`} />
                                <div className="max-h-64 overflow-auto border border-[#e2e7ed]">
                                    {shownSn.length === 0 && <div className="p-2 text-[#94a3b8]">Tidak ada serial tersedia di gudang ini.</div>}
                                    {shownSn.map((sn) => (
                                        <label key={sn} className="flex cursor-pointer items-center gap-2 border-b border-[#f1f5f9] px-2 py-0.5 hover:bg-[#f6f9fd]">
                                            <input type="checkbox" checked={snLine.serials.includes(sn)} onChange={() => toggleSerial(sn)} />
                                            <span className="font-mono">{sn}</span>
                                        </label>
                                    ))}
                                </div>
                            </>
                        )}
                        <div className="mt-2 flex justify-between">
                            {mode !== 'retur' && <button type="button" onClick={() => setL(snIdx, { serials: snPool.slice(0, Math.round(num(snLine.qty))) })} className={btn}>Pilih otomatis</button>}
                            <button type="button" onClick={() => setSnIdx(null)} className={`${btn} ml-auto`}>Selesai</button>
                        </div>
                    </div>
                </div>
            )}
        </RibbonLayout>
    );
}
