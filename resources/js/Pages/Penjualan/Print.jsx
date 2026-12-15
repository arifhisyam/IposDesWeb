import React from 'react';
import { num, rp, tgl } from '../Pembelian/Shared/money';
import Letterhead from '@/Components/Desktop/Letterhead';

const cell = 'border border-gray-300 px-1.5 py-0.5';

/**
 * Cetak dokumen penjualan: Pesanan Penjualan, Penawaran Harga (quotation), Faktur Penjualan, Retur, Pembayaran.
 * Penawaran Harga tidak menampilkan DP / status kirim, tetapi menampilkan masa berlaku penawaran.
 */
export default function Print({ title, doc, jenis = null }) {
    const lines = doc.items || [];
    const isPay = lines.some((l) => l.sale);
    const isQuote = jenis === 'penawaran';
    const team = doc.sales_team || [];
    const dp = num(doc.dp);
    const dpSo = num(doc.dp_so);

    return (
        <div className="mx-auto max-w-3xl bg-white p-6 text-[12px] text-black">
            <Letterhead />
            <div className="mb-3 flex items-start justify-between border-b-2 border-black pb-2">
                <div>
                    <div className="text-base font-bold">{title}</div>
                    <div>No: {doc.no_transaksi} • Tanggal: {tgl(doc.tanggal)}</div>
                    {isQuote && doc.berlaku_sampai && <div>Berlaku sampai: {tgl(doc.berlaku_sampai)}</div>}
                    {!isQuote && doc.tgl_kirim && <div>Tgl Kirim: {tgl(doc.tgl_kirim)}</div>}
                    {doc.sales_order?.no_transaksi && <div>No Pesanan: {doc.sales_order.no_transaksi}</div>}
                </div>
                <button type="button" onClick={() => window.print()} className="border border-gray-400 px-3 py-1 print:hidden">Cetak</button>
            </div>
            <div className="mb-3 grid grid-cols-2 gap-2">
                <div>
                    {isQuote ? 'Kepada Yth.' : 'Pelanggan'} : {doc.customer?.nama}
                    {doc.customer?.alamat && <><br />{doc.customer.alamat}</>}
                    {!isQuote && doc.warehouse && <><br />Gudang : {doc.warehouse.fungsi || doc.warehouse.kode}</>}
                    {doc.no_bg && <><br />No BG/Cek : {doc.no_bg}</>}
                </div>
                <div className="text-right">
                    {team.length > 0
                        ? <>Sales : {team.map((t) => `${t.salesperson?.nama} (${num(t.porsi_persen)}%)`).join(', ')}<br /></>
                        : doc.salesperson && <>Sales : {doc.salesperson.nama}<br /></>}
                    {doc.cara_bayar && <>Cara Bayar : {doc.cara_bayar}<br /></>}
                    {doc.jatuh_tempo && <>Jatuh Tempo : {tgl(doc.jatuh_tempo)}</>}
                </div>
            </div>
            {isQuote && <p className="mb-2">Dengan hormat, bersama ini kami sampaikan penawaran harga sebagai berikut:</p>}
            <table className="mb-3 w-full border-collapse border border-gray-400">
                <thead className="bg-gray-100"><tr>{(isPay ? ['No Faktur', 'Tgl Faktur', 'Total Faktur', 'Jumlah Bayar'] : ['Kode', 'Nama Item', 'Qty', 'Satuan', 'Harga', 'Diskon', 'Subtotal']).map((x) => <th key={x} className="border border-gray-400 px-2 py-1 text-left">{x}</th>)}</tr></thead>
                <tbody>{lines.map((l) => (isPay
                    ? (<tr key={l.id}><td className={cell}>{l.sale?.no_transaksi}</td><td className={cell}>{tgl(l.sale?.tanggal)}</td><td className={`${cell} text-right`}>{rp(l.sale?.total)}</td><td className={`${cell} text-right`}>{rp(l.jumlah)}</td></tr>)
                    : (<tr key={l.id}><td className={cell}>{l.item?.kode}</td><td className={cell}>{l.item?.nama}</td><td className={`${cell} text-right`}>{num(l.qty)}</td><td className={cell}>{l.unit?.kode || l.unit?.nama}</td><td className={`${cell} text-right`}>{rp(l.harga)}</td><td className={cell}>{l.diskon}</td><td className={`${cell} text-right`}>{rp(l.subtotal)}</td></tr>)))}</tbody>
            </table>
            <div className="ml-auto w-72 space-y-1 text-right">
                {doc.subtotal !== undefined && <div>Subtotal : {rp(doc.subtotal)}</div>}
                {num(doc.potongan) > 0 && <div>Potongan{doc.diskon_nota ? ` (${doc.diskon_nota}%)` : ''} : {rp(doc.potongan)}</div>}
                {num(doc.pajak_nominal) > 0 && <div>Pajak ({num(doc.pajak_persen)}%) : {rp(doc.pajak_nominal)}</div>}
                {num(doc.biaya_lain) > 0 && <div>Biaya Lain : {rp(doc.biaya_lain)}</div>}
                <div className="border-t border-black pt-1 text-sm font-bold">Total : Rp {rp(doc.total)}</div>
                {!isQuote && dp > 0 && <><div>DP Diterima ({doc.dp_cara_bayar}) : {rp(dp)}</div><div className="font-semibold">Sisa : {rp(Math.max(0, num(doc.total) - dp))}</div></>}
                {dpSo > 0 && <><div>Potong DP Pesanan : {rp(dpSo)}</div><div className="font-semibold">Sisa Tagihan : {rp(num(doc.total) - dpSo)}</div></>}
            </div>
            <div className="mt-10 grid grid-cols-2 text-center">
                <div>{isQuote ? 'Hormat kami,' : 'Penerima,'}<div className="mt-14">(________________)</div></div>
                <div>{isQuote ? 'Disetujui,' : 'Hormat kami,'}<div className="mt-14">(________________)</div></div>
            </div>
        </div>
    );
}
