import React, { useRef, useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Data Perusahaan';
const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';

/** Data Perusahaan (Pengaturan/03): dipakai pada kop laporan, faktur, dan struk. */
export default function DataPerusahaan({ company }) {
    const { flash = {} } = usePage().props;
    const fileRef = useRef(null);
    const [preview, setPreview] = useState(company.logo);
    const form = useForm({
        nama: company.nama || '', alamat1: company.alamat1 || '', alamat2: company.alamat2 || '', telepon: company.telepon || '',
        fax: company.fax || '', npwp: company.npwp || '', nitku: company.nitku || '', tanggal_pkp: company.tanggal_pkp || '',
        logo: null, hapus_logo: false,
    });

    const pick = (e) => {
        const file = e.target.files?.[0];
        if (!file) { return; }
        form.setData((d) => ({ ...d, logo: file, hapus_logo: false }));
        setPreview(URL.createObjectURL(file));
    };
    const clearLogo = () => {
        form.setData((d) => ({ ...d, logo: null, hapus_logo: true }));
        setPreview(null);
        if (fileRef.current) { fileRef.current.value = ''; }
    };
    const submit = (e) => {
        e.preventDefault();
        form.post('/pengaturan/perusahaan', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData((d) => ({ ...d, logo: null, hapus_logo: false })) });
    };

    const field = (name, label, wide) => (
        <div>
            <div className="flex items-center gap-2">
                <label className="w-[120px] text-right">{label} :</label>
                <input className={`${box} ${wide ? 'flex-1' : 'w-[270px]'}`} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} />
            </div>
            {form.errors[name] && <div className="pl-[128px] text-[11px] text-[#b91c1c]">{form.errors[name]}</div>}
        </div>
    );

    return (
        <RibbonLayout title="Data Perusahaan - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <form onSubmit={submit} className="w-[620px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.home} alt="" className="h-4 w-4 object-contain" /><span>Data Perusahaan</span></div>
                    <div className="space-y-2 p-4">
                        {flash.success && <div className="border border-[#86efac] bg-[#f0fdf4] px-2 py-1 text-[#166534]">{flash.success}</div>}
                        {field('nama', 'Nama Perusahaan')}
                        {field('alamat1', 'Alamat', true)}
                        <div className="flex items-center gap-2"><span className="w-[120px]" /><input className={`${box} flex-1`} value={form.data.alamat2} onChange={(e) => form.setData('alamat2', e.target.value)} /></div>
                        {field('telepon', 'Telepon')}
                        {field('fax', 'Fax')}
                        {field('npwp', 'NPWP')}
                        {field('nitku', 'NITKU')}
                        {field('tanggal_pkp', 'Tanggal PKP')}
                        <div className="flex items-start gap-2">
                            <label className="w-[120px] pt-1 text-right">Logo :</label>
                            <div className="flex h-[124px] w-[124px] items-center justify-center border border-[#9ca3af] bg-white">
                                {preview ? <img src={preview} alt="Logo" className="max-h-full max-w-full object-contain" /> : <span className="text-[11px] text-[#94a3b8]">Tanpa logo</span>}
                            </div>
                            <div className="flex flex-col gap-2">
                                <input ref={fileRef} type="file" accept="image/png,image/jpeg,image/gif,image/webp" onChange={pick} className="hidden" />
                                <button type="button" onClick={() => fileRef.current?.click()} className="win-btn h-[26px] rounded-[2px] px-3">Browse...</button>
                                <button type="button" onClick={clearLogo} className="win-btn h-[26px] rounded-[2px] px-3">Bersihkan</button>
                                <span className="text-[10.5px] text-[#64748b]">PNG/JPG/GIF/WEBP, maks. 1 MB</span>
                            </div>
                        </div>
                        {form.errors.logo && <div className="pl-[128px] text-[11px] text-[#b91c1c]">{form.errors.logo}</div>}
                        <p className="text-[11px] text-[#dc2626]">NITKU = Nomor Identitas Tempat Kegiatan Usaha</p>
                        <div className="flex justify-end gap-2">
                            <button type="submit" disabled={form.processing} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.simpan} alt="" className="h-4 w-4" />Simpan</button>
                            <button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button>
                        </div>
                    </div>
                </form>
            </div>
        </RibbonLayout>
    );
}
