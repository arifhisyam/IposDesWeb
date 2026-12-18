import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Pengaturan Database';
const AKSI = [
    ['vacuum', 'Vacuum Standard', 'Memadatkan database untuk memperkecil ukuran file.'],
    ['vacuum_full', 'Vacuum Full', 'Memadatkan seluruh database. Lakukan saat tidak ada aktivitas.'],
    ['reindex', 'Re Index', 'Membangun ulang seluruh index database.'],
    ['patch', 'Patch Database', 'Menjalankan pembaruan struktur database yang belum terpasang.'],
];

/** Pengaturan Database (Pengaturan DB): manajemen database aktif, vacuum, re index dan patch. */
export default function PengaturanDatabase({ info }) {
    const { flash = {}, errors = {} } = usePage().props;
    const [konfirmasi, setKonfirmasi] = useState(null);
    const [busy, setBusy] = useState(false);
    const jalankan = () => router.post('/pengaturan/database', { aksi: konfirmasi }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setKonfirmasi(null); } });
    const aksi = AKSI.find((a) => a[0] === konfirmasi);

    return (
        <RibbonLayout title="Pengaturan Database - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <div className="w-[520px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.databaseSmall} alt="" className="h-4 w-4 object-contain" /><span>Pengaturan Database</span></div>
                    <div className="space-y-3 p-3">
                        {flash.success && <div className="border border-[#86efac] bg-[#f0fdf4] px-2 py-1 text-[#166534]">{flash.success}</div>}
                        {errors.aksi && <div className="border border-[#fca5a5] bg-[#fef2f2] px-2 py-1 text-[#b91c1c]">{errors.aksi}</div>}
                        <fieldset className="border border-[#b6c4d4] p-3">
                            <legend className="px-1">Manajemen Database</legend>
                            <div className="mb-2 flex items-center gap-2"><label className="w-[70px] text-right">Server :</label><div className="h-[22px] flex-1 border border-[#b6c4d4] bg-[#eef1f5] px-1.5 leading-[20px]">{info.server}</div></div>
                            <div className="flex gap-3">
                                <label className="w-[70px] pt-1 text-right">Database :</label>
                                <div className="h-[170px] flex-1 border border-[#8e9bab] bg-white"><div className="bg-[#cfe3fb] px-1.5 py-0.5">{info.database}</div></div>
                                <div className="flex flex-col gap-2">
                                    <button type="button" onClick={() => router.visit('/database-connection')} className="win-btn h-[26px] w-[130px] rounded-[2px]">Buat Database Baru</button>
                                    <button type="button" onClick={() => router.visit('/database-connection')} className="win-btn h-[26px] w-[130px] rounded-[2px]">Hapus Database</button>
                                    {AKSI.map(([k, l]) => <button key={k} type="button" disabled={busy} onClick={() => setKonfirmasi(k)} className="win-btn h-[26px] w-[130px] rounded-[2px]">{l}</button>)}
                                </div>
                            </div>
                        </fieldset>
                        <div className="flex justify-end"><button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button></div>
                    </div>
                </div>
            </div>
            <DesktopConfirm open={Boolean(konfirmasi)} message={aksi ? `${aksi[1]}: ${aksi[2]} Lanjutkan?` : ''} onYes={jalankan} onNo={() => setKonfirmasi(null)} />
        </RibbonLayout>
    );
}
