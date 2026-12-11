import React, { useEffect } from 'react';
import { Head } from '@inertiajs/react';
import ReportTable, { fmtCell } from '@/Components/Desktop/ReportTable';
import ReportChart from '@/Components/Desktop/ReportChart';

/**
 * Cetak laporan: kop perusahaan, judul, periode, tabel/grafik. Ribbon dan toolbar tidak dirender;
 * tombol Cetak disembunyikan saat print (varian print: Tailwind). Simpan sebagai PDF lewat dialog cetak browser.
 */
export default function Cetak({ report, variantLabel, filters, result, company, printedBy, printedAt }) {
    useEffect(() => {
        document.title = `${report.title} - ${variantLabel}`;
    }, [report.title, variantLabel]);

    const periode = filters.dari && filters.sampai
        ? `Periode : ${fmtCell({ type: 'date' }, filters.dari)} s/d ${fmtCell({ type: 'date' }, filters.sampai)}`
        : filters.bulan && filters.tahun ? `Periode : ${filters.bulan}/${filters.tahun}` : filters.tahun ? `Tahun : ${filters.tahun}` : null;

    return (
        <div className="mx-auto max-w-[1100px] bg-white p-6 text-[12px] text-black print:max-w-none print:p-0">
            <Head title={report.title} />
            <div className="mb-3 flex items-start justify-between border-b-2 border-black pb-2">
                <div className="flex items-start gap-3">
                    {company?.logo && <img src={company.logo} alt="" className="h-12 w-12 object-contain" />}
                    <div>
                        <div className="text-[15px] font-bold">{company?.nama}</div>
                        {company?.alamat && <div>{company.alamat}</div>}
                        {company?.telepon && <div>Telp. {company.telepon}</div>}
                    </div>
                </div>
                <button type="button" onClick={() => window.print()} className="border border-gray-400 px-3 py-1 print:hidden">Cetak</button>
            </div>
            <div className="mb-3 text-center">
                <div className="text-[14px] font-bold uppercase">{report.title}</div>
                <div>{variantLabel}</div>
                {periode && <div>{periode}</div>}
            </div>
            {result.chart && <div className="mb-3 break-inside-avoid"><ReportChart chart={result.chart} /></div>}
            <ReportTable columns={result.columns} sections={result.sections} grand={result.grand} printMode />
            <div className="mt-3 flex justify-between text-[10px] text-gray-600">
                <span>Dicetak oleh {printedBy || '-'}</span>
                <span>{printedAt}</span>
            </div>
        </div>
    );
}
