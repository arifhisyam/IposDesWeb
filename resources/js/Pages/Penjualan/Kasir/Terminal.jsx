import React, { useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import { discountFactor, rp } from '../../Pembelian/Shared/money';

const inp = 'border border-[#9aa7b8] bg-white px-2 py-1 text-[12px] focus:border-[#2563eb] focus:outline-none';
const btn = 'rounded-[2px] border border-[#9aa7b8] bg-gradient-to-b from-[#fefefe] to-[#e4e9ef] px-3 py-1 text-[12px] hover:border-[#6a90b8]';

export default function KasirTerminal({ nextNo, customers = [], salespeople = [], warehouses = [], banks = [], eMoneys = [] }) {
    const { errors = {} } = usePage().props;
    const scanRef = useRef(null);
    const today = new Date().toISOString().slice(0, 10);

    const [scan, setScan] = useState('');
    const [searchResults, setSearchResults] = useState([]);
    const [customerId, setCustomerId] = useState(customers[0]?.id || '');
    const [warehouseId, setWarehouseId] = useState(warehouses[0]?.id || '');
    const [salespersonId, setSalespersonId] = useState('');
    const [caraBayar, setCaraBayar] = useState('TUNAI');
    const [bankId, setBankId] = useState('');
    const [eMoneyId, setEMoneyId] = useState('');
    const [potongan, setPotongan] = useState(0);
    const [pajakPersen, setPajakPersen] = useState(0);
    const [bayar, setBayar] = useState('');
    const [cart, setCart] = useState([]);

    const lineSub = (r) => Math.round(Number(r.qty || 0) * Number(r.harga || 0) * discountFactor(r.diskon) * 100) / 100;
    const subtotal = useMemo(() => cart.reduce((s, r) => s + lineSub(r), 0), [cart]);
    const total = useMemo(() => {
        const pot = Math.min(Number(potongan || 0), subtotal);
        const tax = Math.round((subtotal - pot) * Number(pajakPersen || 0)) / 100;
        return Math.max(0, Math.round((subtotal - pot + tax) * 100) / 100);
    }, [subtotal, potongan, pajakPersen]);
    const kembalian = useMemo(() => (caraBayar === 'TUNAI' ? Math.max(0, Number(bayar || 0) - total) : 0), [caraBayar, bayar, total]);

    const addToCart = (it) => {
        setCart((prev) => {
            const idx = prev.findIndex((c) => c.item_id === it.id && c.unit_id === it.base_unit_id);
            if (idx >= 0) {
                return prev.map((c, i) => (i === idx ? { ...c, qty: Number(c.qty) + 1 } : c));
            }
            return [
                ...prev,
                {
                    key: Math.random(),
                    item_id: it.id,
                    kode: it.kode,
                    nama: it.nama,
                    unit_id: it.base_unit_id,
                    units: it.units || [],
                    qty: 1,
                    harga: Number(it.resolved_price ?? it.harga_jual_default ?? 0),
                    diskon: it.resolved_discount || '',
                    is_serial: Boolean(it.is_serial),
                    serials: [],
                },
            ];
        });
        setScan('');
        setSearchResults([]);
        scanRef.current?.focus();
    };

    const handleScanSearch = async (q, autoPick = false) => {
        setScan(q);
        if (!q.trim()) {
            setSearchResults([]);
            return;
        }
        const cust = customers.find((c) => String(c.id) === String(customerId));
        const cg = cust?.customer_group_id ? `&customer_group_id=${cust.customer_group_id}` : '';
        const list = await (await fetch(`/penjualan/lookup/item?q=${encodeURIComponent(q)}${cg}`)).json();
        if (autoPick && list.length === 1) {
            addToCart(list[0]);
            return;
        }
        const exact = autoPick ? list.find((x) => x.kode === q.trim() || x.barcode === q.trim()) : null;
        if (exact) {
            addToCart(exact);
            return;
        }
        setSearchResults(list);
    };

    const submit = (e) => {
        e.preventDefault();
        router.post('/penjualan/kasir', {
            tanggal: today,
            customer_id: customerId,
            salesperson_id: salespersonId || null,
            warehouse_id: warehouseId,
            cara_bayar: caraBayar,
            bank_id: bankId || null,
            e_money_id: eMoneyId || null,
            potongan,
            pajak_persen: pajakPersen,
            bayar: bayar === '' ? total : bayar,
            lines: cart.map((c) => ({
                item_id: c.item_id,
                unit_id: c.unit_id,
                qty: c.qty,
                harga: c.harga,
                diskon: c.diskon || null,
                serials: c.serials,
            })),
        });
    };

    return (
        <RibbonLayout title="Kasir (POS) - i P o s 4.0" activeWorkspaceTab="Kasir POS" initialRibbon="penjualan" shortcutHints="[ENTER] : Tambah Item, [F11] : Bayar">
            <Head title="Kasir (POS)" />
            <form onSubmit={submit} className="flex flex-1 flex-col overflow-hidden bg-[#f1f5f9]">
                {Object.keys(errors).length > 0 && (
                    <div className="border-b border-red-300 bg-red-50 px-3 py-1 text-[11.5px] text-red-700">
                        {Object.values(errors).flat().join(' • ')}
                    </div>
                )}

                {/* Top POS Bar */}
                <div className="grid grid-cols-1 gap-2 border-b border-[#cbd5e1] bg-[#e2e8f0] p-2.5 text-[12px] md:grid-cols-4">
                    <div>No: <span className="font-mono font-bold">{nextNo}</span></div>
                    <label className="flex items-center gap-1.5">Pelanggan:
                        <select value={customerId} onChange={(e) => setCustomerId(e.target.value)} className={`${inp} flex-1 py-0.5`}>
                            {customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}
                        </select>
                    </label>
                    <label className="flex items-center gap-1.5">Gudang:
                        <select value={warehouseId} onChange={(e) => setWarehouseId(e.target.value)} className={`${inp} flex-1 py-0.5`}>
                            {warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode} - {w.nama}</option>)}
                        </select>
                    </label>
                    <label className="flex items-center gap-1.5">Sales:
                        <select value={salespersonId} onChange={(e) => setSalespersonId(e.target.value)} className={`${inp} flex-1 py-0.5`}>
                            <option value="">- Umum -</option>
                            {salespeople.map((s) => <option key={s.id} value={s.id}>{s.nama}</option>)}
                        </select>
                    </label>
                </div>

                {/* Barcode / Item Scanner + Total Display */}
                <div className="flex flex-wrap items-center justify-between gap-4 border-b border-[#cbd5e1] bg-white px-3 py-2">
                    <div className="relative flex-1 min-w-[280px]">
                        <input
                            ref={scanRef}
                            type="text"
                            autoFocus
                            value={scan}
                            onChange={(e) => handleScanSearch(e.target.value, false)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    handleScanSearch(scan, true);
                                }
                            }}
                            placeholder="Scan Barcode / Ketik Kode atau Nama Item lalu Enter..."
                            className={`${inp} h-9 w-full text-[13px] font-medium`}
                        />
                        {searchResults.length > 0 && (
                            <div className="absolute left-0 right-0 top-9 z-40 max-h-60 overflow-auto border border-[#6a90b8] bg-white shadow-lg">
                                {searchResults.map((it) => (
                                    <div key={it.id} onClick={() => addToCart(it)} className="flex cursor-pointer justify-between px-3 py-1.5 text-[12px] hover:bg-[#dbeafe]">
                                        <span><strong className="font-mono">{it.kode}</strong> — {it.nama}</span>
                                        <span className="font-mono font-semibold">Rp {rp(it.resolved_price ?? it.harga_jual_default)}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="rounded border border-[#166534] bg-[#0f172a] px-5 py-1.5 text-right text-[#4ade80]">
                        <div className="text-[10px] uppercase tracking-wider text-[#94a3b8]">Total Tagihan</div>
                        <div className="font-mono text-2xl font-bold">Rp {rp(total)}</div>
                    </div>
                </div>

                {/* Cart Grid */}
                <div className="flex-1 overflow-auto bg-white">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 bg-[#dfe6ee]">
                            <tr>
                                {['#', 'Kode', 'Nama Item', 'Qty', 'Satuan', 'Harga', 'Diskon', 'Subtotal', ''].map((h, i) => (
                                    <th key={i} className="border border-[#cbd5e1] px-2 py-1.5 text-left font-semibold">{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {cart.map((c, i) => (
                                <tr key={c.key} className="hover:bg-[#f8fafc]">
                                    <td className="border border-[#e2e8f0] px-2 text-center">{i + 1}</td>
                                    <td className="border border-[#e2e8f0] px-2 font-mono">{c.kode}</td>
                                    <td className="border border-[#e2e8f0] px-2">{c.nama}</td>
                                    <td className="w-20 border border-[#e2e8f0] p-1">
                                        <input type="number" min="0.01" step="0.01" value={c.qty} onChange={(e) => setCart((p) => p.map((r, x) => (x === i ? { ...r, qty: e.target.value } : r)))} className="w-full text-right focus:outline-none" />
                                    </td>
                                    <td className="w-24 border border-[#e2e8f0] p-1">
                                        <select value={c.unit_id} onChange={(e) => setCart((p) => p.map((r, x) => (x === i ? { ...r, unit_id: e.target.value } : r)))} className="w-full bg-transparent">
                                            {c.units.map((u) => <option key={u.unit_id} value={u.unit_id}>{u.nama}</option>)}
                                        </select>
                                    </td>
                                    <td className="w-28 border border-[#e2e8f0] p-1">
                                        <input type="number" min="0" value={c.harga} onChange={(e) => setCart((p) => p.map((r, x) => (x === i ? { ...r, harga: e.target.value } : r)))} className="w-full text-right focus:outline-none" />
                                    </td>
                                    <td className="w-20 border border-[#e2e8f0] p-1">
                                        <input value={c.diskon} onChange={(e) => setCart((p) => p.map((r, x) => (x === i ? { ...r, diskon: e.target.value } : r)))} className="w-full text-right focus:outline-none" />
                                    </td>
                                    <td className="w-32 border border-[#e2e8f0] px-2 text-right font-semibold">{rp(lineSub(c))}</td>
                                    <td className="w-8 border border-[#e2e8f0] text-center">
                                        <button type="button" onClick={() => setCart((p) => p.filter((_, x) => x !== i))} className="text-red-600">×</button>
                                    </td>
                                </tr>
                            ))}
                            {cart.length === 0 && (
                                <tr><td colSpan={9} className="p-8 text-center text-[#64748b]">Keranjang kasir kosong. Scan barcode atau ketik nama item di atas.</td></tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Payment Footer */}
                <div className="flex flex-wrap items-center justify-between gap-4 border-t border-[#cbd5e1] bg-[#e2e8f0] p-3 text-[12px]">
                    <div className="flex flex-wrap items-center gap-3">
                        <label className="flex items-center gap-1">Potongan: <input type="number" min="0" value={potongan} onChange={(e) => setPotongan(e.target.value)} className={`${inp} w-24 text-right`} /></label>
                        <label className="flex items-center gap-1">Pajak %: <input type="number" min="0" max="100" value={pajakPersen} onChange={(e) => setPajakPersen(e.target.value)} className={`${inp} w-16 text-right`} /></label>
                        <label className="flex items-center gap-1">Cara Bayar:
                            <select value={caraBayar} onChange={(e) => setCaraBayar(e.target.value)} className={`${inp} w-28`}>
                                {['TUNAI', 'TRANSFER', 'EMONEY', 'BG_CEK'].map((c) => <option key={c} value={c}>{c}</option>)}
                            </select>
                        </label>
                        {['TRANSFER', 'BG_CEK'].includes(caraBayar) && (
                            <select value={bankId} onChange={(e) => setBankId(e.target.value)} className={`${inp} w-32`}>
                                <option value="">- Bank -</option>
                                {banks.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}
                            </select>
                        )}
                        {caraBayar === 'EMONEY' && (
                            <select value={eMoneyId} onChange={(e) => setEMoneyId(e.target.value)} className={`${inp} w-32`}>
                                <option value="">- E-Money -</option>
                                {eMoneys.map((b) => <option key={b.id} value={b.id}>{b.nama}</option>)}
                            </select>
                        )}
                        <label className="flex items-center gap-1 font-semibold">Bayar:
                            <input type="number" min="0" value={bayar} placeholder={total} onChange={(e) => setBayar(e.target.value)} className={`${inp} w-32 text-right font-bold`} />
                        </label>
                        <div className="font-semibold text-[#166534]">Kembali: Rp {rp(kembalian)}</div>
                    </div>

                    <div className="flex items-center gap-2">
                        <button type="button" onClick={() => router.visit('/penjualan/kasir')} className={btn}>Daftar Kasir</button>
                        <button type="submit" disabled={cart.length === 0} className="rounded-[2px] border border-[#15803d] bg-[#16a34a] px-4 py-1.5 font-bold text-white hover:bg-[#15803d] disabled:opacity-50">
                            Bayar & Cetak Struk
                        </button>
                    </div>
                </div>
            </form>
        </RibbonLayout>
    );
}
