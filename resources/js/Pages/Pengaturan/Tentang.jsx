import React from 'react';
import { Head } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Tentang Sistem';

/** Informasi / Tentang Sistem (Pengaturan/23). */
export default function Tentang({ info }) {
    return (
        <RibbonLayout title="Tentang Sistem - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4">
                <div className="w-[640px] max-w-full overflow-hidden border border-[#6b7280] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2 text-[12px]"><img src={BITMAPS.info} alt="" className="h-4 w-4 object-contain" /><span>Tentang Sistem</span></div>
                    <div className="bg-gradient-to-br from-[#06b6d4] to-[#0369a1] p-6 text-white">
                        <div className="text-[30px] font-extrabold leading-none tracking-tight">PROGRAM TOKO</div>
                        <div className="mt-1 text-[12px] font-bold text-[#fde047]">{String(info.edisi).toUpperCase()}</div>
                        <div className="mt-4 text-[14px]">{info.produk}</div>
                        <p className="mt-1 max-w-[420px] text-[12px] leading-snug">Program ini dibuat oleh {info.pembuat}. Dilarang keras menggandakan melalui cara apapun tanpa izin dari {info.pembuat}.</p>
                        <div className="mt-6 text-[16px] font-bold">Versi Program : {info.versi}, Build : {info.build}</div>
                        <div className="mt-2 text-[11px] opacity-90">Laravel {info.laravel} · PHP {info.php} · Database {info.database}</div>
                    </div>
                    <div className="flex justify-end bg-[#f0f0f0] p-2"><button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px] text-[12px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button></div>
                </div>
            </div>
        </RibbonLayout>
    );
}
