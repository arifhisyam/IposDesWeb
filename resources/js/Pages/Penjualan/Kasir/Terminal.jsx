import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { discountFactor, num, rp } from '../../Pembelian/Shared/money';
import {
    METODE, calcPayments, loadDisplaySettings, loadReceiptSettings, publishDisplay, round2,
    saveDisplaySettings, saveReceiptSettings, todayLocal,
} from './posShared';

const inp = 'border border-[#94a3b8] bg-white px-2 py-1 text-[13px] focus:border-[#2563eb] focus:outline-none';
const btn = 'rounded border border-[#94a3b8] bg-gradient-to-b from-white to-[#e2e8f0] px-3 py-1.5 text-[12px] font-medium hover:border-[#2563eb] disabled:opacity-50';
const MAX_SALES = 4;

const xsrf = () => {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return m ? decodeURIComponent(m[1]) : '';
};
const api = async (url, method = 'GET', body = null) => {
    const res = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() },
        body: body ? JSON.stringify(body) : undefined,
    });
    let data = null;
    try { data = await res.json(); } catch { /* bukan JSON */ }
    if (!res.ok) throw new Error(data?.message || `Permintaan gagal (${res.status})`);
    return data;
};

function Modal({ title, onClose, children, width = 'max-w-lg', footer = null }) {
    return (
        <div className="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" onMouseDown={(e) => e.target === e.currentTarget && onClose?.()}>
            <div className={`flex max-h-[92vh] w-full ${width} flex-col overflow-hidden rounded border border-[#475569] bg-[#f8fafc] shadow-2xl`}>
                <div className="flex items-center justify-between bg-[#1e293b] px-3 py-2 text-[13px] font-semibold text-white">
                    <span>{title}</span>
                    <button type="button" onClick={onClose} className="px-1 text-[#cbd5e1] hover:text-white" aria-label="Tutup">✕</button>
                </div>
                <div className="flex-1 overflow-auto p-3 text-[13px]">{children}</div>
                {footer && <div className="flex items-center justify-end gap-2 border-t border-[#cbd5e1] bg-[#e2e8f0] px-3 py-2">{footer}</div>}
            </div>
        </div>
    );
}

export default function KasirTerminal({ nextNo, kasir, toko, customers = [], salespeople = [], warehouses = [], banks = [], eMoneys = [] }) {
    const { errors = {} } = usePage().props;
    const scanRef = useRef(null);

    const defaultCustomer = customers.find((c) => String(c.kode).toUpperCase() === 'UMUM') || customers[0];
    const [customerId, setCustomerId] = useState(defaultCustomer?.id || '');
    const [warehouseId, setWarehouseId] = useState(warehouses[0]?.id || '');
    const [sales, setSales] = useState([{ salesperson_id: '', porsi_persen: '' }]);
    const [cart, setCart] = useState([]);
    const [sel, setSel] = useState(-1);
    const [active, setActive] = useState(null); // item aktif (gambar & info)
    const [diskonNota, setDiskonNota] = useState('');
    const [pajak, setPajak] = useState(0);
    const [scan, setScan] = useState('');
    const [modal, setModal] = useState(null); // search | pay | edit | sales | hold | recall | confirmNew | settings
    const [notice, setNotice] = useState('');
    const [point, setPoint] = useState({ saldo: 0, mode: 'none', nilai_tukar: 0, bisa_tukar: false, alasan: null });
    const [poinTukar, setPoinTukar] = useState('');
    const [pay, setPay] = useState({ rows: [{ id: 1, metode: 'TUNAI', jumlah: '', bank_id: '', e_money_id: '', no_ref: '' }] });
    const [busy, setBusy] = useState(false);
    const [now, setNow] = useState(new Date());
    const [dispSet, setDispSet] = useState(() => loadDisplaySettings());
    const [rcpSet, setRcpSet] = useState(() => loadReceiptSettings());
    const [isFs, setIsFs] = useState(false);

    const cartRef = useRef(cart);
    cartRef.current = cart;
    const customer = useMemo(() => customers.find((c) => String(c.id) === String(customerId)), [customers, customerId]);

    const flash = useCallback((m) => {
        setNotice(m);
        window.clearTimeout(flash.t);
        flash.t = window.setTimeout(() => setNotice(''), 3500);
    }, []);

    // ------------------------------------------------------------------ jam, fullscreen
    useEffect(() => {
        const t = window.setInterval(() => setNow(new Date()), 1000);
        const onFs = () => setIsFs(Boolean(document.fullscreenElement));
        document.addEventListener('fullscreenchange', onFs);
        return () => { window.clearInterval(t); document.removeEventListener('fullscreenchange', onFs); };
    }, []);
    const toggleFs = () => {
        if (document.fullscreenElement) document.exitFullscreen?.();
        else document.documentElement.requestFullscreen?.().catch(() => flash('Browser menolak mode layar penuh.'));
    };

    // ------------------------------------------------------------------ perhitungan
    const konv = (l) => Number(l.units?.find((u) => String(u.unit_id) === String(l.unit_id))?.konversi || 1);
    const qtyBase = (l) => num(l.qty) * konv(l);
    const lineSub = (l) => (l.tukar_poin ? 0 : round2(num(l.qty) * num(l.harga) * discountFactor(l.diskon)));

    const subtotal = useMemo(() => round2(cart.reduce((s, l) => s + lineSub(l), 0)), [cart]);
    const potNota = round2(subtotal - subtotal * discountFactor(diskonNota));
    const pointDiskonPoin = point.mode === 'discount' ? num(poinTukar) : 0;
    const pointValue = round2(pointDiskonPoin * point.nilai_tukar);
    const potongan = round2(potNota + pointValue);
    const pajakNominal = round2((subtotal - potongan) * num(pajak) / 100);
    const total = Math.max(0, round2(subtotal - potongan + pajakNominal));
    const giftPoints = round2(cart.reduce((s, l) => s + (l.tukar_poin ? qtyBase(l) * num(l.poin_tukar) : 0), 0));
    const maxPoinDiskon = point.mode === 'discount' && point.nilai_tukar > 0
        ? Math.max(0, Math.min(Math.floor(point.saldo), Math.floor(round2(subtotal - potNota) / point.nilai_tukar))) : 0;
    const pc = useMemo(() => calcPayments(pay.rows, total), [pay.rows, total]);

    const issues = useMemo(() => {
        const out = [];
        cart.forEach((l) => {
            if (l.is_serial && (l.serials || []).length !== Math.round(qtyBase(l))) out.push(`Pilih ${Math.round(qtyBase(l))} nomor serial untuk ${l.nama}`);
            if (num(l.qty) <= 0) out.push(`Qty ${l.nama} tidak valid`);
        });
        if (pointDiskonPoin + giftPoints > point.saldo + 0.0001) out.push('Point pelanggan tidak mencukupi');
        if (pointDiskonPoin > maxPoinDiskon) out.push('Tukar point melebihi batas');
        return out;
    }, [cart, pointDiskonPoin, giftPoints, point.saldo, maxPoinDiskon]);

    // ------------------------------------------------------------------ harga otomatis (Multi Harga Jual)
    const repriceLine = useCallback(async (key, patch = {}) => {
        const l0 = cartRef.current.find((c) => c.key === key);
        if (!l0) return;
        const l = { ...l0, ...patch };
        setCart((p) => p.map((c) => (c.key === key ? { ...c, ...patch } : c)));
        if (l.manual || l.tukar_poin || !customerId) return;
        try {
            const q = new URLSearchParams({ item_id: l.item_id, unit_id: l.unit_id, qty: num(l.qty) || 1, customer_id: customerId });
            const r = await api(`/penjualan/lookup/harga?${q}`);
            setCart((p) => p.map((c) => (c.key === key && !c.manual && String(c.unit_id) === String(l.unit_id) && num(c.qty) === num(l.qty)
                ? { ...c, harga: r.harga, diskon: r.diskon || '', sumber: r.sumber } : c)));
        } catch { /* biarkan harga terakhir */ }
    }, [customerId]);

    useEffect(() => {
        cartRef.current.forEach((l) => { if (!l.manual && !l.tukar_poin) repriceLine(l.key); });
    }, [customerId]); // eslint-disable-line react-hooks/exhaustive-deps

    // point pelanggan
    useEffect(() => {
        setPoinTukar('');
        if (!customerId) return;
        api(`/penjualan/kasir/point/${customerId}`).then(setPoint).catch(() => setPoint({ saldo: 0, mode: 'none', nilai_tukar: 0, bisa_tukar: false, alasan: null }));
    }, [customerId]);

    // ------------------------------------------------------------------ item
    const lookup = (q) => {
        const p = new URLSearchParams({ q, customer_id: customerId, warehouse_id: warehouseId });
        return api(`/penjualan/lookup/item?${p}`);
    };

    const addItem = (it, qty = 1) => {
        const cur = cartRef.current;
        setActive(it);
        const idx = cur.findIndex((c) => c.item_id === it.id && String(c.unit_id) === String(it.base_unit_id) && !c.is_serial && !c.tukar_poin);
        if (idx >= 0) {
            repriceLine(cur[idx].key, { qty: round2(num(cur[idx].qty) + qty) });
            setSel(idx);
        } else {
            const line = {
                key: `${Date.now()}-${Math.random()}`,
                item_id: it.id, kode: it.kode, nama: it.nama, tipe: it.tipe,
                unit_id: it.base_unit_id, units: it.units || [], qty,
                harga: Number(it.resolved_price ?? it.harga_jual_default ?? 0), diskon: it.resolved_discount || '',
                manual: false, sumber: it.sumber_harga, is_serial: Boolean(it.is_serial), serials: [],
                stok: it.stok, image_url: it.image_url, poin_tukar: Number(it.poin_tukar || 0), tukar_poin: false,
            };
            setCart((p) => [...p, line]);
            setSel(cur.length);
            if (qty !== 1) window.setTimeout(() => repriceLine(line.key, {}), 0);
            if (it.is_serial) setModal({ type: 'edit', key: line.key });
        }
        setScan('');
        scanRef.current?.focus();
    };

    const doScan = async (raw) => {
        let text = raw.trim();
        if (!text) return;
        let qty = 1;
        const mult = text.match(/^(\d+(?:[.,]\d+)?)\s*[*xX]\s*(.+)$/); // "5*8991234" = 5 pcs
        if (mult) { qty = num(mult[1]); text = mult[2].trim(); }
        try {
            const list = await lookup(text);
            const exact = list.find((x) => String(x.barcode) === text || String(x.kode).toLowerCase() === text.toLowerCase());
            if (exact) return addItem(exact, qty);
            if (list.length === 1) return addItem(list[0], qty);
            if (list.length === 0) { flash(`Item "${text}" tidak ditemukan.`); setScan(''); return; }
            setModal({ type: 'search', q: text, preset: list });
        } catch (e) { flash(e.message); }
    };

    // ------------------------------------------------------------------ transaksi
    const resetAll = () => {
        setCart([]); setSel(-1); setActive(null); setDiskonNota(''); setPajak(0); setPoinTukar(''); setScan('');
        setSales([{ salesperson_id: '', porsi_persen: '' }]);
        setPay({ rows: [{ id: 1, metode: 'TUNAI', jumlah: '', bank_id: '', e_money_id: '', no_ref: '' }] });
        setModal(null);
        scanRef.current?.focus();
    };

    const openPay = () => {
        if (!cart.length) return flash('Keranjang masih kosong.');
        if (issues.length) return flash(issues[0]);
        setPay({ rows: total > 0 ? [{ id: Date.now(), metode: 'TUNAI', jumlah: '', bank_id: '', e_money_id: '', no_ref: '' }] : [] });
        setModal({ type: 'pay' });
    };

    const submit = () => {
        if (busy || !pc.valid || issues.length) return;
        const payments = pay.rows.filter((r) => num(r.jumlah) > 0).map((r) => ({
            metode: r.metode, jumlah: num(r.jumlah),
            bank_id: ['DEBIT', 'KREDIT', 'TRANSFER'].includes(r.metode) ? r.bank_id || null : null,
            e_money_id: r.metode === 'EMONEY' ? r.e_money_id || null : null,
            no_ref: r.no_ref || null,
        }));
        for (const p of payments) {
            if (['DEBIT', 'KREDIT', 'TRANSFER'].includes(p.metode) && !p.bank_id) return flash('Pilih Bank untuk pembayaran kartu/transfer.');
            if (p.metode === 'EMONEY' && !p.e_money_id) return flash('Pilih E-Money.');
        }
        const team = sales.filter((s) => s.salesperson_id).map((s) => ({ salesperson_id: s.salesperson_id, porsi_persen: s.porsi_persen === '' ? null : num(s.porsi_persen) }));
        setBusy(true);
        if (dispSet.aktif) publishDisplay(dispSet.terminal, { stage: 'done', toko, total, dibayar: pc.dibayar, kembalian: pc.kembalian, items: [] });
        router.post('/penjualan/kasir', {
            tanggal: todayLocal(),
            customer_id: customerId,
            warehouse_id: warehouseId,
            sales: team,
            diskon_nota: diskonNota || null,
            pajak_persen: num(pajak),
            tukar_poin: pointDiskonPoin || null,
            payments,
            lines: cart.map((c) => ({
                item_id: c.item_id, unit_id: c.unit_id, qty: num(c.qty),
                harga: c.tukar_poin ? 0 : num(c.harga), diskon: c.tukar_poin ? null : c.diskon || null,
                tukar_poin: c.tukar_poin || undefined, serials: c.is_serial ? c.serials : undefined,
            })),
        }, {
            preserveScroll: true,
            onError: (e) => { setBusy(false); flash(Object.values(e).flat()[0] || 'Transaksi gagal disimpan.'); setModal(null); },
            onFinish: () => setBusy(false),
        });
    };

    // ------------------------------------------------------------------ hold / recall
    const holdCart = async (label) => {
        try {
            const r = await api('/penjualan/kasir/hold', 'POST', {
                label, customer_id: customerId || null, warehouse_id: warehouseId || null, total,
                payload: { cart, sales, diskonNota, pajak, customerId, warehouseId },
            });
            flash(`Transaksi ditahan (${r.kode}).`);
            resetAll();
        } catch (e) { flash(e.message); }
    };
    const recall = async (h) => {
        try {
            const r = await api(`/penjualan/kasir/hold/${h.id}/recall`, 'POST');
            const p = r.payload || {};
            setCustomerId(p.customerId || customerId);
            setWarehouseId(p.warehouseId || warehouseId);
            setSales(p.sales?.length ? p.sales : [{ salesperson_id: '', porsi_persen: '' }]);
            setDiskonNota(p.diskonNota || '');
            setPajak(p.pajak || 0);
            setCart(p.cart || []);
            setSel((p.cart || []).length ? 0 : -1);
            setModal(null);
            flash(`Transaksi ${r.kode} dipanggil kembali.`);
        } catch (e) { flash(e.message); setModal(null); }
    };

    // ------------------------------------------------------------------ keyboard
    const act = useRef({});
    act.current = {
        focusScan: () => scanRef.current?.focus(),
        search: () => setModal({ type: 'search', q: '', preset: null }),
        sales: () => setModal({ type: 'sales' }),
        settings: () => setModal({ type: 'settings' }),
        hold: () => (cart.length ? setModal({ type: 'hold' }) : flash('Tidak ada transaksi untuk ditahan.')),
        recall: () => (cart.length ? flash('Selesaikan atau tahan transaksi berjalan sebelum memanggil transaksi pending.') : setModal({ type: 'recall' })),
        pay: () => (modal?.type === 'pay' ? submit() : openPay()),
        newTrx: () => (cart.length ? setModal({ type: 'confirmNew' }) : resetAll()),
        edit: () => (sel >= 0 && cart[sel] ? setModal({ type: 'edit', key: cart[sel].key }) : flash('Pilih baris dengan tombol ↑ ↓ terlebih dahulu.')),
        del: () => {
            if (sel < 0 || !cart[sel]) return flash('Pilih baris yang akan dihapus (↑ ↓).');
            setCart((p) => p.filter((_, i) => i !== sel));
            setSel(Math.min(sel, cart.length - 2));
        },
        esc: () => {
            if (modal) return setModal(null);
            if (cart.length) return setModal({ type: 'confirmNew' });
        },
        move: (d) => setSel((s) => Math.max(0, Math.min(cart.length - 1, (s < 0 ? (d > 0 ? -1 : cart.length) : s) + d))),
    };
    useEffect(() => {
        const onKey = (e) => {
            const map = { F1: 'focusScan', F2: 'search', F3: 'settings', F4: 'sales', F6: 'hold', F7: 'recall', F8: 'pay', F9: 'newTrx', F11: 'edit', F12: 'del', Escape: 'esc' };
            const fn = map[e.key];
            if (fn) {
                e.preventDefault();
                if (modal && e.key !== 'Escape' && !(e.key === 'F8' && modal.type === 'pay')) return; // modal terbuka: hanya Esc (dan F8 = proses bayar)
                act.current[fn]();
                return;
            }
            if (!modal && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                e.preventDefault();
                act.current.move(e.key === 'ArrowDown' ? 1 : -1);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [modal]);

    // ------------------------------------------------------------------ Customer Display (layar kedua)
    useEffect(() => {
        if (!dispSet.aktif) return undefined;
        const t = window.setTimeout(() => {
            const last = cart[sel] || cart[cart.length - 1];
            const stage = !cart.length ? 'welcome' : modal?.type === 'pay' ? 'pay' : 'scan';
            publishDisplay(dispSet.terminal, {
                stage, toko, welcome: [dispSet.baris1, dispSet.baris2],
                last: last ? { nama: last.nama, qty: num(last.qty), unit: last.units?.find((u) => String(u.unit_id) === String(last.unit_id))?.nama, harga: num(last.harga), diskon: last.diskon, subtotal: lineSub(last), image_url: last.image_url, tukar_poin: last.tukar_poin } : null,
                items: cart.map((l) => ({ nama: l.nama, qty: num(l.qty), unit: l.units?.find((u) => String(u.unit_id) === String(l.unit_id))?.nama, harga: num(l.harga), diskon: l.diskon, subtotal: lineSub(l), tukar_poin: l.tukar_poin })),
                subtotal, potongan, pajak: pajakNominal, total, dibayar: pc.dibayar, kurang: pc.kurang, kembalian: pc.kembalian,
                pelanggan: customer?.nama, poin: customer ? point.saldo : 0,
            });
        }, 150);
        return () => window.clearTimeout(t);
    }, [cart, sel, modal, total, subtotal, potongan, pajakNominal, pc.dibayar, pc.kurang, pc.kembalian, dispSet]); // eslint-disable-line react-hooks/exhaustive-deps

    const openDisplay = () => {
        window.open(`/pos/customer-display?terminal=${encodeURIComponent(dispSet.terminal)}`, 'pos-customer-display', 'popup=yes,width=1024,height=768');
    };

    const activeLine = cart[sel] || null;
    const shown = activeLine ? { nama: activeLine.nama, kode: activeLine.kode, image_url: activeLine.image_url, harga: activeLine.harga, stok: activeLine.stok } : active ? { nama: active.nama, kode: active.kode, image_url: active.image_url, harga: active.resolved_price, stok: active.stok } : null;
    const teamNames = sales.filter((s) => s.salesperson_id).map((s) => salespeople.find((p) => String(p.id) === String(s.salesperson_id))?.nama).filter(Boolean);

    const hasErr = Object.keys(errors).length > 0;

    return (
        <div className="fixed inset-0 z-50 flex flex-col bg-[#e8edf3] text-[#0f172a]">
            <Head title="Kasir (POS)" />

            {/* Header */}
            <div className="flex flex-wrap items-center gap-3 bg-[#0f172a] px-3 py-2 text-[12px] text-[#e2e8f0]">
                <div className="text-[15px] font-bold tracking-wide text-white">iPos Kasir</div>
                <div>No: <span className="font-mono font-bold text-[#fde68a]">{nextNo}</span></div>
                <div>Kasir: <span className="font-semibold">{kasir || '-'}</span></div>
                <label className="flex items-center gap-1">Gudang
                    <select value={warehouseId} onChange={(e) => setWarehouseId(e.target.value)} disabled={cart.length > 0} className={`${inp} py-0.5 text-[#0f172a]`}>
                        {warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode}</option>)}
                    </select>
                </label>
                <label className="flex items-center gap-1">Pelanggan
                    <select value={customerId} onChange={(e) => setCustomerId(e.target.value)} className={`${inp} w-52 py-0.5 text-[#0f172a]`}>
                        {customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}
                    </select>
                </label>
                <span className="rounded bg-[#1d4ed8] px-2 py-0.5" title={point.alasan || 'Saldo point pelanggan'}>Poin: <b>{rp(point.saldo).replace(/,00$/, '')}</b></span>
                <button type="button" onClick={() => act.current.sales()} className="rounded border border-[#64748b] px-2 py-0.5 hover:bg-[#1e293b]">
                    Sales [F4]: {teamNames.length ? teamNames.join(', ') : '-'}
                </button>
                <div className="ml-auto flex items-center gap-2">
                    <span className="font-mono">{now.toLocaleDateString('id-ID')} {now.toLocaleTimeString('id-ID')}</span>
                    <button type="button" onClick={() => act.current.settings()} className="rounded border border-[#64748b] px-2 py-0.5 hover:bg-[#1e293b]">Pengaturan [F3]</button>
                    <button type="button" onClick={toggleFs} className="rounded border border-[#64748b] px-2 py-0.5 hover:bg-[#1e293b]">{isFs ? 'Keluar Layar Penuh' : 'Layar Penuh'}</button>
                    <button type="button" onClick={() => router.visit('/penjualan/kasir')} className="rounded border border-[#64748b] px-2 py-0.5 hover:bg-[#1e293b]">Daftar Kasir</button>
                </div>
            </div>

            {(hasErr || notice) && (
                <div className={`px-3 py-1 text-[12px] ${hasErr ? 'bg-red-100 text-red-700' : 'bg-[#fef3c7] text-[#92400e]'}`}>
                    {notice || Object.values(errors).flat().join(' • ')}
                </div>
            )}

            <div className="flex min-h-0 flex-1 gap-2 p-2">
                {/* Kiri: scan + keranjang */}
                <div className="flex min-w-0 flex-[2] flex-col rounded border border-[#94a3b8] bg-white">
                    <div className="flex items-center gap-2 border-b border-[#cbd5e1] bg-[#f1f5f9] p-2">
                        <input
                            ref={scanRef}
                            autoFocus
                            value={scan}
                            onChange={(e) => setScan(e.target.value)}
                            onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); doScan(scan); } }}
                            placeholder="Scan barcode / ketik kode atau nama item lalu Enter  (contoh 5*barcode = 5 qty)"
                            className={`${inp} h-11 flex-1 text-[16px] font-medium`}
                        />
                        <button type="button" onClick={() => act.current.search()} className={`${btn} h-11`}>Cari Item [F2]</button>
                    </div>

                    <div className="min-h-0 flex-1 overflow-auto">
                        <table className="w-full border-collapse text-[13px]">
                            <thead className="sticky top-0 bg-[#dfe6ee]">
                                <tr>
                                    {['#', 'Kode', 'Nama Item', 'Qty', 'Satuan', 'Harga', 'Diskon', 'Subtotal'].map((h) => (
                                        <th key={h} className={`border border-[#cbd5e1] px-2 py-1.5 font-semibold ${['Qty', 'Harga', 'Diskon', 'Subtotal'].includes(h) ? 'text-right' : 'text-left'}`}>{h}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {cart.map((c, i) => {
                                    const over = c.tipe === 'barang' && c.stok != null && qtyBase(c) > Number(c.stok);
                                    return (
                                        <tr key={c.key} onClick={() => setSel(i)} onDoubleClick={() => setModal({ type: 'edit', key: c.key })}
                                            className={`cursor-pointer ${i === sel ? 'bg-[#bfdbfe]' : 'hover:bg-[#f1f5f9]'}`}>
                                            <td className="border border-[#e2e8f0] px-2 text-center">{i + 1}</td>
                                            <td className="border border-[#e2e8f0] px-2 font-mono">{c.kode}</td>
                                            <td className="border border-[#e2e8f0] px-2">
                                                {c.nama}
                                                {c.tukar_poin && <span className="ml-1 rounded bg-[#16a34a] px-1 text-[10px] font-semibold text-white">TUKAR POINT</span>}
                                                {c.is_serial && <span className="ml-1 text-[10px] text-[#64748b]">SN: {(c.serials || []).length}</span>}
                                                {over && <span className="ml-1 text-[10px] font-semibold text-red-600">stok {num(c.stok)}</span>}
                                            </td>
                                            <td className="border border-[#e2e8f0] px-2 text-right">{num(c.qty)}</td>
                                            <td className="border border-[#e2e8f0] px-2">{c.units?.find((u) => String(u.unit_id) === String(c.unit_id))?.nama}</td>
                                            <td className="border border-[#e2e8f0] px-2 text-right">{rp(c.tukar_poin ? 0 : c.harga)}</td>
                                            <td className="border border-[#e2e8f0] px-2 text-right">{c.diskon || ''}</td>
                                            <td className="border border-[#e2e8f0] px-2 text-right font-semibold">{rp(lineSub(c))}</td>
                                        </tr>
                                    );
                                })}
                                {!cart.length && (
                                    <tr><td colSpan={8} className="p-10 text-center text-[#64748b]">Scan barcode atau tekan F2 untuk mencari item.</td></tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                {/* Kanan: gambar item + total */}
                <div className="flex w-[360px] shrink-0 flex-col gap-2">
                    <div className="flex h-[210px] flex-col rounded border border-[#94a3b8] bg-white p-2">
                        <div className="flex min-h-0 flex-1 items-center justify-center overflow-hidden bg-[#f8fafc]">
                            {shown?.image_url ? <img src={shown.image_url} alt={shown.nama} className="max-h-full max-w-full object-contain" /> : <span className="text-[#94a3b8]">{shown ? 'Tidak ada gambar' : 'Item aktif tampil di sini'}</span>}
                        </div>
                        {shown && (
                            <div className="mt-1 text-[12px]">
                                <div className="truncate font-semibold">{shown.nama}</div>
                                <div className="flex justify-between text-[#475569]"><span className="font-mono">{shown.kode}</span><span>Harga {rp(shown.harga)}{shown.stok != null ? ` • Stok ${num(shown.stok)}` : ''}</span></div>
                            </div>
                        )}
                    </div>

                    <div className="rounded border border-[#166534] bg-[#0f172a] p-3 text-right text-[#4ade80]">
                        <div className="text-[11px] uppercase tracking-wider text-[#94a3b8]">Total Tagihan</div>
                        <div className="font-mono text-[38px] font-bold leading-tight">{rp(total)}</div>
                        <div className="mt-1 flex justify-between text-[11px] text-[#94a3b8]"><span>{cart.length} baris • {num(cart.reduce((s, c) => s + num(c.qty), 0))} qty</span><span>Subtotal {rp(subtotal)}</span></div>
                    </div>

                    <div className="space-y-1.5 rounded border border-[#94a3b8] bg-white p-2 text-[12px]">
                        <label className="flex items-center justify-between gap-2">Diskon Nota (mis. 5+2) %
                            <input value={diskonNota} onChange={(e) => setDiskonNota(e.target.value)} className={`${inp} w-24 text-right`} />
                        </label>
                        <label className="flex items-center justify-between gap-2">Pajak %
                            <input type="number" min="0" max="100" value={pajak} onChange={(e) => setPajak(e.target.value)} className={`${inp} w-24 text-right`} />
                        </label>
                        {potNota > 0 && <div className="flex justify-between text-[#475569]"><span>Potongan Nota</span><span>-{rp(potNota)}</span></div>}
                        {point.mode !== 'none' && (
                            <div className="rounded bg-[#eff6ff] p-1.5 text-[11px] text-[#1e40af]">
                                Mode point: <b>{point.mode === 'discount' ? 'Tukar Diskon' : 'Tukar Barang'}</b>
                                {point.alasan ? <div className="text-[#64748b]">{point.alasan}</div> : point.mode === 'gift' ? <div>Tandai baris hadiah dengan F11 (butuh {rp(giftPoints).replace(/,00$/, '')} point).</div> : <div>Tukar point diisi saat Bayar [F8].</div>}
                            </div>
                        )}
                    </div>

                    <div className="mt-auto grid grid-cols-2 gap-2">
                        <button type="button" onClick={() => act.current.hold()} className={btn}>Tahan [F6]</button>
                        <button type="button" onClick={() => act.current.recall()} className={btn}>Panggil [F7]</button>
                        <button type="button" onClick={() => act.current.newTrx()} className={btn}>Baru [F9]</button>
                        <button type="button" onClick={() => act.current.edit()} className={btn}>Edit [F11]</button>
                        <button type="button" onClick={() => act.current.del()} className={`${btn} text-red-700`}>Hapus Baris [F12]</button>
                        <button type="button" onClick={() => act.current.pay()} disabled={!cart.length} className="rounded border border-[#15803d] bg-[#16a34a] px-3 py-1.5 text-[14px] font-bold text-white hover:bg-[#15803d] disabled:opacity-50">BAYAR [F8]</button>
                    </div>
                </div>
            </div>

            <div className="bg-[#1e293b] px-3 py-1 text-[11px] text-[#cbd5e1]">
                [F1] Scan  [F2] Cari Item  [F3] Pengaturan  [F4] Sales  [F6] Tahan  [F7] Panggil  [F8] Bayar  [F9] Baru  [F11] Edit Qty/Diskon  [F12] Hapus Baris  [↑↓] Pilih Baris  [Esc] Batal
            </div>

            {/* ------------------------------------------------------------ Modal */}
            {modal?.type === 'search' && <SearchModal modal={modal} lookup={lookup} onPick={(it) => { setModal(null); addItem(it); }} onClose={() => { setModal(null); scanRef.current?.focus(); }} />}

            {modal?.type === 'edit' && cart.find((c) => c.key === modal.key) && (
                <EditModal
                    line={cart.find((c) => c.key === modal.key)}
                    warehouseId={warehouseId}
                    giftMode={point.mode === 'gift' && point.bisa_tukar}
                    onClose={() => setModal(null)}
                    onSave={(patch) => {
                        const l = cart.find((c) => c.key === modal.key);
                        const priceEdited = !patch.tukar_poin && (String(patch.harga) !== String(l.harga) || String(patch.diskon || '') !== String(l.diskon || ''));
                        const manual = patch.tukar_poin ? false : priceEdited ? true : l.manual;
                        setModal(null);
                        repriceLine(l.key, { ...patch, qty: num(patch.qty), harga: num(patch.harga), manual });
                        scanRef.current?.focus();
                    }}
                />
            )}

            {modal?.type === 'sales' && (
                <Modal title="Sales (maksimal 4) & Porsi Komisi" onClose={() => setModal(null)} footer={<button type="button" className={btn} onClick={() => setModal(null)}>Selesai</button>}>
                    <p className="mb-2 text-[12px] text-[#475569]">Kosongkan porsi untuk membagi rata. Total porsi harus 100%.</p>
                    {Array.from({ length: MAX_SALES }).map((_, i) => {
                        const row = sales[i] || { salesperson_id: '', porsi_persen: '' };
                        const set = (patch) => setSales((p) => { const n = [...p]; while (n.length < MAX_SALES) n.push({ salesperson_id: '', porsi_persen: '' }); n[i] = { ...n[i], ...patch }; return n; });
                        return (
                            <div key={i} className="mb-1.5 flex items-center gap-2">
                                <span className="w-14">Sales {i + 1}</span>
                                <select value={row.salesperson_id} onChange={(e) => set({ salesperson_id: e.target.value })} className={`${inp} flex-1`}>
                                    <option value="">-</option>
                                    {salespeople.map((s) => <option key={s.id} value={s.id}>{s.kode} - {s.nama}</option>)}
                                </select>
                                <input type="number" min="0" max="100" placeholder="%" value={row.porsi_persen} onChange={(e) => set({ porsi_persen: e.target.value })} className={`${inp} w-20 text-right`} />
                            </div>
                        );
                    })}
                </Modal>
            )}

            {modal?.type === 'hold' && <HoldModal onClose={() => setModal(null)} onHold={holdCart} />}
            {modal?.type === 'recall' && <RecallModal onClose={() => setModal(null)} onRecall={recall} />}

            {modal?.type === 'confirmNew' && (
                <Modal title="Batalkan transaksi?" onClose={() => setModal(null)} width="max-w-sm"
                    footer={<><button type="button" className={btn} onClick={() => setModal(null)}>Tidak [Esc]</button><button type="button" autoFocus className="rounded border border-red-700 bg-red-600 px-3 py-1.5 text-[12px] font-semibold text-white" onClick={resetAll}>Ya, Kosongkan [Enter]</button></>}>
                    <div onKeyDown={(e) => e.key === 'Enter' && resetAll()}>Semua item di keranjang ({cart.length} baris) akan dihapus. Gunakan <b>Tahan [F6]</b> bila transaksi ingin dilanjutkan nanti.</div>
                </Modal>
            )}

            {modal?.type === 'settings' && (
                <SettingsModal
                    dispSet={dispSet} rcpSet={rcpSet} onClose={() => setModal(null)} onOpenDisplay={openDisplay}
                    onSave={(d, r) => { setDispSet(d); setRcpSet(r); saveDisplaySettings(d); saveReceiptSettings(r); setModal(null); flash('Pengaturan kasir disimpan di komputer ini.'); }}
                />
            )}

            {modal?.type === 'pay' && (
                <PayModal
                    pay={pay} setPay={setPay} pc={pc} total={total} subtotal={subtotal} potNota={potNota} pajakNominal={pajakNominal}
                    banks={banks} eMoneys={eMoneys} point={point} poinTukar={poinTukar} setPoinTukar={setPoinTukar}
                    maxPoinDiskon={maxPoinDiskon} pointValue={pointValue} giftPoints={giftPoints} busy={busy}
                    onClose={() => setModal(null)} onSubmit={submit}
                />
            )}
        </div>
    );
}

// ====================================================================== sub-komponen

function SearchModal({ modal, lookup, onPick, onClose }) {
    const [q, setQ] = useState(modal.q || '');
    const [rows, setRows] = useState(modal.preset || []);
    const [hi, setHi] = useState(0);
    useEffect(() => {
        if (!q.trim() && !modal.preset) { lookup('').then(setRows).catch(() => {}); return undefined; }
        const t = window.setTimeout(() => lookup(q).then((r) => { setRows(r); setHi(0); }).catch(() => {}), 180);
        return () => window.clearTimeout(t);
    }, [q]); // eslint-disable-line react-hooks/exhaustive-deps
    const key = (e) => {
        if (e.key === 'ArrowDown') { e.preventDefault(); setHi((h) => Math.min(rows.length - 1, h + 1)); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); setHi((h) => Math.max(0, h - 1)); }
        else if (e.key === 'Enter' && rows[hi]) { e.preventDefault(); onPick(rows[hi]); }
    };
    return (
        <Modal title="Cari Item [F2]" onClose={onClose} width="max-w-3xl">
            <input autoFocus value={q} onChange={(e) => setQ(e.target.value)} onKeyDown={key} placeholder="Kode / barcode / nama item (↑↓ pilih, Enter tambah)" className={`${inp} mb-2 h-10 w-full text-[15px]`} />
            <div className="max-h-[55vh] overflow-auto border border-[#cbd5e1] bg-white">
                {rows.map((it, i) => (
                    <div key={it.id} onClick={() => onPick(it)} onMouseEnter={() => setHi(i)}
                        className={`flex cursor-pointer items-center gap-3 border-b border-[#e2e8f0] px-2 py-1.5 ${i === hi ? 'bg-[#bfdbfe]' : ''}`}>
                        {it.image_url ? <img src={it.image_url} alt="" className="h-10 w-10 border object-cover" /> : <div className="h-10 w-10 border bg-[#f1f5f9]" />}
                        <div className="min-w-0 flex-1"><div className="truncate font-semibold">{it.nama}</div><div className="font-mono text-[11px] text-[#64748b]">{it.kode}{it.barcode ? ` • ${it.barcode}` : ''}</div></div>
                        <div className="text-right"><div className="font-mono font-semibold">{rp(it.resolved_price)}</div><div className="text-[11px] text-[#64748b]">{it.stok != null ? `Stok ${num(it.stok)}` : ''}</div></div>
                    </div>
                ))}
                {!rows.length && <div className="p-6 text-center text-[#64748b]">Item tidak ditemukan.</div>}
            </div>
        </Modal>
    );
}

function EditModal({ line, warehouseId, giftMode, onClose, onSave }) {
    const [f, setF] = useState({ qty: line.qty, unit_id: line.unit_id, harga: line.harga, diskon: line.diskon || '', tukar_poin: line.tukar_poin, serials: line.serials || [] });
    const [avail, setAvail] = useState([]);
    const konversi = Number(line.units?.find((u) => String(u.unit_id) === String(f.unit_id))?.konversi || 1);
    const need = Math.round(num(f.qty) * konversi);
    useEffect(() => {
        if (line.is_serial) api(`/penjualan/lookup/serial?item_id=${line.item_id}&warehouse_id=${warehouseId}`).then(setAvail).catch(() => {});
    }, []); // eslint-disable-line react-hooks/exhaustive-deps
    const toggle = (sn) => setF((p) => ({ ...p, serials: p.serials.includes(sn) ? p.serials.filter((x) => x !== sn) : [...p.serials, sn] }));
    const ok = num(f.qty) > 0 && (!line.is_serial || f.serials.length === need);
    const submit = () => ok && onSave(f);
    return (
        <Modal title={`Edit: ${line.nama}`} onClose={onClose} width="max-w-md"
            footer={<><button type="button" className={btn} onClick={onClose}>Batal [Esc]</button><button type="button" disabled={!ok} className="rounded border border-[#1d4ed8] bg-[#2563eb] px-3 py-1.5 text-[12px] font-semibold text-white disabled:opacity-50" onClick={submit}>Simpan [Enter]</button></>}>
            <div onKeyDown={(e) => { if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') { e.preventDefault(); submit(); } }} className="space-y-2">
                <label className="flex items-center justify-between gap-2">Qty
                    <input autoFocus type="number" min="0.01" step="0.01" value={f.qty} onChange={(e) => setF({ ...f, qty: e.target.value })} className={`${inp} w-32 text-right`} />
                </label>
                <label className="flex items-center justify-between gap-2">Satuan
                    <select value={f.unit_id} onChange={(e) => setF({ ...f, unit_id: e.target.value })} className={`${inp} w-32`}>
                        {line.units.map((u) => <option key={u.unit_id} value={u.unit_id}>{u.nama}</option>)}
                    </select>
                </label>
                <label className="flex items-center justify-between gap-2">Harga
                    <input type="number" min="0" disabled={f.tukar_poin} value={f.tukar_poin ? 0 : f.harga} onChange={(e) => setF({ ...f, harga: e.target.value })} className={`${inp} w-32 text-right`} />
                </label>
                <label className="flex items-center justify-between gap-2">Diskon bertingkat (10+5)
                    <input disabled={f.tukar_poin} value={f.diskon} onChange={(e) => setF({ ...f, diskon: e.target.value })} className={`${inp} w-32 text-right`} />
                </label>
                {giftMode && line.poin_tukar > 0 && (
                    <label className="flex items-center gap-2 rounded bg-[#dcfce7] p-1.5">
                        <input type="checkbox" checked={f.tukar_poin} onChange={(e) => setF({ ...f, tukar_poin: e.target.checked })} />
                        Tukar dengan point ({line.poin_tukar} point / satuan dasar) — harga jadi 0
                    </label>
                )}
                {line.is_serial && (
                    <div>
                        <div className="mb-1 flex items-center justify-between">
                            <b>Nomor Serial ({f.serials.length}/{need})</b>
                            <button type="button" className={btn} onClick={() => setF({ ...f, serials: avail.slice(0, need) })}>Pilih Otomatis</button>
                        </div>
                        <div className="max-h-40 overflow-auto border border-[#cbd5e1] bg-white">
                            {avail.map((sn) => (
                                <label key={sn} className="flex cursor-pointer items-center gap-2 border-b border-[#f1f5f9] px-2 py-0.5 font-mono">
                                    <input type="checkbox" checked={f.serials.includes(sn)} onChange={() => toggle(sn)} />{sn}
                                </label>
                            ))}
                            {!avail.length && <div className="p-3 text-center text-[#64748b]">Tidak ada serial tersedia.</div>}
                        </div>
                    </div>
                )}
            </div>
        </Modal>
    );
}

function HoldModal({ onClose, onHold }) {
    const [label, setLabel] = useState('');
    return (
        <Modal title="Tahan Transaksi [F6]" onClose={onClose} width="max-w-sm"
            footer={<><button type="button" className={btn} onClick={onClose}>Batal</button><button type="button" className="rounded border border-[#1d4ed8] bg-[#2563eb] px-3 py-1.5 text-[12px] font-semibold text-white" onClick={() => onHold(label)}>Tahan [Enter]</button></>}>
            <label className="block">Label / nama pelanggan (opsional)
                <input autoFocus value={label} onChange={(e) => setLabel(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && onHold(label)} className={`${inp} mt-1 w-full`} placeholder="mis. Ibu Ani - meja 3" />
            </label>
        </Modal>
    );
}

function RecallModal({ onClose, onRecall }) {
    const [rows, setRows] = useState(null);
    const [hi, setHi] = useState(0);
    const load = () => api('/penjualan/kasir/hold').then(setRows).catch(() => setRows([]));
    useEffect(() => { load(); }, []);
    return (
        <Modal title="Panggil Transaksi Pending [F7]" onClose={onClose} width="max-w-2xl">
            <div tabIndex={0} autoFocus className="focus:outline-none" onKeyDown={(e) => {
                if (e.key === 'ArrowDown') setHi((h) => Math.min((rows?.length || 1) - 1, h + 1));
                if (e.key === 'ArrowUp') setHi((h) => Math.max(0, h - 1));
                if (e.key === 'Enter' && rows?.[hi]) onRecall(rows[hi]);
            }}>
                {rows === null && <div className="p-4 text-center">Memuat...</div>}
                {rows?.length === 0 && <div className="p-6 text-center text-[#64748b]">Tidak ada transaksi pending.</div>}
                {rows?.map((h, i) => (
                    <div key={h.id} onMouseEnter={() => setHi(i)} className={`flex items-center gap-3 border-b border-[#e2e8f0] px-2 py-1.5 ${i === hi ? 'bg-[#bfdbfe]' : 'bg-white'}`}>
                        <div className="min-w-0 flex-1">
                            <div className="font-semibold">{h.label || h.customer?.nama || h.kode}</div>
                            <div className="text-[11px] text-[#64748b]">{h.kode} • {h.jumlah_item} baris • {h.user?.username || '-'} • {new Date(h.created_at).toLocaleString('id-ID')}</div>
                        </div>
                        <div className="font-mono font-semibold">{rp(h.total)}</div>
                        <button type="button" className={btn} onClick={() => onRecall(h)}>Panggil</button>
                        <button type="button" className={`${btn} text-red-700`} onClick={async () => { await api(`/penjualan/kasir/hold/${h.id}`, 'DELETE').catch(() => {}); load(); }}>Hapus</button>
                    </div>
                ))}
            </div>
        </Modal>
    );
}

function SettingsModal({ dispSet, rcpSet, onClose, onSave, onOpenDisplay }) {
    const [d, setD] = useState(dispSet);
    const [r, setR] = useState(rcpSet);
    return (
        <Modal title="Pengaturan Kasir (disimpan di komputer ini)" onClose={onClose} width="max-w-xl"
            footer={<><button type="button" className={btn} onClick={onClose}>Tutup</button><button type="button" className="rounded border border-[#1d4ed8] bg-[#2563eb] px-3 py-1.5 text-[12px] font-semibold text-white" onClick={() => onSave(d, r)}>Simpan</button></>}>
            <fieldset className="mb-3 rounded border border-[#cbd5e1] p-2">
                <legend className="px-1 font-semibold">Customer Display</legend>
                <label className="mb-1 flex items-center gap-2"><input type="checkbox" checked={d.aktif} onChange={(e) => setD({ ...d, aktif: e.target.checked })} /> Cust. Display Aktif</label>
                <label className="mb-1 flex items-center justify-between gap-2">Nama Terminal
                    <input value={d.terminal} onChange={(e) => setD({ ...d, terminal: e.target.value.replace(/[^A-Za-z0-9_-]/g, '') })} className={`${inp} w-44`} />
                </label>
                <div className="mt-2 text-[11px] font-semibold text-[#475569]">Text Selamat Datang</div>
                <label className="mb-1 flex items-center justify-between gap-2">Text Baris 1 <input value={d.baris1} onChange={(e) => setD({ ...d, baris1: e.target.value })} className={`${inp} w-64`} /></label>
                <label className="mb-1 flex items-center justify-between gap-2">Text Baris 2 <input value={d.baris2} onChange={(e) => setD({ ...d, baris2: e.target.value })} className={`${inp} w-64`} /></label>
                <button type="button" className={btn} onClick={onOpenDisplay}>Buka Layar Pelanggan (jendela baru)</button>
                <p className="mt-1 text-[11px] text-[#64748b]">Seret jendela ke monitor kedua lalu tekan F11. Layar komputer lain: buka <span className="font-mono">/pos/customer-display?terminal={d.terminal}</span>.</p>
            </fieldset>
            <fieldset className="rounded border border-[#cbd5e1] p-2">
                <legend className="px-1 font-semibold">Struk Mini Printer</legend>
                <label className="mb-1 flex items-center justify-between gap-2">Lebar kertas
                    <select value={r.lebar} onChange={(e) => setR({ ...r, lebar: Number(e.target.value) })} className={`${inp} w-44`}><option value={58}>58 mm</option><option value={80}>80 mm</option></select>
                </label>
                <label className="mb-1 flex items-center gap-2"><input type="checkbox" checked={r.autoPrint} onChange={(e) => setR({ ...r, autoPrint: e.target.checked })} /> Langsung cetak setelah bayar</label>
                <label className="mb-1 flex items-center gap-2"><input type="checkbox" checked={r.tampilSales} onChange={(e) => setR({ ...r, tampilSales: e.target.checked })} /> Tampilkan sales di struk</label>
                <label className="mb-1 flex items-center gap-2"><input type="checkbox" checked={r.tampilPoin} onChange={(e) => setR({ ...r, tampilPoin: e.target.checked })} /> Tampilkan point pelanggan</label>
                <label className="mb-1 block">Keterangan nota<textarea rows={2} value={r.catatan} onChange={(e) => setR({ ...r, catatan: e.target.value })} className={`${inp} mt-0.5 w-full`} /></label>
                <label className="block">Ucapan penutup<input value={r.footer} onChange={(e) => setR({ ...r, footer: e.target.value })} className={`${inp} mt-0.5 w-full`} /></label>
            </fieldset>
        </Modal>
    );
}

function PayModal({ pay, setPay, pc, total, subtotal, potNota, pajakNominal, banks, eMoneys, point, poinTukar, setPoinTukar, maxPoinDiskon, pointValue, giftPoints, busy, onClose, onSubmit }) {
    const setRow = (id, patch) => setPay((p) => ({ ...p, rows: p.rows.map((r) => (r.id === id ? { ...r, ...patch } : r)) }));
    const addRow = (metode = 'DEBIT') => setPay((p) => ({ ...p, rows: [...p.rows, { id: Date.now() + Math.random(), metode, jumlah: '', bank_id: '', e_money_id: '', no_ref: '' }] }));
    const fillRest = (id) => setRow(id, { jumlah: String(Math.max(0, round2(total - pc.dibayar + num(pay.rows.find((r) => r.id === id)?.jumlah)))) });
    const quick = (v) => {
        const cashRow = pay.rows.find((r) => r.metode === 'TUNAI');
        if (cashRow) setRow(cashRow.id, { jumlah: String(v) });
        else setPay((p) => ({ ...p, rows: [{ id: Date.now(), metode: 'TUNAI', jumlah: String(v), bank_id: '', e_money_id: '', no_ref: '' }, ...p.rows] }));
    };
    const rest = Math.max(0, round2(total - pc.nonCash));
    const quickValues = [...new Set([rest, ...[10000, 20000, 50000, 100000].filter((v) => v >= rest)].map(Math.ceil))].slice(0, 5);
    return (
        <Modal title="Pembayaran [F8]" onClose={onClose} width="max-w-3xl"
            footer={<>
                <button type="button" className={btn} onClick={onClose}>Batal [Esc]</button>
                <button type="button" disabled={!pc.valid || busy} onClick={onSubmit} className="rounded border border-[#15803d] bg-[#16a34a] px-4 py-1.5 text-[13px] font-bold text-white hover:bg-[#15803d] disabled:opacity-50">{busy ? 'Menyimpan...' : 'Bayar & Cetak Struk [Enter]'}</button>
            </>}>
            <div onKeyDown={(e) => { if (e.key === 'Enter' && e.target.tagName !== 'SELECT' && e.target.tagName !== 'BUTTON') { e.preventDefault(); onSubmit(); } }} className="grid grid-cols-5 gap-3">
                <div className="col-span-2 space-y-1 rounded border border-[#cbd5e1] bg-white p-2">
                    <div className="flex justify-between"><span>Subtotal</span><span>{rp(subtotal)}</span></div>
                    {potNota > 0 && <div className="flex justify-between"><span>Diskon Nota</span><span>-{rp(potNota)}</span></div>}
                    {pointValue > 0 && <div className="flex justify-between text-[#1d4ed8]"><span>Tukar Point</span><span>-{rp(pointValue)}</span></div>}
                    {pajakNominal > 0 && <div className="flex justify-between"><span>Pajak</span><span>{rp(pajakNominal)}</span></div>}
                    <div className="mt-1 border-t pt-1 text-right"><div className="text-[11px] text-[#64748b]">TOTAL TAGIHAN</div><div className="font-mono text-[28px] font-bold">{rp(total)}</div></div>
                    {giftPoints > 0 && <div className="text-[11px] text-[#166534]">Hadiah point: {rp(giftPoints).replace(/,00$/, '')} point</div>}

                    {point.mode === 'discount' && (
                        <div className="mt-2 rounded bg-[#eff6ff] p-2">
                            <div className="mb-1 font-semibold text-[#1e40af]">Tukar Point jadi Diskon</div>
                            {point.bisa_tukar ? (
                                <>
                                    <div className="text-[11px] text-[#475569]">Saldo {rp(point.saldo).replace(/,00$/, '')} point • 1 point = Rp {rp(point.nilai_tukar).replace(/,00$/, '')} • maks {maxPoinDiskon} point</div>
                                    <div className="mt-1 flex items-center gap-1">
                                        <input type="number" min="0" max={maxPoinDiskon} value={poinTukar} onChange={(e) => setPoinTukar(e.target.value === '' ? '' : String(Math.max(0, Math.min(maxPoinDiskon, Math.floor(num(e.target.value))))))} className={`${inp} w-24 text-right`} placeholder="0" />
                                        <button type="button" className={btn} onClick={() => setPoinTukar(String(maxPoinDiskon))}>Maks</button>
                                        <button type="button" className={btn} onClick={() => setPoinTukar('')}>Reset</button>
                                    </div>
                                </>
                            ) : <div className="text-[11px] text-[#64748b]">{point.alasan || 'Pelanggan belum memiliki point.'}</div>}
                        </div>
                    )}
                </div>

                <div className="col-span-3">
                    {pay.rows.map((r) => (
                        <div key={r.id} className="mb-2 rounded border border-[#cbd5e1] bg-white p-2">
                            <div className="flex items-center gap-2">
                                <select value={r.metode} onChange={(e) => setRow(r.id, { metode: e.target.value, bank_id: '', e_money_id: '' })} className={`${inp} w-36`}>
                                    {METODE.map((m) => <option key={m.value} value={m.value}>{m.label}</option>)}
                                </select>
                                <input autoFocus={r.metode === 'TUNAI'} type="number" min="0" value={r.jumlah} onChange={(e) => setRow(r.id, { jumlah: e.target.value })} placeholder="Jumlah" className={`${inp} min-w-0 flex-1 text-right font-mono text-[15px] font-bold`} />
                                {r.metode !== 'TUNAI' && <button type="button" className={btn} onClick={() => fillRest(r.id)} title="Isi dengan sisa tagihan">Sisa</button>}
                                {pay.rows.length > 1 && <button type="button" className="px-1 text-red-600" onClick={() => setPay((p) => ({ ...p, rows: p.rows.filter((x) => x.id !== r.id) }))}>✕</button>}
                            </div>
                            {['DEBIT', 'KREDIT', 'TRANSFER'].includes(r.metode) && (
                                <div className="mt-1 flex gap-2">
                                    <select value={r.bank_id} onChange={(e) => setRow(r.id, { bank_id: e.target.value })} className={`${inp} flex-1`}><option value="">- Pilih Bank -</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select>
                                    <input value={r.no_ref} onChange={(e) => setRow(r.id, { no_ref: e.target.value })} placeholder="No. ref / 4 digit kartu" className={`${inp} w-44`} />
                                </div>
                            )}
                            {r.metode === 'EMONEY' && (
                                <div className="mt-1"><select value={r.e_money_id} onChange={(e) => setRow(r.id, { e_money_id: e.target.value })} className={`${inp} w-full`}><option value="">- Pilih E-Money -</option>{eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}{b.keterangan ? ` - ${b.keterangan}` : ''}</option>)}</select></div>
                            )}
                        </div>
                    ))}
                    {total > 0 && (
                        <div className="mb-2 flex flex-wrap items-center gap-1">
                            <button type="button" className={btn} onClick={() => addRow('DEBIT')}>+ Metode (Split)</button>
                            <span className="ml-2 text-[11px] text-[#64748b]">Tunai cepat:</span>
                            {quickValues.map((v) => <button key={v} type="button" className={btn} onClick={() => quick(v)}>{v === rest ? 'Uang Pas' : rp(v).replace(/,00$/, '')}</button>)}
                        </div>
                    )}
                    <div className="grid grid-cols-3 gap-2 text-right">
                        <div className="rounded bg-[#f1f5f9] p-2"><div className="text-[11px] text-[#64748b]">Dibayar</div><div className="font-mono text-[16px] font-bold">{rp(pc.dibayar)}</div></div>
                        <div className={`rounded p-2 ${pc.kurang > 0 || pc.over ? 'bg-[#fee2e2] text-[#b91c1c]' : 'bg-[#f1f5f9]'}`}><div className="text-[11px]">{pc.over ? 'Non-tunai melebihi tagihan' : 'Kurang'}</div><div className="font-mono text-[16px] font-bold">{rp(pc.kurang)}</div></div>
                        <div className="rounded bg-[#dcfce7] p-2 text-[#166534]"><div className="text-[11px]">Kembalian</div><div className="font-mono text-[18px] font-bold">{rp(pc.kembalian)}</div></div>
                    </div>
                </div>
            </div>
        </Modal>
    );
}
