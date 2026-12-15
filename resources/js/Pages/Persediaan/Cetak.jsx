import React, { useEffect } from 'react';
import { Head } from '@inertiajs/react';
import Letterhead from '@/Components/Desktop/Letterhead';

const fmt = (n) => Number(n || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Tampilan cetak sederhana satu dokumen persediaan (Item Masuk / Item Keluar). */
export default function Cetak({ title, warehouseLabel, document: doc }) {
    useEffect(() => {
        const t = setTimeout(() => window.print(), 400);

        return () => clearTimeout(t);
    }, []);

    const total = doc.lines.reduce((s, l) => s + l.total, 0);

    return (
        <div className="mx-auto max-w-[900px] bg-white p-6 text-[12px] text-black">
            <Head title={`${title} ${doc.no_transaksi}`} />
            <Letterhead />
            <h1 className="text-[18px] font-bold">{title}</h1>
            <div className="mt-3 grid grid-cols-2 gap-x-8 gap-y-1">
                <div>No Transaksi : <b>{doc.no_transaksi}</b></div>
                <div>Tanggal : {doc.tanggal}</div>
                <div>{warehouseLabel} : {doc.gudang}</div>
                <div>Kode Akun : {doc.akun || '-'}</div>
                <div className="col-span-2">Keterangan : {doc.keterangan || '-'}</div>
            </div>

            <table className="mt-4 w-full border-collapse">
                <thead>
                    <tr className="border-y border-black">
                        <th className="py-1 text-left">No</th>
                        <th className="text-left">Kode Item</th>
                        <th className="text-left">Keterangan</th>
                        <th className="text-right">Jumlah</th>
                        <th className="pl-3 text-left">Satuan</th>
                        <th className="text-right">Harga</th>
                        <th className="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    {doc.lines.map((l, i) => (
                        <React.Fragment key={i}>
                            <tr>
                                <td className="py-[2px]">{i + 1}</td>
                                <td>{l.kode}</td>
                                <td>{l.nama}</td>
                                <td className="text-right">{fmt(l.qty)}</td>
                                <td className="pl-3">{l.satuan}</td>
                                <td className="text-right">{fmt(l.harga)}</td>
                                <td className="text-right">{fmt(l.total)}</td>
                            </tr>
                            {l.serials.length > 0 && (
                                <tr>
                                    <td />
                                    <td colSpan={6} className="pb-1 text-[11px] text-gray-600">Serial : {l.serials.join(', ')}</td>
                                </tr>
                            )}
                        </React.Fragment>
                    ))}
                </tbody>
                <tfoot>
                    <tr className="border-t border-black">
                        <td colSpan={6} className="py-1 text-right font-bold">Total</td>
                        <td className="text-right font-bold">{fmt(total)}</td>
                    </tr>
                </tfoot>
            </table>

            <div className="mt-10 flex justify-between text-center">
                <div className="w-[160px]">Dibuat oleh<div className="mt-12 border-t border-black pt-1">{doc.user}</div></div>
                <div className="w-[160px]">Disetujui<div className="mt-12 border-t border-black pt-1">&nbsp;</div></div>
            </div>
        </div>
    );
}
