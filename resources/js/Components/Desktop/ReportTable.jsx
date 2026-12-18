import React from 'react';

const nf = (d) => (v) => Number(v || 0).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
const FORMAT = {
    money: nf(2),
    qty: (v) => Number(v || 0).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }),
    int: nf(0),
    pct: (v) => `${Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 })}%`,
    date: (v) => {
        const m = String(v ?? '').match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? `${m[3]}/${m[2]}/${m[1]}` : v ?? '';
    },
    text: (v) => v ?? '',
};
const NUMERIC = ['money', 'qty', 'int', 'pct'];

export const fmtCell = (col, v) => (FORMAT[col.type] || FORMAT.text)(v);

/**
 * Tabel hasil laporan: seksi (judul grup), baris, subtotal, dan grand total.
 * Dipakai oleh preview layar dan halaman cetak (printMode memakai garis tipis tanpa warna latar).
 */
export default function ReportTable({ columns = [], sections = [], grand = null, printMode = false }) {
    const align = (c) => (NUMERIC.includes(c.type) ? 'text-right tabular-nums' : c.type === 'date' ? 'text-center' : 'text-left');
    const td = printMode ? 'border-0 px-1.5 py-0.5' : 'border border-[#d7dee8] px-2 py-0.5';
    const head = printMode ? 'border-0 border-y-2 border-double border-black px-1.5 py-1 font-semibold' : 'win-table-header border border-[#cbd5e1] px-2 py-1 font-normal';
    const empty = sections.length === 0;

    return (
        <table className={`w-full border-collapse ${printMode ? 'border-b-2 border-black text-[11px]' : 'text-[11.5px]'}`}>
            <thead className={printMode ? '' : 'sticky top-0 z-10'}>
                <tr>
                    {columns.map((c) => (
                        <th key={c.key} className={`${head} whitespace-nowrap ${NUMERIC.includes(c.type) ? 'text-right' : 'text-left'}`}>{c.label}</th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {empty && (
                    <tr><td colSpan={columns.length || 1} className="px-3 py-8 text-center text-[#64748b]">Tidak ada data pada filter ini.</td></tr>
                )}
                {sections.map((s, si) => (
                    <React.Fragment key={si}>
                        {s.title !== null && s.title !== '' && (
                            <tr><td colSpan={columns.length} className={`${td} bg-[#e8f0fa] font-semibold ${printMode ? '!bg-gray-50' : ''}`}>{s.title}</td></tr>
                        )}
                        {s.rows.map((r, ri) => (
                            <tr key={ri} className={printMode ? '' : 'odd:bg-white even:bg-[#f7f9fc] hover:bg-[#fff8dc]'}>
                                {columns.map((c) => <td key={c.key} className={`${td} ${align(c)}`}>{fmtCell(c, r[c.key])}</td>)}
                            </tr>
                        ))}
                        {s.subtotal && s.title !== null && (
                            <tr className="font-semibold">
                                {columns.map((c, ci) => (
                                    <td key={c.key} className={`${td} ${align(c)} bg-[#f1f5f9] ${printMode ? '!bg-white' : ''}`}>
                                        {ci === 0 ? 'Subtotal' : c.key in s.subtotal ? fmtCell(c, s.subtotal[c.key]) : ''}
                                    </td>
                                ))}
                            </tr>
                        )}
                    </React.Fragment>
                ))}
                {grand && !empty && (
                    <tr className="font-bold">
                        {columns.map((c, ci) => (
                            <td key={c.key} className={`${td} ${align(c)} bg-[#dbe7f5] ${printMode ? '!bg-gray-100' : ''}`}>
                                {ci === 0 ? 'Grand Total' : c.key in grand ? fmtCell(c, grand[c.key]) : ''}
                            </td>
                        ))}
                    </tr>
                )}
            </tbody>
        </table>
    );
}
