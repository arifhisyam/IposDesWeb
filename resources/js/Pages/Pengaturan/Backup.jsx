import React from 'react';
import { Head } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Backup Database';

/** Backup Database (Pengaturan/29): unduh .sql (semua driver) atau salinan file .sqlite. */
export default function Backup({ info, stamp }) {
    const go = (format) => { window.location.href = `/pengaturan/backup/unduh?format=${format}`; };

    return (
        <RibbonLayout title="Backup Database - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <div className="w-[520px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.databaseSmall} alt="" className="h-4 w-4 object-contain" /><span>Backup Database</span></div>
                    <div className="space-y-3 p-3">
                        <div className="border border-[#b6c4d4] bg-white p-3">
                            <div>Database aktif : <b>{info.database}</b> ({info.driver})</div>
                            <div>Tanggal : {stamp}</div>
                        </div>
                        <div className="space-y-2 border border-[#b6c4d4] bg-white p-3">
                            <div className="flex items-center justify-between"><span>Backup sebagai file <b>.sql</b> (data seluruh tabel)</span><button type="button" onClick={() => go('sql')} className="win-btn h-[26px] rounded-[2px] px-4">Backup .sql</button></div>
                            <div className="flex items-center justify-between"><span>Backup sebagai file <b>.sqlite</b> (salinan database)</span><button type="button" disabled={!info.sqlite} onClick={() => go('sqlite')} className="win-btn h-[26px] rounded-[2px] px-4">Backup .sqlite</button></div>
                            {!info.sqlite && <p className="text-[11px] text-[#475569]">Backup .sqlite hanya tersedia untuk database SQLite.</p>}
                        </div>
                        <p className="text-[11px] text-[#475569]">Simpan file backup di tempat yang aman, terpisah dari komputer ini.</p>
                        <div className="flex justify-end"><button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button></div>
                    </div>
                </div>
            </div>
        </RibbonLayout>
    );
}
