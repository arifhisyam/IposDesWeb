import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';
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

// Ikon tombol form Kasir iPos 4.0 (Asset/iPos4_bitmaps).
const ICON = {
    bayar: '/assets/bitmaps/bmp_480_bayar.png',
    laci: '/assets/bitmaps/bmp_686_butKasLaci_Image.png',
    pending: '/assets/bitmaps/bmp_458_note_add.png',
    dftPending: '/assets/bitmaps/bmp_421_note_edit.png',
    biayaLain: '/assets/bitmaps/bmp_540_biaya_transaksi.png',
};

// Kontrol bergaya form iPos (DevExpress): kotak putih, border abu-biru, field read-only abu-abu.
const box = 'h-[22px] border border-[#a5b8cc] bg-white px-1 text-[12px] focus:border-[#5b9bd5] focus:outline-none disabled:bg-[#eef1f5] disabled:text-[#6b7280]';
const ro = 'h-[22px] border border-[#c3cfdc] bg-[#eef1f5] px-1 text-[12px] text-[#374151]';
const SmallBtn = ({ icon, title, onClick, disabled }) => (
    <button type="button" title={title} onClick={onClick} disabled={disabled}
        className="win-btn flex h-[24px] w-[26px] items-center justify-center rounded-[2px]">
        <img src={icon} alt="" className="h-4 w-4 object-contain" />
    </button>
);
const FormBtn = ({ icon, label, onClick, disabled, title, className = '' }) => (
    <button type="button" title={title || label} onClick={onClick} disabled={disabled}
        className={`win-btn flex h-[26px] items-center gap-1.5 rounded-[2px] px-2.5 text-[12px] ${className}`}>
        {icon && <img src={icon} alt="" className="h-4 w-4 object-contain" />}<span>{label}</span>
    </button>
);
const TextBtn = ({ label, onClick, disabled, title }) => (
    <button type="button" title={title || label} onClick={onClick} disabled={disabled}
        className="win-btn h-[24px] rounded-[2px] px-2 text-[12px]">{label}</button>
);

export default function KasirTerminal({ nextNo, kasir, toko, customers = [], salespeople = [], warehouses = [], banks = [], eMoneys = [] }) {
    const { errors = {}, auth } = usePage().props;
    const scanRef = useRef(null);
    const custRef = useRef(null);
    const kantor = auth?.user?.location_code || 'UTM';

    const defaultCustomer = customers.find((c) => String(c.kode).toUpperCase() === 'UMUM') || customers[0];
    const [customerId, setCustomerId] = useState(defaultCustomer?.id || '');
    const [warehouseId, setWarehouseId] = useState(warehouses[0]?.id || '');
    const [sales, setSales] = useState([{ salesperson_id: '', porsi_persen: '' }]);
    const [cart, setCart] = useState([]);
    const [sel, setSel] = useState(-1);
    const [jumlah, setJumlah] = useState('1,00');
    const [diskonNota, setDiskonNota] = useState('');
    const [potNominal, setPotNominal] = useState('');
    const [pajak, setPajak] = useState('');
    const [biayaLain, setBiayaLain] = useState('');
    const [keterangan, setKeterangan] = useState('');
    const [subTab, setSubTab] = useState('rincian');
    const [scan, setScan] = useState('');
    const [modal, setModal] = useState(null); // search | price | customer | pay | edit | sales | hold | recall | confirmNew | confirmClose | settings
    const [notice, setNotice] = useState('');
    const [point, setPoint] = useState({ saldo: 0, mode: 'none', nilai_tukar: 0, bisa_tukar: false, alasan: null });
    const [poinTukar, setPoinTukar] = useState('');
    const [pay, setPay] = useState({ rows: [{ id: 1, metode: 'TUNAI', jumlah: '', bank_id: '', e_money_id: '', no_ref: '' }] });
    const [busy, setBusy] = useState(false);
    const [now, setNow] = useState(new Date());
    const [dispSet, setDispSet] = useState(() => loadDisplaySettings());
    const [rcpSet, setRcpSet] = useState(() => loadReceiptSettings());

    const cartRef = useRef(cart);
    cartRef.current = cart;
    const customer = useMemo(() => customers.find((c) => String(c.id) === String(customerId)), [customers, customerId]);

    const flash = useCallback((m) => {
        setNotice(m);
        window.clearTimeout(flash.t);
        flash.t = window.setTimeout(() => setNotice(''), 4000);
    }, []);

    // ------------------------------------------------------------------ jam
    useEffect(() => {
        const t = window.setInterval(() => setNow(new Date()), 1000);
        return () => window.clearInterval(t);
    }, []);

    // ------------------------------------------------------------------ perhitungan (sama dengan SalesService::totals)
    const konv = (l) => Number(l.units?.find((u) => String(u.unit_id) === String(l.unit_id))?.konversi || 1);
    const qtyBase = (l) => num(l.qty) * konv(l);
    const lineSub = (l) => (l.tukar_poin ? 0 : round2(num(l.qty) * num(l.harga) * discountFactor(l.diskon)));

    const subtotal = useMemo(() => round2(cart.reduce((s, l) => s + lineSub(l), 0)), [cart]);
    const totalQty = round2(cart.reduce((s, l) => s + num(l.qty), 0));
    const pakaiPersen = String(diskonNota).trim() !== '';
    const potNota = pakaiPersen ? round2(subtotal - subtotal * discountFactor(diskonNota)) : Math.min(round2(num(potNominal)), subtotal);
    const pointDiskonPoin = point.mode === 'discount' ? num(poinTukar) : 0;
    const pointValue = round2(pointDiskonPoin * point.nilai_tukar);
    const potongan = round2(potNota + pointValue);
    const pajakNominal = round2((subtotal - potongan) * num(pajak) / 100);
    const biayaLainNominal = round2(num(biayaLain));
    const total = Math.max(0, round2(subtotal - potongan + pajakNominal + biayaLainNominal));
    const giftPoints = round2(cart.reduce((s, l) => s + (l.tukar_poin ? qtyBase(l) * num(l.poin_tukar) : 0), 0));
    const maxPoinDiskon = point.mode === 'discount' && point.nilai_tukar > 0
        ? Math.max(0, Math.min(Math.floor(point.saldo), Math.floor(round2(subtotal - potNota) / point.nilai_tukar))) : 0;
    const pc = useMemo(() => calcPayments(pay.rows, total, num(pay.kredit)), [pay.rows, pay.kredit, total]);

    const issues = useMemo(() => {
        const out = [];
        cart.forEach((l) => {
            if (l.is_serial && (l.serials || []).length !== Math.round(qtyBase(l))) out.push(`Maaf No Serial belum diisi sesuai dengan jumlah barang :\nKode Item : ${l.kode}, ${l.nama}\nCara mengisi No Serial : Pilih Kode Item, kemudian klik tombol Data Serial.`);
            if (num(l.qty) <= 0) out.push(`Jumlah ${l.nama} tidak valid`);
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

    const focusScan = () => window.setTimeout(() => scanRef.current?.focus(), 0);

    const addItem = (it, qty = 1) => {
        const cur = cartRef.current;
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
                stok: it.stok, hpp: Number(it.harga_pokok || 0), image_url: it.image_url, poin_tukar: Number(it.poin_tukar || 0), tukar_poin: false,
            };
            setCart((p) => [...p, line]);
            setSel(cur.length);
            if (line.hpp > 0 && line.harga < line.hpp) setModal({ type: 'info', text: 'Harga Jual lebih kecil dari Harga Pokok.\nMohon di cek kembali untuk menghindari kerugian.', next: it.is_serial ? { type: 'edit', key: line.key } : null });
            if (qty !== 1) window.setTimeout(() => repriceLine(line.key, {}), 0);
            if (it.is_serial && !(line.hpp > 0 && line.harga < line.hpp)) setModal({ type: 'edit', key: line.key });
        }
        focusScan();
    };

    const doScan = async (raw) => {
        let text = raw.trim();
        if (!text) return;
        let qty = num(jumlah) > 0 ? num(jumlah) : 1;
        // Kosongkan segera: scanner barcode bisa mengetik kode berikutnya sebelum pencarian selesai.
        setScan('');
        setJumlah('1,00');
        const mult = text.match(/^(\d+(?:[.,]\d+)?)\s*[*xX]\s*(.+)$/); // "5*8991234" = 5 pcs
        if (mult) { qty = num(mult[1]); text = mult[2].trim(); }
        try {
            const list = await lookup(text);
            const exact = list.find((x) => String(x.barcode) === text || String(x.kode).toLowerCase() === text.toLowerCase());
            if (exact) return addItem(exact, qty);
            if (list.length === 1) return addItem(list[0], qty);
            if (list.length === 0) { flash(`Item "${text}" tidak ditemukan.`); return; }
            setModal({ type: 'search', q: text, preset: list, qty });
        } catch (e) { flash(e.message); }
    };

    // ------------------------------------------------------------------ transaksi
    const resetAll = () => {
        setCart([]); setSel(-1); setDiskonNota(''); setPotNominal(''); setPajak(''); setBiayaLain('');
        setKeterangan(''); setPoinTukar(''); setScan(''); setJumlah('1,00');
        setSales([{ salesperson_id: '', porsi_persen: '' }]);
        setPay({ rows: [{ id: 1, metode: 'TUNAI', jumlah: '', bank_id: '', e_money_id: '', no_ref: '' }], kredit: '' });
        setModal(null);
        focusScan();
    };

    const openPay = () => {
        if (!cart.length) return flash('Belum ada item yang diinput.');
        if (total <= 0) return setModal({ type: 'info', text: 'Maaf nilai Total Transaksi adalah nol, tidak ada pembayaran yang dapat dilakukan.' });
        setPay({ rows: total > 0 ? [{ id: Date.now(), metode: 'TUNAI', jumlah: '', bank_id: '', e_money_id: '', no_ref: '' }] : [], kredit: '' });
        setModal({ type: 'pay' });
    };

    const submit = (cetak = true) => {
        if (busy) return;
        if (issues.length) return setModal({ type: 'info', text: issues[0], plain: issues[0].startsWith('Maaf'), next: { type: 'pay' } });
        if (!pc.valid) return;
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
            keterangan: keterangan || null,
            diskon_nota: pakaiPersen ? diskonNota : null,
            potongan: pakaiPersen ? null : potNota || null,
            pajak_persen: num(pajak),
            biaya_lain: biayaLainNominal || null,
            tukar_poin: pointDiskonPoin || null,
            payments,
            kredit: num(pay.kredit) || null,
            cetak: cetak ? 1 : 0,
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

    // ------------------------------------------------------------------ pending (hold / recall)
    const holdCart = async (label) => {
        try {
            const r = await api('/penjualan/kasir/hold', 'POST', {
                label, customer_id: customerId || null, warehouse_id: warehouseId || null, total,
                payload: { cart, sales, diskonNota, potNominal, pajak, biayaLain, keterangan, customerId, warehouseId },
            });
            flash(`Transaksi di-pending (${r.kode}).`);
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
            setPotNominal(p.potNominal || '');
            setPajak(p.pajak || '');
            setBiayaLain(p.biayaLain || '');
            setKeterangan(p.keterangan || '');
            setCart(p.cart || []);
            setSel((p.cart || []).length ? 0 : -1);
            setModal(null);
            flash(`Transaksi pending ${r.kode} dipanggil kembali.`);
        } catch (e) { flash(e.message); setModal(null); }
    };

    const closeKasir = () => closeWorkspaceTab('Kasir');

    // ------------------------------------------------------------------ keyboard (mengikuti baris status iPos)
    const act = useRef({});
    act.current = {
        search: () => setModal({ type: 'search', q: scan, preset: null }),
        settings: () => setModal({ type: 'settings' }),
        laci: () => flash('Buka Laci: laci kasir terbuka lewat printer struk bila "Cash Drawer" aktif di Pengaturan Mini Printer. Browser tidak dapat membuka laci secara langsung.'),
        hold: () => (cart.length ? setModal({ type: 'hold' }) : flash('Tidak ada transaksi untuk di-pending.')),
        recall: () => (cart.length ? flash('Simpan atau pending transaksi berjalan sebelum membuka Daftar Pending.') : setModal({ type: 'recall' })),
        pay: () => openPay(),
        batal: () => (cart.length ? setModal({ type: 'confirmNew' }) : resetAll()),
        detail: () => (sel >= 0 && cart[sel] ? setModal({ type: 'edit', key: cart[sel].key }) : flash('Pilih baris item terlebih dahulu.')),
        del: () => {
            if (sel < 0 || !cart[sel]) return flash('Pilih baris item yang akan dihapus.');
            setCart((p) => p.filter((_, i) => i !== sel));
            setSel(Math.min(sel, cart.length - 2));
            focusScan();
        },
        header: () => custRef.current?.focus(),
        detailArea: () => scanRef.current?.focus(),
        esc: () => {
            if (modal) return setModal(null);
            if (cart.length) return setModal({ type: 'confirmNew' });
        },
        move: (d) => setSel((s) => Math.max(0, Math.min(cart.length - 1, (s < 0 ? (d > 0 ? -1 : cart.length) : s) + d))),
    };
    useEffect(() => {
        const onKey = (e) => {
            const map = { End: 'pay', F11: 'pay', F12: 'del', F5: 'hold', F6: 'recall', F2: 'laci', F3: 'search', F7: 'settings', F9: 'batal', PageUp: 'header', PageDown: 'detailArea', Escape: 'esc' };
            const fn = map[e.key];
            if (fn) {
                if (modal && e.key !== 'Escape') return; // dialog terbuka: tombol fungsi milik dialog
                e.preventDefault();
                act.current[fn]();
                return;
            }
            if (!modal && (e.key === 'ArrowDown' || e.key === 'ArrowUp') && document.activeElement?.tagName !== 'SELECT') {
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

    const selLine = cart[sel] || null;
    const hasErr = Object.keys(errors).length > 0;
    const message = notice || (hasErr ? Object.values(errors).flat().join(' • ') : '');
    const p2 = (n) => String(n).padStart(2, '0');
    const tanggal = `${p2(now.getDate())}/${p2(now.getMonth() + 1)}/${now.getFullYear()}`;
    const jam = `${p2(now.getHours())}.${p2(now.getMinutes())}.${p2(now.getSeconds())}`;
    const salesUtama = sales[0]?.salesperson_id || '';
    const salesCount = sales.filter((s) => s.salesperson_id).length;
    const setSalesUtama = (id) => setSales((p) => [{ ...(p[0] || {}), salesperson_id: id, porsi_persen: p[0]?.porsi_persen ?? '' }, ...p.slice(1)]);
    const unitName = (c) => c.units?.find((u) => String(u.unit_id) === String(c.unit_id))?.nama;
    const td = 'border-b border-r border-[#e5ebf2] px-2';

    return (
        <RibbonLayout title="Kasir - i P o s 4.0.9.0" initialRibbon="penjualan" activeWorkspaceTab="Kasir"
            companionTabs={[{ label: 'Daftar Kasir', url: '/penjualan/kasir' }]}
            shortcutHints="Ketik Kode Item, [PG DN/PG UP] : Detail/Header, [END] : Bayar, [F11] : Simpan, [F12] : Hapus">
            <Head title="Kasir" />
            <div className="flex flex-1 flex-col overflow-hidden bg-[#f4f7fb] text-[12px]">
                {/* ---------------- Header */}
                <div className="flex gap-3 px-2 pt-2">
                    <div className="w-[330px] shrink-0 space-y-1">
                        <div className="flex items-center gap-1">
                            <span className="w-[80px] shrink-0 whitespace-nowrap text-right">No Transaksi :</span>
                            <input readOnly value={nextNo || ''} className={`${ro} w-[104px] font-medium text-[#111827]`} />
                            <input readOnly value={kantor} className={`${ro} w-[38px] text-[#9ca3af]`} />
                            <input readOnly value={String(kasir || '').toUpperCase()} className={`${ro} w-[60px] text-[#9ca3af]`} />
                        </div>
                        <div className="flex items-center gap-1">
                            <span className="w-[80px] shrink-0 whitespace-nowrap text-right">Tanggal :</span>
                            <input readOnly value={tanggal} className={`${ro} w-[142px]`} />
                            <input readOnly value={jam} className={`${ro} w-[60px] text-[#9ca3af]`} />
                        </div>
                        <div className="flex items-center gap-1">
                            <span className="w-[80px] shrink-0 whitespace-nowrap text-right">Pelanggan :</span>
                            <select ref={custRef} value={customerId} onChange={(e) => setCustomerId(e.target.value)} className={`${box} w-[142px]`}
                                title={customer ? `${customer.kode} - ${customer.nama}` : ''}>
                                {customers.map((c) => <option key={c.id} value={c.id}>{c.kode === c.nama ? c.kode : `${c.kode} - ${c.nama}`}</option>)}
                            </select>
                            <SmallBtn icon={BITMAPS.edit} title="Data Pelanggan (tab baru)" onClick={() => window.open('/master/pelanggan', '_blank')} />
                            <SmallBtn icon={BITMAPS.cari} title="Cari Pelanggan" onClick={() => setModal({ type: 'customer' })} />
                        </div>
                    </div>
                    <div className="flex h-[90px] min-w-0 flex-1 flex-col justify-center overflow-hidden border border-[#a5b8cc] bg-white px-3 text-right">
                        <div className="truncate text-[64px] leading-none text-black">{rp(total)}</div>
                    </div>
                </div>

                {/* ---------------- Input item */}
                <div className="flex items-center gap-1 px-2 py-2">
                    <span className="w-[80px] shrink-0 whitespace-nowrap text-right">Jumlah :</span>
                    <input value={jumlah} onChange={(e) => setJumlah(e.target.value)} onFocus={(e) => e.target.select()}
                        onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); scanRef.current?.focus(); } }}
                        className={`${box} w-[64px] text-right`} />
                    <span className="ml-3">Kode Item :</span>
                    <input ref={scanRef} autoFocus value={scan} onChange={(e) => setScan(e.target.value)}
                        onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); doScan(scan); } }}
                        title="Scan barcode / ketik kode atau nama item lalu Enter. F3 = cari item."
                        className={`${box} w-[250px]`} />
                    <div className="ml-auto truncate pl-3 text-[13px] font-semibold text-[#dc2626]">{message}</div>
                </div>

                {/* ---------------- Grid detail */}
                <div className="mx-0.5 min-h-0 flex-1 overflow-auto border border-[#a5b8cc] bg-white">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 z-10 bg-gradient-to-b from-white to-[#dfe8f2]">
                            <tr>
                                <th className="w-[14px] border border-[#c4d0de]" />
                                {(subTab === 'potongan'
                                    ? [['No', 'w-[5%]'], ['Kode Item', 'w-[14%]'], ['Keterangan', ''], ['Pot (%)', 'w-[11%]'], ['Pot 2', 'w-[11%]'], ['Pot 3', 'w-[11%]'], ['Pot 4', 'w-[11%]']]
                                    : [['No', 'w-[5%]'], ['Kode Item', 'w-[11%]'], ['Keterangan', ''], ['Jumlah', 'w-[9%]'], ['Satuan', 'w-[8%]'], ['Harga', 'w-[13%]'], ['Pot (%)', 'w-[7%]'], ['Total', 'w-[17%]']]).map(([h, w]) => (
                                    <th key={h} className={`border border-[#c4d0de] px-2 py-[3px] font-normal ${w}`}>{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {cart.map((c, i) => {
                                const over = c.tipe === 'barang' && c.stok != null && qtyBase(c) > Number(c.stok);
                                const isSel = i === sel;
                                return (
                                    <tr key={c.key} onClick={() => setSel(i)} onDoubleClick={() => setModal({ type: 'edit', key: c.key })}
                                        className={`cursor-default ${isSel ? 'bg-[#cfe3fb]' : 'hover:bg-[#f2f7fd]'}`}>
                                        <td className="border-b border-r border-[#e5ebf2] text-center text-[9px] text-[#475569]">{isSel ? '▶' : ''}</td>
                                        <td className={`${td} text-center`}>{i + 1}</td>
                                        <td className={td}>{c.kode}</td>
                                        <td className={td}>
                                            {c.nama}
                                            {c.tukar_poin && <span className="ml-1 rounded-sm bg-[#16a34a] px-1 text-[10px] font-semibold text-white">TUKAR POINT</span>}
                                            {c.is_serial && <span className="ml-1 text-[10px] text-[#64748b]">SN: {(c.serials || []).length}</span>}
                                            {over && <span className="ml-1 text-[10px] font-semibold text-red-600">stok {num(c.stok)}</span>}
                                        </td>
                                        {subTab === 'potongan' ? [0, 1, 2, 3].map((k) => (
                                            <td key={k} className={`${td} text-right`}>{rp(String(c.diskon || '').split('+')[k] || 0)}</td>
                                        )) : (<>
                                            <td className={`${td} text-right`}>{rp(c.qty)}</td>
                                            <td className={td}>{unitName(c)}</td>
                                            <td className={`${td} text-right`}>{rp(c.tukar_poin ? 0 : c.harga)}</td>
                                            <td className={`${td} text-right`}>{c.diskon || '0'}</td>
                                            <td className="border-b border-[#e5ebf2] px-2 text-right">{rp(lineSub(c))}</td>
                                        </>)}
                                    </tr>
                                );
                            })}
                            <tr onClick={() => { setSel(-1); scanRef.current?.focus(); }}>
                                <td className="border-b border-r border-[#e5ebf2] text-center text-[10px] text-[#64748b]">✱</td>
                                <td colSpan={subTab === 'potongan' ? 6 : 8} className="h-[20px] border-b border-[#e5ebf2]" />
                            </tr>
                        </tbody>
                    </table>
                </div>

                {/* ---------------- Bagian bawah: Rincian / Potongan + ringkasan */}
                <div className="flex gap-3 px-1 pt-1">
                    <div className="min-w-0 flex-1">
                        <div className="flex items-end gap-px">
                            {[['rincian', 'Rincian'], ['potongan', 'Potongan']].map(([k, l]) => (
                                <button key={k} type="button" onClick={() => setSubTab(k)}
                                    className={`border border-b-0 px-2 py-[2px] text-[11px] ${subTab === k ? 'border-[#8fa3b8] bg-white' : 'border-[#b6c4d4] bg-gradient-to-b from-[#f4f7fb] to-[#dfe7f1]'}`}>{l}</button>
                            ))}
                        </div>
                        <div className="h-[118px] border-t border-[#c4d0de] pt-1.5">
                            {subTab === 'rincian' ? (
                                <div className="space-y-1.5">
                                    <div className="flex flex-wrap gap-1">
                                        <TextBtn label="Hapus Detail" title="Hapus baris terpilih (F12)" onClick={() => act.current.del()} disabled={!selLine} />
                                        <TextBtn label="Detail Item" title="Ubah jumlah, satuan, harga, potongan baris terpilih" onClick={() => act.current.detail()} disabled={!selLine} />
                                        <TextBtn label="Data Serial" onClick={() => act.current.detail()} disabled={!selLine?.is_serial} />
                                        <TextBtn label="Data Rakitan" disabled />
                                        <TextBtn label="Lihat Harga" title="Daftar harga jual item terpilih" onClick={() => (selLine ? setModal({ type: 'harga', key: selLine.key }) : setModal({ type: 'price', q: '', preset: null }))} />
                                        <TextBtn label="Buka Laci [F2]" onClick={() => act.current.laci()} />
                                    </div>
                                    <div className="flex items-center gap-1">
                                        <span className="w-[80px] shrink-0 whitespace-nowrap text-right">Sales :</span>
                                        <select value={salesUtama} onChange={(e) => setSalesUtama(e.target.value)} className={`${box} w-[82px]`}>
                                            <option value="" />
                                            {salespeople.map((s) => <option key={s.id} value={s.id}>{s.kode} - {s.nama}</option>)}
                                        </select>
                                        <SmallBtn icon={BITMAPS.edit} title="Sales (maksimal 4) & porsi komisi" onClick={() => setModal({ type: 'sales' })} />
                                        <SmallBtn icon={BITMAPS.cari} title="Sales (maksimal 4) & porsi komisi" onClick={() => setModal({ type: 'sales' })} />
                                        {salesCount > 1 && <span className="text-[11px] text-[#475569]">+{salesCount - 1} sales</span>}
                                    </div>
                                    <div className="flex items-center gap-1">
                                        <span className="w-[80px] shrink-0 whitespace-nowrap text-right">Keluar dari :</span>
                                        <select value={warehouseId} onChange={(e) => setWarehouseId(e.target.value)} disabled={cart.length > 0} className={`${box} w-[82px]`}>
                                            {warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode}</option>)}
                                        </select>
                                    </div>
                                    <div className="flex items-center gap-1">
                                        <span className="w-[80px] shrink-0 whitespace-nowrap text-right">Keterangan :</span>
                                        <input value={keterangan} onChange={(e) => setKeterangan(e.target.value)} maxLength={250} className={`${box} w-[264px]`} />
                                    </div>
                                </div>
                            ) : (
                                <div className="flex gap-6">
                                    <div className="space-y-1.5">
                                        <div className="flex items-center gap-1">
                                            <span className="w-[120px] text-right">Diskon Nota (5+2) % :</span>
                                            <input value={diskonNota} onChange={(e) => setDiskonNota(e.target.value)} className={`${box} w-[80px] text-right`} />
                                        </div>
                                        <div className="flex items-center gap-1">
                                            <span className="w-[120px] text-right">Point Pelanggan :</span>
                                            <input readOnly value={rp(point.saldo).replace(/,00$/, '')} className={`${ro} w-[80px] text-right`} />
                                        </div>
                                        <div className="max-w-[340px] text-[11px] text-[#475569]">
                                            {point.mode === 'none' ? 'Point pelanggan tidak aktif.'
                                                : point.alasan ? point.alasan
                                                    : point.mode === 'gift' ? `Tukar Barang: tandai baris hadiah lewat Detail Item (butuh ${rp(giftPoints).replace(/,00$/, '')} point).`
                                                        : 'Tukar Diskon: jumlah point ditukar diisi saat Bayar [END].'}
                                        </div>
                                    </div>
                                    <div className="space-y-1.5">
                                        <TextBtn label="Pengaturan Kasir [F7]" onClick={() => act.current.settings()} />
                                        <div><TextBtn label="Buka Layar Pelanggan" onClick={openDisplay} /></div>
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>

                    <div className="w-[262px] shrink-0 space-y-1 pt-5">
                        <div className="flex items-center gap-1">
                            <span className="w-[62px] shrink-0 text-right">Sub Total :</span>
                            <input readOnly value={rp(totalQty)} className={`${ro} w-[48px] text-right`} title="Total jumlah item" />
                            <input readOnly value={rp(subtotal)} className={`${ro} w-[118px] text-right`} />
                        </div>
                        <div className="flex items-center gap-1">
                            <span className="w-[62px] shrink-0 text-right">Potongan :</span>
                            <input value={diskonNota} onChange={(e) => setDiskonNota(e.target.value)} placeholder="0,00" title="Potongan % (boleh bertingkat, mis. 5+2)"
                                className={`${box} w-[48px] text-right`} />
                            <input value={pakaiPersen ? rp(potNota) : potNominal} onChange={(e) => setPotNominal(e.target.value)} disabled={pakaiPersen} placeholder="0,00"
                                title="Potongan nominal (kosongkan % untuk mengisi)" className={`${box} w-[118px] text-right`} />
                        </div>
                        <div className="flex items-center gap-1">
                            <span className="w-[62px] shrink-0 text-right">Pajak :</span>
                            <input value={pajak} onChange={(e) => setPajak(e.target.value)} placeholder="0,00" title="Pajak %" className={`${box} w-[48px] text-right`} />
                            <input readOnly value={rp(pajakNominal)} className={`${ro} w-[118px] text-right`} />
                        </div>
                        <div className="flex items-center gap-1">
                            <span className="w-[62px] shrink-0 text-right">Biaya Lain :</span>
                            <SmallBtn icon={ICON.biayaLain} title="Biaya lain (ongkos kirim, dll.)" onClick={() => document.getElementById('kasir-biaya-lain')?.focus()} />
                            <span className="w-[18px]" />
                            <input id="kasir-biaya-lain" value={biayaLain} onChange={(e) => setBiayaLain(e.target.value)} placeholder="0,00" className={`${box} w-[118px] text-right`} />
                        </div>
                    </div>
                </div>

                {/* ---------------- Tombol aksi */}
                <div className="flex items-center gap-1.5 border-t border-[#c4ceda] px-2 py-2">
                    <FormBtn icon={BITMAPS.tambah} label="Tambah" disabled title="Transaksi baru sedang diinput" />
                    <FormBtn icon={BITMAPS.simpan} label="Simpan" title="Simpan (F11)" onClick={() => act.current.pay()} disabled={!cart.length} />
                    <FormBtn icon={BITMAPS.batal} label="Batal" title="Batalkan transaksi (F9 / Esc)" onClick={() => act.current.batal()} />
                    <FormBtn icon={BITMAPS.cetak} label="Cetak" disabled title="Struk dicetak setelah transaksi disimpan" />
                    <FormBtn icon={ICON.bayar} label="Bayar [END]" onClick={() => act.current.pay()} disabled={!cart.length} />
                    <FormBtn icon={ICON.pending} label="Pending [F5]" onClick={() => act.current.hold()} />
                    <FormBtn icon={ICON.dftPending} label="Dft.Pending [F6]" onClick={() => act.current.recall()} />
                    <FormBtn icon={BITMAPS.tutup} label="Tutup" className="ml-auto" onClick={() => (cart.length ? setModal({ type: 'confirmClose' }) : closeKasir())} />
                </div>
            </div>

            {/* ------------------------------------------------------------ Modal */}
            {modal?.type === 'search' && <SearchModal modal={modal} lookup={lookup} onPick={(it) => { setModal(null); addItem(it, modal.qty || (num(jumlah) > 0 ? num(jumlah) : 1)); }} onClose={() => { setModal(null); focusScan(); }} />}
            {modal?.type === 'price' && <SearchModal modal={modal} lookup={lookup} title="Lihat Harga" onPick={(it) => { flash(`${it.nama} : Rp ${rp(it.resolved_price)}${it.stok != null ? ` • Stok ${num(it.stok)}` : ''}`); setModal(null); focusScan(); }} onClose={() => { setModal(null); focusScan(); }} />}
            {modal?.type === 'info' && (
                <Modal title="Program Toko iPos 4.0.9.0" onClose={() => { const n = modal.next || null; setModal(n); if (!n) focusScan(); }} width="max-w-sm"
                    footer={<button type="button" autoFocus className={btn} onClick={() => { const n = modal.next || null; setModal(n); if (!n) focusScan(); }}>OK</button>}>
                    <div className="whitespace-pre-line">{modal.plain ? '' : 'INFORMASI :\n'}{modal.text}</div>
                </Modal>
            )}
            {modal?.type === 'harga' && cart.find((c) => c.key === modal.key) && (
                <HargaModal line={cart.find((c) => c.key === modal.key)} customerId={customerId} onClose={() => { setModal(null); focusScan(); }} />
            )}
            {modal?.type === 'customer' && (
                <CustomerModal customers={customers} onClose={() => setModal(null)} onPick={(c) => { setCustomerId(c.id); setModal(null); focusScan(); }} />
            )}

            {modal?.type === 'edit' && cart.find((c) => c.key === modal.key) && (
                <EditModal
                    line={cart.find((c) => c.key === modal.key)}
                    warehouseId={warehouseId}
                    giftMode={point.mode === 'gift' && point.bisa_tukar}
                    onClose={() => { setModal(null); focusScan(); }}
                    onSave={(patch) => {
                        const l = cart.find((c) => c.key === modal.key);
                        const priceEdited = !patch.tukar_poin && (String(patch.harga) !== String(l.harga) || String(patch.diskon || '') !== String(l.diskon || ''));
                        const manual = patch.tukar_poin ? false : priceEdited ? true : l.manual;
                        setModal(null);
                        repriceLine(l.key, { ...patch, qty: num(patch.qty), harga: num(patch.harga), manual });
                        focusScan();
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
                    footer={<><button type="button" className={btn} onClick={() => setModal(null)}>Tidak [Esc]</button><button type="button" autoFocus className="rounded border border-red-700 bg-red-600 px-3 py-1.5 text-[12px] font-semibold text-white" onClick={resetAll}>Ya, Batalkan [Enter]</button></>}>
                    <div onKeyDown={(e) => e.key === 'Enter' && resetAll()}>Semua item ({cart.length} baris) akan dihapus. Gunakan <b>Pending [F5]</b> bila transaksi ingin dilanjutkan nanti.</div>
                </Modal>
            )}

            {modal?.type === 'confirmClose' && (
                <Modal title="Tutup Kasir?" onClose={() => setModal(null)} width="max-w-sm"
                    footer={<><button type="button" className={btn} onClick={() => setModal(null)}>Tidak [Esc]</button><button type="button" autoFocus className="rounded border border-red-700 bg-red-600 px-3 py-1.5 text-[12px] font-semibold text-white" onClick={closeKasir}>Ya, Tutup</button></>}>
                    Transaksi yang sedang diinput ({cart.length} baris) belum disimpan dan akan hilang. Gunakan <b>Pending [F5]</b> untuk menyimpannya sementara.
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
                    pay={pay} setPay={setPay} pc={pc} total={total} subtotal={subtotal} potNota={potNota} pajakNominal={pajakNominal} biayaLain={biayaLainNominal}
                    banks={banks} eMoneys={eMoneys} point={point} poinTukar={poinTukar} setPoinTukar={setPoinTukar}
                    maxPoinDiskon={maxPoinDiskon} pointValue={pointValue} giftPoints={giftPoints} busy={busy}
                    onClose={() => { setModal(null); focusScan(); }} onSubmit={submit} customerIsUmum={String(customer?.kode || '').toUpperCase() === 'UMUM'}
                />
            )}
        </RibbonLayout>
    );
}

function HargaModal({ line, customerId, onClose }) {
    const [rows, setRows] = useState(null);
    useEffect(() => {
        Promise.all((line.units || []).map((u) => {
            const q = new URLSearchParams({ item_id: line.item_id, unit_id: u.unit_id, qty: 1, customer_id: customerId });
            return api(`/penjualan/lookup/harga?${q}`).then((r) => ({ ket: (line.units.length > 1 ? u.nama : 'Satu Harga'), harga: r.harga })).catch(() => ({ ket: u.nama, harga: 0 }));
        })).then(setRows);
    }, []); // eslint-disable-line react-hooks/exhaustive-deps
    return (
        <Modal title="Daftar Harga Jual" onClose={onClose} width="max-w-sm" footer={<button type="button" autoFocus className={btn} onClick={onClose}>Tutup</button>}>
            <div className="mb-2 flex items-center gap-2">Nama Item : <input readOnly value={line.nama} className={`${inp} flex-1 bg-[#eef1f5]`} /></div>
            <table className="w-full border border-[#cbd5e1] bg-white text-[12px]">
                <thead><tr className="bg-[#dfe6ee]"><th className="border border-[#cbd5e1] px-2 py-1 text-left font-normal">Keterangan</th><th className="border border-[#cbd5e1] px-2 py-1 text-right font-normal">Harga Jual</th></tr></thead>
                <tbody>{(rows || []).map((r, i) => <tr key={i}><td className="border-b border-[#e2e8f0] px-2">{r.ket}</td><td className="border-b border-[#e2e8f0] px-2 text-right">{rp(r.harga)}</td></tr>)}</tbody>
            </table>
        </Modal>
    );
}

function CustomerModal({ customers, onClose, onPick }) {
    const [q, setQ] = useState('');
    const [hi, setHi] = useState(0);
    const rows = useMemo(() => {
        const s = q.trim().toLowerCase();
        return (s ? customers.filter((c) => `${c.kode} ${c.nama}`.toLowerCase().includes(s)) : customers).slice(0, 200);
    }, [q, customers]);
    const key = (e) => {
        if (e.key === 'ArrowDown') { e.preventDefault(); setHi((h) => Math.min(rows.length - 1, h + 1)); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); setHi((h) => Math.max(0, h - 1)); }
        else if (e.key === 'Enter' && rows[hi]) { e.preventDefault(); onPick(rows[hi]); }
    };
    return (
        <Modal title="Daftar Pelanggan" onClose={onClose} width="max-w-xl"
            footer={<><button type="button" className={`${btn} mr-auto`} onClick={() => window.open('/master/pelanggan/baru', '_blank')}>Tambah</button><button type="button" className={btn} onClick={onClose}>Tutup</button></>}>
            <input autoFocus value={q} onChange={(e) => { setQ(e.target.value); setHi(0); }} onKeyDown={key} placeholder="Kode / nama pelanggan (↑↓ pilih, Enter)" className={`${inp} mb-2 w-full`} />
            <div className="max-h-[50vh] overflow-auto border border-[#cbd5e1] bg-white">
                {rows.map((c, i) => (
                    <div key={c.id} onClick={() => onPick(c)} onMouseEnter={() => setHi(i)}
                        className={`flex cursor-pointer gap-3 border-b border-[#e2e8f0] px-2 py-1 ${i === hi ? 'bg-[#cfe3fb]' : ''}`}>
                        <span className="w-28 shrink-0">{c.kode}</span><span className="truncate">{c.nama}</span>
                    </div>
                ))}
                {!rows.length && <div className="p-4 text-center text-[#64748b]">Pelanggan tidak ditemukan.</div>}
            </div>
        </Modal>
    );
}

// ====================================================================== sub-komponen

function SearchModal({ modal, lookup, onPick, onClose, title = 'Cari Item [F3]' }) {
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
        <Modal title={title} onClose={onClose} width="max-w-3xl">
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
        <Modal title={`Detail Item: ${line.nama}`} onClose={onClose} width="max-w-md"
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
        <Modal title="Pending Transaksi [F5]" onClose={onClose} width="max-w-sm"
            footer={<><button type="button" className={btn} onClick={onClose}>Batal</button><button type="button" className="rounded border border-[#1d4ed8] bg-[#2563eb] px-3 py-1.5 text-[12px] font-semibold text-white" onClick={() => onHold(label)}>Pending [Enter]</button></>}>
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
        <Modal title="Daftar Pending [F6]" onClose={onClose} width="max-w-2xl">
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

function PayModal({ pay, setPay, pc, total, subtotal, potNota, pajakNominal, biayaLain = 0, banks, eMoneys, point, poinTukar, setPoinTukar, maxPoinDiskon, pointValue, giftPoints, busy, onClose, onSubmit, customerIsUmum }) {
    // Tampilan iPos: satu baris tetap per metode (Tunai, Kredit, Kartu Debit, Kartu Kredit, E-Money).
    const rowOf = (metode) => pay.rows.find((r) => r.metode === metode) || { id: `x-${metode}`, metode, jumlah: '', bank_id: '', e_money_id: '', no_ref: '' };
    const setM = (metode, patch) => setPay((p) => {
        const exists = p.rows.some((r) => r.metode === metode);
        const rows = exists
            ? p.rows.map((r) => (r.metode === metode ? { ...r, ...patch } : r))
            : [...p.rows, { id: Date.now() + Math.random(), metode, jumlah: '', bank_id: '', e_money_id: '', no_ref: '', ...patch }];
        return { ...p, rows };
    });
    const sisa = (metode) => {
        const other = round2(pc.dibayar - num(rowOf(metode).jumlah) - (metode === 'TUNAI' ? 0 : 0));
        return String(Math.max(0, round2(total - other)));
    };
    const inpN = 'h-[24px] w-full border border-[#9aa7b8] bg-white px-1.5 text-right text-[13px] focus:border-[#4b78a8] focus:outline-none';
    const sel = 'h-[24px] w-[100px] border border-[#9aa7b8] bg-white text-[12px]';
    const txt = 'h-[24px] w-full border border-[#9aa7b8] bg-white px-1.5 text-[12px]';
    const gift = (m) => <button type="button" tabIndex={-1} title="Isi dengan sisa tagihan" onClick={() => setM(m, { jumlah: sisa(m) })} className="flex h-[24px] w-[26px] items-center justify-center border border-[#9aa7b8] bg-[#f3f3f3] text-[12px]">✎</button>;
    const dis = (m) => pay.rows.some((r) => r.metode === m && num(r.jumlah) > 0);
    void dis;
    const kreditBlocked = customerIsUmum;
    return (
        <Modal title="Pembayaran" onClose={onClose} width="max-w-[740px]"
            footer={<>
                <button type="button" disabled={!pc.valid || busy} onClick={() => onSubmit(true)} className={`${btn} min-w-[150px] font-bold disabled:opacity-50`}>🖨 Simpan + Cetak</button>
                <button type="button" disabled={!pc.valid || busy} onClick={() => onSubmit(false)} className={`${btn} min-w-[150px] font-bold disabled:opacity-50`}>{busy ? 'Menyimpan...' : '💾 Simpan'}</button>
                <button type="button" className={`${btn} min-w-[80px]`} onClick={onClose}>↻ Batal</button>
            </>}>
            <div onKeyDown={(e) => { if (e.key === 'Enter' && e.target.tagName !== 'SELECT' && e.target.tagName !== 'BUTTON') { e.preventDefault(); if (pc.valid) onSubmit(true); } }} className="space-y-3 px-2">
                <div className="flex items-center gap-3">
                    <span className="w-28 text-right text-[26px]">Total :</span>
                    <div className="flex-1 bg-[#ffff00] px-3 py-1 text-right font-mono text-[44px] leading-tight">{rp(total)}</div>
                </div>

                <div className="grid grid-cols-[110px_190px_auto_1fr_30px] items-center gap-x-2 gap-y-1.5 text-[14px]">
                    <span className="text-right">Tunai :</span>
                    <input autoFocus type="number" min="0" value={rowOf('TUNAI').jumlah} onChange={(e) => setM('TUNAI', { jumlah: e.target.value })} placeholder="0,00" className={inpN} />
                    <span /><span />{gift('TUNAI')}

                    <span className="text-right">Kredit :</span>
                    <input type="number" min="0" value={pay.kredit ?? ''} disabled={kreditBlocked} title={kreditBlocked ? 'Pilih pelanggan terdaftar untuk transaksi kredit' : ''} onChange={(e) => setPay((p) => ({ ...p, kredit: e.target.value }))} placeholder="0,00" className={`${inpN} disabled:bg-[#e9edf2]`} />
                    <span /><span />
                    <button type="button" tabIndex={-1} disabled={kreditBlocked} title="Isi dengan sisa tagihan" onClick={() => setPay((p) => ({ ...p, kredit: String(Math.max(0, round2(total - (pc.dibayar - num(p.kredit))))) }))} className="flex h-[24px] w-[26px] items-center justify-center border border-[#9aa7b8] bg-[#f3f3f3] text-[12px] disabled:opacity-50">✎</button>

                    <span className="text-right">Kartu Debit :</span>
                    <input type="number" min="0" value={rowOf('DEBIT').jumlah} onChange={(e) => setM('DEBIT', { jumlah: e.target.value })} placeholder="0,00" className={inpN} />
                    <span className="pl-2 text-right text-[13px]">Bank :</span>
                    <div className="flex gap-1">
                        <select value={rowOf('DEBIT').bank_id} onChange={(e) => setM('DEBIT', { bank_id: e.target.value })} className={sel}><option value="" />{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select>
                        <input value={rowOf('DEBIT').no_ref} onChange={(e) => setM('DEBIT', { no_ref: e.target.value })} className={txt} placeholder="No. kartu / ref" />
                    </div>
                    {gift('DEBIT')}

                    <span className="text-right">Kartu Kredit :</span>
                    <input type="number" min="0" value={rowOf('KREDIT').jumlah} onChange={(e) => setM('KREDIT', { jumlah: e.target.value })} placeholder="0,00" className={inpN} />
                    <span className="pl-2 text-right text-[13px]">Bank :</span>
                    <div className="flex gap-1">
                        <select value={rowOf('KREDIT').bank_id} onChange={(e) => setM('KREDIT', { bank_id: e.target.value })} className={sel}><option value="" />{banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select>
                        <input value={rowOf('KREDIT').no_ref} onChange={(e) => setM('KREDIT', { no_ref: e.target.value })} className={txt} placeholder="No. kartu / ref" />
                    </div>
                    {gift('KREDIT')}

                    <span className="text-right">E-Money :</span>
                    <input type="number" min="0" value={rowOf('EMONEY').jumlah} onChange={(e) => setM('EMONEY', { jumlah: e.target.value })} placeholder="0,00" className={inpN} />
                    <span className="pl-2 text-right text-[13px]">Prod. :</span>
                    <div className="flex gap-1">
                        <select value={rowOf('EMONEY').e_money_id} onChange={(e) => setM('EMONEY', { e_money_id: e.target.value })} className={sel}><option value="" />{eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}</select>
                        <input value={rowOf('EMONEY').no_ref} onChange={(e) => setM('EMONEY', { no_ref: e.target.value })} className={txt} placeholder="No. ref" />
                    </div>
                    {gift('EMONEY')}
                </div>

                {(pointValue > 0 || potNota > 0 || pajakNominal > 0 || biayaLain > 0 || giftPoints > 0 || point.mode === 'discount') && (
                    <div className="rounded border border-[#cbd5e1] bg-[#f8fafc] p-2 text-[11.5px]">
                        <div className="flex flex-wrap gap-x-4">
                            <span>Subtotal {rp(subtotal)}</span>
                            {potNota > 0 && <span>Potongan -{rp(potNota)}</span>}
                            {pointValue > 0 && <span className="text-[#1d4ed8]">Tukar Point -{rp(pointValue)}</span>}
                            {pajakNominal > 0 && <span>Pajak {rp(pajakNominal)}</span>}
                            {biayaLain > 0 && <span>Biaya Lain {rp(biayaLain)}</span>}
                            {giftPoints > 0 && <span className="text-[#166534]">Hadiah point: {rp(giftPoints).replace(/,00$/, '')}</span>}
                        </div>
                        {point.mode === 'discount' && (
                            <div className="mt-1 flex flex-wrap items-center gap-1">
                                <b className="text-[#1e40af]">Tukar Point jadi Diskon:</b>
                                {point.bisa_tukar ? (<>
                                    <span className="text-[#475569]">Saldo {rp(point.saldo).replace(/,00$/, '')} • 1 point = Rp {rp(point.nilai_tukar).replace(/,00$/, '')} • maks {maxPoinDiskon}</span>
                                    <input type="number" min="0" max={maxPoinDiskon} value={poinTukar} onChange={(e) => setPoinTukar(e.target.value === '' ? '' : String(Math.max(0, Math.min(maxPoinDiskon, Math.floor(num(e.target.value))))))} className={`${inp} w-20 text-right`} placeholder="0" />
                                    <button type="button" className={btn} onClick={() => setPoinTukar(String(maxPoinDiskon))}>Maks</button>
                                    <button type="button" className={btn} onClick={() => setPoinTukar('')}>Reset</button>
                                </>) : <span className="text-[#64748b]">{point.alasan || 'Pelanggan belum memiliki point.'}</span>}
                            </div>
                        )}
                    </div>
                )}

                <div className="space-y-1.5 pt-1">
                    <div className="flex items-center gap-3"><span className="w-28 text-right text-[16px] font-bold">Total Bayar :</span><div className="w-[380px] bg-[#00ff00] px-3 py-1 text-right font-mono text-[26px]">{rp(pc.dibayar)}</div></div>
                    <div className="flex items-center gap-3"><span className="w-28 text-right text-[16px] font-bold">{pc.over ? 'Kelebihan :' : 'Kekurangan :'}</span><div className="w-[380px] bg-[#f4a460] px-3 py-1 text-right font-mono text-[26px]">{rp(pc.over ? round2(pc.nonCash + pc.kredit - total) : pc.kurang)}</div></div>
                    {pc.kembalian > 0 && <div className="flex items-center gap-3"><span className="w-28 text-right text-[16px] font-bold">Kembali :</span><div className="w-[380px] bg-[#dcfce7] px-3 py-1 text-right font-mono text-[26px]">{rp(pc.kembalian)}</div></div>}
                </div>
                <div className="flex gap-2 text-[11px]"><span className="bg-[#c8c8f8] px-2 py-1">[Page-Up / Page-Down] : Berpindah</span><span className="bg-[#c8c8f8] px-2 py-1">[Enter] : Validasi</span></div>
            </div>
        </Modal>
    );
}
