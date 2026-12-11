import React, { useEffect, useRef, useState } from 'react';
import { Head } from '@inertiajs/react';
import { rp } from '../../Pembelian/Shared/money';
import { cleanTerminal, displayChannelName, displayStorageKey, loadDisplaySettings } from './posShared';

const qty = (v) => rp(v).replace(/,00$/, '');

/**
 * Layar kedua kasir (Customer Display). Sinkron real-time lewat:
 *  1) BroadcastChannel  2) localStorage (event storage)  3) polling server tiap 1,5 detik (komputer lain).
 * State terbaru (ts terbesar) selalu menang.
 */
export default function CustomerDisplay({ terminal: terminalProp, toko }) {
    const terminal = cleanTerminal(terminalProp);
    const [state, setState] = useState(() => {
        try {
            return JSON.parse(window.localStorage.getItem(displayStorageKey(terminal))) || { stage: 'idle', ts: 0 };
        } catch {
            return { stage: 'idle', ts: 0 };
        }
    });
    const [now, setNow] = useState(new Date());
    const [fs, setFs] = useState(false);
    const [link, setLink] = useState('menunggu');
    const lastTs = useRef(state.ts || 0);
    const listRef = useRef(null);

    const accept = (s, via) => {
        if (!s || typeof s !== 'object') return;
        if ((s.ts || 0) < lastTs.current) return;
        lastTs.current = s.ts || 0;
        setState(s);
        setLink(via);
    };

    useEffect(() => {
        let ch = null;
        try {
            ch = new BroadcastChannel(displayChannelName(terminal));
            ch.onmessage = (e) => accept(e.data, 'langsung');
        } catch { /* tidak didukung: pakai localStorage + polling */ }

        const onStorage = (e) => {
            if (e.key === displayStorageKey(terminal) && e.newValue) {
                try { accept(JSON.parse(e.newValue), 'langsung'); } catch { /* abaikan */ }
            }
        };
        window.addEventListener('storage', onStorage);

        const poll = async () => {
            try {
                const res = await fetch(`/pos/customer-display/state?terminal=${encodeURIComponent(terminal)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (res.ok) accept(await res.json(), 'server');
            } catch { /* offline sementara */ }
        };
        poll();
        const pt = window.setInterval(poll, 1500);
        const ct = window.setInterval(() => setNow(new Date()), 1000);
        const onFs = () => setFs(Boolean(document.fullscreenElement));
        document.addEventListener('fullscreenchange', onFs);

        return () => {
            ch?.close();
            window.removeEventListener('storage', onStorage);
            window.clearInterval(pt);
            window.clearInterval(ct);
            document.removeEventListener('fullscreenchange', onFs);
        };
    }, [terminal]);

    useEffect(() => { listRef.current?.scrollTo({ top: listRef.current.scrollHeight }); }, [state.items?.length, state.total]);

    const toggleFs = () => (document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen?.());
    const fallback = loadDisplaySettings();
    const welcome = state.welcome?.length ? state.welcome : [fallback.baris1, fallback.baris2];
    const stage = state.stage === 'idle' ? 'welcome' : state.stage;
    const name = state.toko || toko || 'iPos Web 4.0';

    return (
        <div className="fixed inset-0 flex flex-col bg-[#0b1220] text-white select-none" onDoubleClick={toggleFs}>
            <Head title="Customer Display" />
            <div className="flex items-center justify-between bg-[#111c33] px-6 py-3 text-[18px]">
                <div className="font-bold tracking-wide">{name}</div>
                <div className="font-mono text-[#94a3b8]">{now.toLocaleDateString('id-ID')} {now.toLocaleTimeString('id-ID')}</div>
            </div>

            {stage === 'welcome' && (
                <div className="flex flex-1 flex-col items-center justify-center gap-4 text-center">
                    <div className="text-[64px] font-bold leading-tight text-[#fde68a]">{welcome[0]}</div>
                    <div className="text-[48px] text-[#e2e8f0]">{welcome[1]}</div>
                </div>
            )}

            {(stage === 'scan' || stage === 'pay') && (
                <div className="flex min-h-0 flex-1 gap-4 p-4">
                    <div className="flex min-w-0 flex-[3] flex-col">
                        {state.last && (
                            <div className="mb-3 flex items-center gap-5 rounded-lg bg-[#16233f] p-4">
                                {state.last.image_url && <img src={state.last.image_url} alt="" className="h-36 w-36 rounded bg-white object-contain" />}
                                <div className="min-w-0 flex-1">
                                    <div className="truncate text-[40px] font-bold leading-tight">{state.last.nama}</div>
                                    <div className="mt-1 text-[28px] text-[#cbd5e1]">
                                        {qty(state.last.qty)} {state.last.unit} × {qty(state.last.harga)}
                                        {state.last.diskon ? <span className="ml-3 text-[#fbbf24]">disk {state.last.diskon}%</span> : null}
                                    </div>
                                    <div className="mt-1 text-[44px] font-bold text-[#4ade80]">{state.last.tukar_poin ? 'TUKAR POINT' : `Rp ${rp(state.last.subtotal)}`}</div>
                                </div>
                            </div>
                        )}
                        <div ref={listRef} className="min-h-0 flex-1 overflow-auto rounded-lg bg-[#101a30]">
                            <table className="w-full text-[22px]">
                                <tbody>
                                    {(state.items || []).map((it, i) => (
                                        <tr key={i} className="border-b border-[#1e2a47]">
                                            <td className="px-4 py-2">{it.nama}<div className="text-[16px] text-[#94a3b8]">{qty(it.qty)} {it.unit} × {qty(it.harga)}{it.diskon ? ` (disk ${it.diskon}%)` : ''}</div></td>
                                            <td className="px-4 py-2 text-right font-mono">{it.tukar_poin ? 'POINT' : rp(it.subtotal)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div className="flex w-[34%] min-w-[320px] flex-col justify-end gap-3">
                        {state.pelanggan && <div className="rounded bg-[#16233f] px-4 py-2 text-[20px]">Pelanggan: <b>{state.pelanggan}</b>{state.poin > 0 ? <span className="ml-2 text-[#93c5fd]">• {qty(state.poin)} poin</span> : null}</div>}
                        <div className="space-y-1 rounded-lg bg-[#16233f] p-4 text-[22px]">
                            <div className="flex justify-between"><span>Subtotal</span><span className="font-mono">{rp(state.subtotal)}</span></div>
                            {state.potongan > 0 && <div className="flex justify-between text-[#fbbf24]"><span>Diskon</span><span className="font-mono">-{rp(state.potongan)}</span></div>}
                            {state.pajak > 0 && <div className="flex justify-between"><span>Pajak</span><span className="font-mono">{rp(state.pajak)}</span></div>}
                        </div>
                        <div className="rounded-lg bg-[#052e16] p-4 text-right">
                            <div className="text-[20px] text-[#86efac]">TOTAL</div>
                            <div className="font-mono text-[64px] font-bold leading-none text-[#4ade80]">{rp(state.total)}</div>
                        </div>
                        {stage === 'pay' && (
                            <div className="space-y-1 rounded-lg bg-[#16233f] p-4 text-[26px]">
                                <div className="flex justify-between"><span>Bayar</span><span className="font-mono">{rp(state.dibayar)}</span></div>
                                {state.kurang > 0 ? <div className="flex justify-between text-[#fca5a5]"><span>Kurang</span><span className="font-mono">{rp(state.kurang)}</span></div>
                                    : <div className="flex justify-between text-[#4ade80]"><span>Kembali</span><span className="font-mono font-bold">{rp(state.kembalian)}</span></div>}
                            </div>
                        )}
                    </div>
                </div>
            )}

            {stage === 'done' && (
                <div className="flex flex-1 flex-col items-center justify-center gap-5 text-center">
                    <div className="text-[56px] font-bold text-[#fde68a]">Terima Kasih</div>
                    <div className="text-[28px] text-[#cbd5e1]">Total Rp {rp(state.total)} • Dibayar Rp {rp(state.dibayar)}</div>
                    {state.kembalian > 0 && (
                        <div><div className="text-[28px] text-[#86efac]">Kembalian</div><div className="font-mono text-[96px] font-bold leading-none text-[#4ade80]">{rp(state.kembalian)}</div></div>
                    )}
                    <div className="text-[28px] text-[#e2e8f0]">{welcome[0]} {welcome[1]}</div>
                </div>
            )}

            <div className="flex items-center justify-between bg-[#111c33] px-6 py-1.5 text-[12px] text-[#64748b]">
                <span>Terminal {terminal} • sinkron: {link}</span>
                {!fs && <button type="button" onClick={toggleFs} className="rounded border border-[#334155] px-2 py-0.5 text-[#94a3b8] hover:text-white">Layar Penuh (atau klik ganda)</button>}
            </div>
        </div>
    );
}
