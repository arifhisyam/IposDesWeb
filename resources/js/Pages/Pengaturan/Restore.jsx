import React from 'react';
import { Head, useForm } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Restore Database';

/** Restore Database (Pengaturan/30-31): menimpa data. Wajib ketik RESTORE + centang peringatan. */
export default function Restore({ info }) {
    const form = useForm({ file: null, confirm: '', acknowledge: false });
    const ok = form.data.file && form.data.confirm === 'RESTORE' && form.data.acknowledge;
    const submit = (e) => { e.preventDefault(); if (ok) { form.post('/pengaturan/restore', { forceFormData: true }); } };

    return (
        <RibbonLayout title="Restore Database - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <form onSubmit={submit} className="w-[560px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.databaseSmall} alt="" className="h-4 w-4 object-contain" /><span>Restore Database</span></div>
                    <div className="space-y-3 p-3">
                        <div className="border border-[#fca5a5] bg-[#fef2f2] p-3 text-[#991b1b]">
                            <div className="font-bold">PERINGATAN</div>
                            <p>Restore akan <b>menimpa seluruh data</b> pada database yang sedang digunakan. Tutup semua modul / form yang sedang aktif sebelum melakukan Restore. Salinan database saat ini dibuat otomatis sebelum ditimpa. Setelah selesai Anda harus login kembali.</p>
                        </div>
                        <div className="space-y-2 border border-[#b6c4d4] bg-white p-3">
                            <div className="flex items-center gap-2"><label className="w-[130px] text-right">File Backup :</label><input type="file" accept=".sql,.sqlite,.db" onChange={(e) => form.setData('file', e.target.files?.[0] || null)} /></div>
                            {form.errors.file && <div className="pl-[138px] text-[11px] text-[#b91c1c]">{form.errors.file}</div>}
                            <p className="pl-[138px] text-[11px] text-[#475569]">Format: .sql hasil Backup iPos Web{info.sqlite ? ', atau file .sqlite' : ''}.</p>
                            <div className="flex items-center gap-2"><label className="w-[130px] text-right">Ketik RESTORE :</label><input className="h-[22px] w-[140px] border border-[#8e9bab] px-1" value={form.data.confirm} onChange={(e) => form.setData('confirm', e.target.value)} /></div>
                            {form.errors.confirm && <div className="pl-[138px] text-[11px] text-[#b91c1c]">{form.errors.confirm}</div>}
                            <label className="flex items-center gap-2 pl-[138px]"><input type="checkbox" checked={form.data.acknowledge} onChange={(e) => form.setData('acknowledge', e.target.checked)} />Saya mengerti data saat ini akan ditimpa.</label>
                            {form.errors.acknowledge && <div className="pl-[138px] text-[11px] text-[#b91c1c]">{form.errors.acknowledge}</div>}
                        </div>
                        <div className="flex justify-end gap-2">
                            <button type="submit" disabled={!ok || form.processing} className="win-btn h-[28px] rounded-[2px] px-4">Restore</button>
                            <button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button>
                        </div>
                    </div>
                </form>
            </div>
        </RibbonLayout>
    );
}
