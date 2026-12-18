import React from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Pilihan Tema';
const SWATCH = { classic_blue: ['#e1ebf5', '#2f6db5', '#ffffff'], silver: ['#e5e7eb', '#9ca3af', '#f9fafb'], dark: ['#1f2937', '#374151', '#111827'], caramel: ['#f3e2c7', '#b8742f', '#fff8ec'], money_twins: ['#dff1dc', '#4c9a3f', '#f4fff2'], lilian: ['#eadcf3', '#8a55b3', '#fbf5ff'], asphalt_world: ['#9aa3ad', '#4b5563', '#d1d5db'], imaginary: ['#d8f0f0', '#1f8a8a', '#f0ffff'], black: ['#1f1f1f', '#3a3a3a', '#0d0d0d'], office2007_silver: ['#e6e9ee', '#a5adb9', '#fafbfc'], office2007_green: ['#e0efd8', '#5c9e3f', '#f6fff1'], office2007_pink: ['#f7dde8', '#c25b86', '#fff5f9'], office2010_silver: ['#e5e7eb', '#9ca3af', '#f9fafb'], office2010_black: ['#2b2b2b', '#4a4a4a', '#161616'], office2010_blue: ['#dbe6f4', '#3b6aa8', '#ffffff'] };

/** Pilihan Tema (Pengaturan/22): Classic Blue, Silver, Dark/Pro, per user atau bawaan sistem. */
export default function Tema({ themes, userTheme, systemTheme, canSystem }) {
    const { flash = {} } = usePage().props;
    const effective = userTheme || systemTheme;
    const opts = { preserveScroll: true };

    return (
        <RibbonLayout title="Pilihan Tema - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <div className="w-[640px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.pengaturan} alt="" className="h-4 w-4 object-contain" /><span>Pilihan Tema</span></div>
                    <div className="space-y-3 p-4">
                        {flash.success && <div className="border border-[#86efac] bg-[#f0fdf4] px-2 py-1 text-[#166534]">{flash.success}</div>}
                        <p>Tema berlaku untuk ribbon dan workspace. Tema pribadi hanya untuk akun Anda; bila kosong, memakai tema bawaan sistem.</p>
                        <div className="grid max-h-[420px] grid-cols-3 gap-3 overflow-auto">
                            {Object.entries(themes).map(([k, label]) => (
                                <div key={k} className={`border-2 bg-white p-2 ${effective === k ? 'border-[#f59e0b]' : 'border-[#b6c4d4]'}`}>
                                    <div className="mb-2 flex h-[54px] overflow-hidden border border-[#94a3b8]">{(SWATCH[k] || SWATCH.classic_blue).map((c) => <div key={c} className="flex-1" style={{ background: c }} />)}</div>
                                    <div className="mb-2 text-center font-semibold">{label}</div>
                                    <button type="button" onClick={() => router.post('/pengaturan/tema', { theme: k }, opts)} className="win-btn mb-1 h-[24px] w-full rounded-[2px]">{userTheme === k ? '✔ Tema Saya' : 'Pakai untuk Saya'}</button>
                                    {canSystem && <button type="button" onClick={() => router.post('/pengaturan/tema/sistem', { theme: k }, opts)} className="win-btn h-[24px] w-full rounded-[2px]">{systemTheme === k ? '✔ Bawaan Sistem' : 'Jadikan Bawaan'}</button>}
                                </div>
                            ))}
                        </div>
                        <div className="flex items-center justify-between">
                            <button type="button" disabled={!userTheme} onClick={() => router.post('/pengaturan/tema', { theme: null }, opts)} className="win-btn h-[26px] rounded-[2px] px-3">Ikuti Tema Sistem</button>
                            <button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button>
                        </div>
                    </div>
                </div>
            </div>
        </RibbonLayout>
    );
}
