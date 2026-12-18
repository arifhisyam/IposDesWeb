import React, { useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import ReportTable from '@/Components/Desktop/ReportTable';
import ReportChart from '@/Components/Desktop/ReportChart';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const inp = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] focus:border-[#3b82f6] focus:outline-none';

/** Parameter request dari filter (boolean => 1/0, kosong dilewati, array tetap array). */
export function toParams(filters, variant, extra = {}) {
    const o = {};
    Object.entries(filters).forEach(([k, val]) => {
        if (Array.isArray(val)) {
            o[k] = val;
        } else if (typeof val === 'boolean') {
            o[k] = val ? 1 : 0;
        } else if (val !== '' && val !== null && val !== undefined) {
            o[k] = val;
        }
    });
    return { ...o, jenis_laporan: variant, ...extra };
}

/** Query string untuk link Cetak / CSV (array => name[]=v). */
export function buildQuery(filters, variant, extra = {}) {
    const p = new URLSearchParams();
    Object.entries(toParams(filters, variant, extra)).forEach(([k, val]) => {
        if (Array.isArray(val)) {
            val.forEach((x) => p.append(`${k}[]`, x));
        } else {
            p.set(k, val);
        }
    });
    return p.toString();
}

/** Satu baris filter: label + kontrol; field berikutnya bertanda hidden_label menjadi pasangan "s/d". */
function Control({ field, value, onChange, options }) {
    const opts = field.options || options[field.source] || [];
    switch (field.type) {
        case 'select':
            return (
                <select value={value ?? ''} onChange={(e) => onChange(e.target.value)} className={`${inp} w-[190px]`}>
                    {field.blank !== undefined && <option value="">{field.blank}</option>}
                    {opts.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                </select>
            );
        case 'info':
            return <p className="max-w-[330px] text-[11px] leading-snug">{field.text}</p>;
        case 'date':
            return <input type="date" value={value ?? ''} onChange={(e) => onChange(e.target.value)} className={`${inp} w-[130px]`} />;
        case 'number':
            return <input type="number" min="0" value={value ?? ''} onChange={(e) => onChange(e.target.value)} className={`${inp} w-[80px]`} />;
        case 'check':
            return (
                <label className="flex items-center gap-1.5">
                    <input type="checkbox" checked={!!value} onChange={(e) => onChange(e.target.checked)} />
                    {(field.text || field.label) && <span>{field.text || field.label}</span>}
                </label>
            );
        case 'checks':
            return (
                <div className="max-h-[150px] min-w-[190px] overflow-auto border border-[#8e9bab] bg-white px-1.5 py-1">
                    {opts.map(([v, l]) => (
                        <label key={v} className="flex items-center gap-1.5 py-px">
                            <input type="checkbox" checked={(value || []).map(String).includes(String(v))}
                                onChange={(e) => onChange(e.target.checked ? [...(value || []), String(v)] : (value || []).filter((x) => String(x) !== String(v)))} />
                            <span>{l}</span>
                        </label>
                    ))}
                    {opts.length === 0 && <span className="text-[#64748b]">(tidak ada data)</span>}
                </div>
            );
        default:
            return <input value={value ?? ''} onChange={(e) => onChange(e.target.value)} className={`${inp} w-[190px]`} />;
    }
}

const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

/** Periode bulan + tahun (seperti iPos Laba Rugi): mengisi tanggal awal dan akhir bulan sekaligus. */
function BulanTahun({ value, to, setF, name }) {
    const d = new Date(`${value || new Date().toISOString().slice(0, 10)}T00:00:00`);
    const b = d.getMonth();
    const t = d.getFullYear();
    const pad = (n) => String(n).padStart(2, '0');
    const apply = (bb, tt) => setF((s) => ({ ...s, [name]: `${tt}-${pad(bb + 1)}-01`, [to]: `${tt}-${pad(bb + 1)}-${pad(new Date(tt, bb + 1, 0).getDate())}` }));
    return (
        <div>
            <div className="flex items-center gap-1">
                <select value={b} onChange={(e) => apply(Number(e.target.value), t)} className={`${inp} w-[110px]`}>{NAMA_BULAN.map((n, i) => <option key={n} value={i}>{n}</option>)}</select>
                <input type="number" value={t} onChange={(e) => apply(b, Number(e.target.value) || t)} className={`${inp} w-[64px]`} />
            </div>
            <div className="mt-1 text-[11px]">Periode Akuntansi : 01/01/{t} s/d 31/12/{t}</div>
        </div>
    );
}

/**
 * Halaman laporan generik (Laporan 01-25 dan seterusnya): panel filter di kiri, daftar "Jenis Laporan"
 * di tengah, tombol Cetak / Tutup di kanan, lalu preview tabel atau grafik di bawahnya.
 * Filter dikirim lewat query string supaya halaman bisa di-bookmark dan di-refresh.
 */
export default function Halaman({ report, filters, variant, options, result, can = {} }) {
    const [f, setF] = useState(filters);
    const [v, setV] = useState(variant);
    const set = (name) => (val) => setF((s) => ({ ...s, [name]: val }));

    const rows = useMemo(() => {
        const out = [];
        report.fields.forEach((fld, i) => {
            if (fld.hidden_label) {
                return;
            }
            const pair = report.fields[i + 1]?.hidden_label ? report.fields[i + 1] : null;
            out.push([fld, pair]);
        });
        return out;
    }, [report]);

    const tampilkan = () => router.get(`/laporan/${report.key}`, toParams(f, v, { tampil: 1 }), { preserveState: true, preserveScroll: true, replace: true });

    const cetak = () => window.open(`/laporan/${report.key}/cetak?${buildQuery(f, v)}`, '_blank');
    const csv = () => { window.location.href = `/laporan/${report.key}/csv?${buildQuery(f, v)}`; };

    return (
        <RibbonLayout title={`${report.title} - i P o s 4.0.9.0`} initialRibbon="laporan" activeWorkspaceTab={report.title}
            shortcutHints="[Enter] : Tampilkan, [CTRL+END] : Keluar">
            <Head title={report.title} />
            <div className="flex flex-1 flex-col gap-2 overflow-auto border border-[#b6c4d4] bg-[#e9edf2] p-3 text-[12px]">
                <div className="flex flex-wrap items-start gap-3">
                    <div className="min-w-[420px] border border-[#c4d0de] bg-[#eef1f5] p-3" onKeyDown={(e) => { if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') { tampilkan(); } }}>
                        <div className="grid grid-cols-[110px_auto] items-start gap-x-2 gap-y-1.5">
                            {rows.map(([fld, pair]) => (
                                <React.Fragment key={fld.name}>
                                    <label className="pt-[3px] text-right">{fld.type === 'check' || fld.type === 'info' ? '' : `${fld.label} :`}</label>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {fld.type === 'bulan' ? <BulanTahun value={f[fld.name]} to={fld.to} setF={setF} name={fld.name} /> : <Control field={fld} value={f[fld.name]} onChange={set(fld.name)} options={options} />}
                                        {fld.suffix && <span>{fld.suffix}</span>}
                                        {fld.note === 'periode_akuntansi' && <span className="w-full text-[11px]">Periode Akuntansi : 01/01/{(f[fld.name] || '').slice(0, 4) || new Date().getFullYear()} s/d 31/12/{(f[fld.name] || '').slice(0, 4) || new Date().getFullYear()}</span>}
                                        {pair && pair.type !== 'hidden' && <><span>s/d</span><Control field={pair} value={f[pair.name]} onChange={set(pair.name)} options={options} /></>}
                                    </div>
                                </React.Fragment>
                            ))}
                        </div>
                    </div>

                    <div>
                        <div className="mb-0.5">Jenis Laporan :</div>
                        <div className="min-h-[200px] w-[300px] border border-[#8e9bab] bg-white">
                            {Object.entries(report.variants).map(([k, label]) => (
                                <label key={k} className={`flex cursor-pointer items-center gap-2 px-2 py-1.5 ${v === k ? 'bg-[#dbe9f9]' : 'hover:bg-[#f1f5f9]'}`}>
                                    <input type="radio" name="jenis_laporan" checked={v === k} onChange={() => setV(k)} />
                                    <img src={BITMAPS.laporan} alt="" className="h-4 w-4" />
                                    <span>{label}</span>
                                </label>
                            ))}
                        </div>
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <button type="button" onClick={tampilkan} className="win-btn flex h-[28px] w-[110px] items-center gap-2 rounded-[2px] px-3">
                            <img src={BITMAPS.proses} alt="" className="h-4 w-4" /><span>Tampilkan</span>
                        </button>
                        <button type="button" onClick={cetak} disabled={!can.print} className="win-btn flex h-[28px] w-[110px] items-center gap-2 rounded-[2px] px-3">
                            <img src={BITMAPS.cetak} alt="" className="h-4 w-4" /><span>Cetak</span>
                        </button>
                        <button type="button" onClick={csv} disabled={!can.print} className="win-btn flex h-[28px] w-[110px] items-center gap-2 rounded-[2px] px-3">
                            <img src={BITMAPS.excel} alt="" className="h-4 w-4" /><span>Ekspor CSV</span>
                        </button>
                        <button type="button" onClick={() => closeWorkspaceTab(report.title)} className="win-btn mt-6 flex h-[28px] w-[110px] items-center gap-2 rounded-[2px] px-3">
                            <img src={BITMAPS.tutup} alt="" className="h-4 w-4" /><span>Tutup</span>
                        </button>
                    </div>
                </div>

                {result && (
                    <div className="flex flex-1 flex-col gap-2">
                        <div className="text-[12px] font-semibold">{report.variants[variant]} <span className="font-normal text-[#64748b]">({result.row_count} baris)</span></div>
                        {result.chart && <ReportChart chart={result.chart} />}
                        <div className="overflow-auto border border-[#b6c4d4] bg-white">
                            <ReportTable columns={result.columns} sections={result.sections} grand={result.grand} />
                        </div>
                    </div>
                )}
                {!result && <p className="text-[#64748b]">Pilih filter dan jenis laporan, lalu klik <b>Tampilkan</b>.</p>}
            </div>
        </RibbonLayout>
    );
}
