import React from 'react';
import { num, rp } from '../Pembelian/Shared/money';

export default function Print({ title, doc }) {
    const lines = doc.items || [];
    const isPay = lines.some((l) => l.sale);

    return (
        <div className="mx-auto max-w-3xl bg-white p-6 text-[12px] text-black">
            <div className="mb-3 flex items-start justify-between border-b-2 border-black pb-2">
                <div><div className="text-base font-bold">{title}</div><div>No: {doc.no_transaksi} • Tanggal: {doc.tanggal}</div></div>
                <button type="button" onClick={() => window.print()} className="border border-gray-400 px-3 py-1 print:hidden">Cetak</button>
            </div>
            <div className="mb-3 grid grid-cols-2 gap-2">
                <div>Pelanggan : {doc.customer?.nama}{doc.warehouse && <><br />Gudang : {doc.warehouse.fungsi || doc.warehouse.kode}</>}{doc.no_bg && <><br />No BG/Cek : {doc.no_bg}</>}</div>
                <div className="text-right">{doc.cara_bayar && <>Cara Bayar : {doc.cara_bayar}<br /></>}{doc.jatuh_tempo && <>Jatuh Tempo : {doc.jatuh_tempo}</>}</div>
            </div>
            <table className="mb-3 w-full border-collapse border border-gray-400">
                <thead className="bg-gray-100"><tr>{isPay ? ['No Faktur', 'Tgl Faktur', 'Total Faktur', 'Jumlah Bayar'].map((h) => <th key={h} className="border border-gray-400 px-2 py-1 text-left">{h}</th>) : ['Kode', 'Nama Item', 'Qty', 'Satuan', 'Harga', 'Diskon', 'Subtotal'].map((h) => <th key={h} className="border border-gray-400 px-2 py-1 text-left">{h}</th>)}</tr></thead>
                <tbody>{lines.map((l) => isPay
                    ? (<tr key={l.id}><td className="border border-gray-300 px-1.5 py-0.5">{l.sale?.no_transaksi}</td><td className="border border-gray-300 px-1.5 py-0.5">{l.sale?.tanggal}</td><td className="border border-gray-300 px-1.5 py-0.5 text-right">{rp(l.sale?.total)}</td><td className="border border-gray-300 px-1.5 py-0.5 text-right">{rp(l.jumlah)}</td></tr>)
                    : (<tr key={l.id}><td className="border border-gray-300 px-1.5 py-0.5">{l.item?.kode}</td><td className="border border-gray-300 px-1.5 py-0.5">{l.item?.nama}</td><td className="border border-gray-300 px-1.5 py-0.5 text-right">{num(l.qty)}</td><td className="border border-gray-300 px-1.5 py-0.5">{l.unit?.kode || l.unit?.nama}</td><td className="border border-gray-300 px-1.5 py-0.5 text-right">{rp(l.harga)}</td><td className="border border-gray-300 px-1.5 py-0.5">{l.diskon}</td><td className="border border-gray-300 px-1.5 py-0.5 text-right">{rp(l.subtotal)}</td></tr>))}</tbody>
            </table>
            <div className="ml-auto w-64 space-y-1 text-right">
                {doc.subtotal !== undefined && <div>Subtotal : {rp(doc.subtotal)}</div>}
                {Number(doc.potongan || 0) > 0 && <div>Potongan : {rp(doc.potongan)}</div>}
                {Number(doc.pajak_nominal || 0) > 0 && <div>Pajak : {rp(doc.pajak_nominal)}</div>}
                <div className="border-t border-black pt-1 text-sm font-bold">Total : Rp {rp(doc.total)}</div>
            </div>
        </div>
    );
}
