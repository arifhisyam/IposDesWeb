import React, { useEffect } from 'react';
import { num, rp, tgl } from './Shared/money';
import Letterhead from '@/Components/Desktop/Letterhead';

/** Halaman cetak sederhana (A4). Dipanggil via window.open(.../cetak). */
export default function Print({ title, doc }) {
    useEffect(() => { setTimeout(() => window.print(), 400); }, []);
    const lines = doc.items || [];
    return (
        <div className="mx-auto max-w-[800px] bg-white p-6 text-[12px] text-black">
            <Letterhead />
            <h1 className="text-center text-lg font-bold">{title}</h1>
            <div className="my-3 grid grid-cols-2 gap-2">
                <div>No : {doc.no_transaksi}<br />Tanggal : {tgl(doc.tanggal)}</div>
                <div>Supplier : {doc.supplier?.nama}{doc.warehouse && <><br />Gudang : {doc.warehouse.fungsi || doc.warehouse.kode}</>}{doc.no_bg && <><br />No BG/Cek : {doc.no_bg}</>}</div>
            </div>
            <table className="w-full border-collapse">
                <thead><tr className="border-y border-black">{(doc.cara_bayar && !doc.warehouse ? ['No Faktur', 'Jumlah'] : ['Kode', 'Nama', 'Qty', 'Satuan', 'Harga', 'Pot', 'Total']).map((c) => <th key={c} className="px-1 py-1 text-left">{c}</th>)}</tr></thead>
                <tbody>
                    {lines.map((l) => doc.warehouse
                        ? (<tr key={l.id}><td className="px-1">{l.item?.kode}</td><td className="px-1">{l.item?.nama}</td><td className="px-1 text-right">{num(l.qty)}</td><td className="px-1">{l.unit?.kode || l.unit?.nama}</td><td className="px-1 text-right">{rp(l.harga)}</td><td className="px-1">{l.diskon}</td><td className="px-1 text-right">{rp(l.subtotal)}</td></tr>)
                        : (<tr key={l.id}><td className="px-1">{l.purchase?.no_transaksi}</td><td className="px-1 text-right">{rp(l.jumlah)}</td></tr>))}
                </tbody>
            </table>
            <div className="mt-3 text-right">{doc.potongan > 0 && <div>Potongan : {rp(doc.potongan)}</div>}{doc.pajak_nominal > 0 && <div>Pajak : {rp(doc.pajak_nominal)}</div>}{doc.biaya_lain > 0 && <div>Biaya Lain : {rp(doc.biaya_lain)}</div>}<div className="font-bold">Total : {rp(doc.total)}</div></div>
        </div>
    );
}
