import React, { useEffect, useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { num, rp, tgl } from '../../Pembelian/Shared/money';
import { loadReceiptSettings, metodeLabel, saveReceiptSettings } from './posShared';

const qty = (v) => rp(v).replace(/,00$/, '');

/** Struk thermal 58mm / 80mm - siap cetak lewat window.print() (ukuran kertas diatur oleh @page). */
export default function KasirReceipt({ doc, toko, auto = false, printer = null }) {
    // Pengaturan Mini Printer & Kasir (server) menjadi acuan; pilihan lokal hanya menimpa tampilan sementara.
    const [set, setSet] = useState(() => ({
        ...loadReceiptSettings(),
        ...(printer ? { lebar: printer.lebar, footer: printer.footer || '', catatan: printer.catatan || '' } : {}),
    }));
    const w = set.lebar === 80 ? 72 : 48; // lebar area cetak (mm)
    const fs = set.lebar === 80 ? 12 : 11;

    const update = (patch) => {
        const n = { ...set, ...patch };
        setSet(n);
        saveReceiptSettings(n);
    };

    useEffect(() => {
        if (!auto || !set.autoPrint) return undefined;
        const t = window.setTimeout(() => window.print(), 450);
        return () => window.clearTimeout(t);
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        const onKey = (e) => {
            if (e.key === 'Enter') { e.preventDefault(); router.visit('/penjualan/kasir/terminal'); }
            else if (e.key.toLowerCase() === 'p') { e.preventDefault(); window.print(); }
            else if (e.key === 'Escape') router.visit('/penjualan/kasir');
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    const team = useMemo(() => (doc.sales_team || doc.salesTeam || []).map((t) => t.salesperson?.nama).filter(Boolean), [doc]);
    const payments = doc.payments || [];
    const items = doc.items || [];
    const Row = ({ l, r, bold }) => <div className={`flex justify-between gap-2 ${bold ? 'font-bold' : ''}`}><span>{l}</span><span className="whitespace-nowrap">{r}</span></div>;
    const Line = () => <div className="my-1 border-t border-dashed border-black" />;

    return (
        <div className="min-h-screen bg-[#e2e8f0] py-4 print:min-h-0 print:bg-white print:p-0">
            <Head title={`Struk ${doc.no_transaksi}`} />
            <style>{`@media print { @page { size: ${set.lebar}mm auto; margin: 0; } html, body { background: #fff !important; } }`}</style>

            <div className="mx-auto mb-3 flex max-w-xl flex-wrap items-center justify-center gap-2 px-2 font-sans text-[12px] print:hidden">
                <label className="flex items-center gap-1">Kertas
                    <select value={set.lebar} onChange={(e) => update({ lebar: Number(e.target.value) })} className="border border-[#94a3b8] bg-white px-1 py-1">
                        <option value={58}>58 mm</option><option value={80}>80 mm</option>
                    </select>
                </label>
                <button type="button" onClick={() => window.print()} className="rounded border border-[#94a3b8] bg-white px-3 py-1.5 font-medium">Cetak Struk [P]</button>
                <button type="button" onClick={() => router.visit('/penjualan/kasir/terminal')} className="rounded border border-[#1d4ed8] bg-[#2563eb] px-3 py-1.5 font-semibold text-white">Transaksi Baru [Enter]</button>
                <button type="button" onClick={() => router.visit('/penjualan/kasir')} className="rounded border border-[#94a3b8] bg-white px-3 py-1.5">Daftar Kasir [Esc]</button>
            </div>

            {Array.from({ length: Math.max(1, printer?.copies || 1) }).map((_, copyNo) => (
            <div key={copyNo} className="mx-auto mb-3 bg-white p-[3mm] font-mono leading-snug text-black shadow print:shadow-none" style={{ width: `${w + 6}mm`, fontSize: `${fs}px` }}>
                <div className="text-center">
                    {printer?.logo && <img src={printer.logo} alt="" className="mx-auto mb-1 max-h-[24mm] max-w-full object-contain" />}
                    <div className="text-[1.15em] font-bold">{toko || 'iPos Web 4.0'}</div>
                    {printer?.header && <div>{printer.header}</div>}
                    <div>STRUK PENJUALAN{copyNo > 0 ? ` (SALINAN ${copyNo})` : ''}</div>
                </div>
                <Line />
                <Row l="No" r={doc.no_transaksi} />
                <Row l="Tgl" r={tgl(doc.tanggal)} />
                <Row l="Kasir" r={doc.creator?.username || '-'} />
                <Row l="Pelanggan" r={doc.customer?.nama || '-'} />
                {set.tampilSales && team.length > 0 && <Row l="Sales" r={team.join(', ')} />}
                <Line />
                {items.map((l) => (
                    <div key={l.id} className="mb-1">
                        <div className="font-semibold">{l.item?.nama}</div>
                        <Row l={`${qty(l.qty)} ${l.unit?.kode || ''} x ${qty(l.harga)}`} r={l.tukar_poin ? 'POINT' : rp(l.subtotal)} />
                        {Boolean(l.diskon) && !l.tukar_poin && <div className="pl-2 text-[0.9em]">Disk {l.diskon}%</div>}
                        {Boolean(l.tukar_poin) && <div className="pl-2 text-[0.9em]">Tukar {qty(l.poin_dipakai)} point</div>}
                    </div>
                ))}
                <Line />
                <Row l="Subtotal" r={rp(doc.subtotal)} />
                {num(doc.potongan) > 0 && <Row l="Potongan" r={`-${rp(doc.potongan)}`} />}
                {num(doc.point_redeem_value) > 0 && <Row l={` (tukar ${qty(doc.point_redeemed)} point)`} r="" />}
                {num(doc.pajak_nominal) > 0 && <Row l={`Pajak ${qty(doc.pajak_persen)}%`} r={rp(doc.pajak_nominal)} />}
                {num(doc.biaya_lain) > 0 && <Row l="Biaya Lain" r={rp(doc.biaya_lain)} />}
                <Row l="TOTAL" r={rp(doc.total)} bold />
                <Line />
                {payments.length > 0 ? payments.map((p) => (
                    <Row key={p.id}
                        l={`${metodeLabel(p.metode)}${p.bank ? ` ${p.bank.kode}` : ''}${p.eMoney || p.e_money ? ` ${(p.eMoney || p.e_money).kode}` : ''}`}
                        r={rp(p.metode === 'TUNAI' ? p.diterima : p.jumlah)} />
                )) : <Row l={`Bayar (${doc.cara_bayar})`} r={rp(doc.bayar)} />}
                <Row l="Kembali" r={rp(doc.kembalian)} bold />
                {set.tampilPoin && (num(doc.point_earned) > 0 || num(doc.point_redeemed) > 0) && (
                    <>
                        <Line />
                        {num(doc.point_earned) > 0 && <Row l="Point didapat" r={`+${qty(doc.point_earned)}`} />}
                        {num(doc.point_redeemed) > 0 && <Row l="Point ditukar" r={`-${qty(doc.point_redeemed)}`} />}
                        <Row l="Sisa point" r={qty(doc.customer?.total_poin)} />
                    </>
                )}
                <Line />
                {set.catatan && <div className="text-center text-[0.9em]">{set.catatan}</div>}
                {set.footer && <div className="mt-1 text-center font-semibold">{set.footer}</div>}
                <div className="mt-2 text-center text-[0.8em]">{doc.komputer ? `${doc.komputer} • ` : ''}{new Date().toLocaleString('id-ID')}</div>
            </div>
            ))}
            {Array.from({ length: Math.max(0, printer?.barisKosong || 0) }).map((_, i) => <div key={`b${i}`} className="h-[1em] print:block hidden" />)}
        </div>
    );
}
