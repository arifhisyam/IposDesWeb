import React from 'react';
import { router } from '@inertiajs/react';
import { num, rp } from '../../Pembelian/Shared/money';

export default function KasirReceipt({ doc }) {
    return (
        <div className="min-h-screen bg-[#f1f5f9] p-6 print:bg-white print:p-0">
            <div className="mx-auto max-w-xs border border-[#cbd5e1] bg-white p-4 font-mono text-[11px] text-black shadow print:border-0 print:shadow-none">
                <div className="border-b border-dashed border-black pb-2 text-center">
                    <div className="text-[13px] font-bold">iPos Web 4.0</div>
                    <div>STRUK PENJUALAN KASIR</div>
                    <div>{doc.no_transaksi} • {doc.tanggal}</div>
                </div>
                <div className="border-b border-dashed border-black py-1.5">
                    <div>Pelanggan: {doc.customer?.nama}</div>
                    <div>Gudang: {doc.warehouse?.kode}</div>
                </div>
                <div className="space-y-1 border-b border-dashed border-black py-2">
                    {(doc.items || []).map((l) => (
                        <div key={l.id}>
                            <div className="font-semibold">{l.item?.nama}</div>
                            <div className="flex justify-between">
                                <span>{num(l.qty)} {l.unit?.kode} x {rp(l.harga)}</span>
                                <span>{rp(l.subtotal)}</span>
                            </div>
                        </div>
                    ))}
                </div>
                <div className="space-y-0.5 py-2">
                    <div className="flex justify-between"><span>Subtotal</span><span>{rp(doc.subtotal)}</span></div>
                    {Number(doc.potongan || 0) > 0 && <div className="flex justify-between"><span>Potongan</span><span>-{rp(doc.potongan)}</span></div>}
                    {Number(doc.pajak_nominal || 0) > 0 && <div className="flex justify-between"><span>Pajak</span><span>{rp(doc.pajak_nominal)}</span></div>}
                    <div className="flex justify-between text-[12px] font-bold"><span>TOTAL</span><span>Rp {rp(doc.total)}</span></div>
                    <div className="flex justify-between"><span>Bayar ({doc.cara_bayar})</span><span>{rp(doc.bayar)}</span></div>
                    <div className="flex justify-between font-semibold"><span>Kembali</span><span>{rp(doc.kembalian)}</span></div>
                    {Number(doc.point_earned || 0) > 0 && <div className="flex justify-between"><span>Point Didapat</span><span>+{num(doc.point_earned)}</span></div>}
                </div>
                <div className="mt-3 flex justify-center gap-2 print:hidden">
                    <button type="button" onClick={() => window.print()} className="border border-gray-400 bg-gray-100 px-3 py-1 font-sans">Cetak Struk</button>
                    <button type="button" onClick={() => router.visit('/penjualan/kasir/terminal')} className="border border-blue-600 bg-blue-600 px-3 py-1 font-sans text-white">Transaksi Baru</button>
                </div>
            </div>
        </div>
    );
}
