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
            <div className="mb-2 flex items-start justify-between">
                <div className="flex items-start gap-2">
                    {company?.logo && <img src={company.logo} alt="" className="h-[72px] w-[72px] object-contain" />}
                    <div className="leading-[1.45]">
                        <div className="text-[16px] font-bold uppercase">{report.title}{variantLabel && variantLabel !== report.title ? ` - ${variantLabel}` : ''}</div>
                        <div className="text-[13px] font-bold uppercase">{company?.nama}</div>
                        {company?.alamat && <div>{company.alamat}</div>}
                        {company?.telepon && <div>{company.telepon}</div>}
                        {company?.fax && <div>{company.fax}</div>}
                    </div>
                </div>
                {periode && <div className="ml-auto mr-6 text-[12px] uppercase">{periode}</div>}
                <button type="button" onClick={() => window.print()} className="border border-gray-400 px-3 py-1 print:hidden">Cetak</button>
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
