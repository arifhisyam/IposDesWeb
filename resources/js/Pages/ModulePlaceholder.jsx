import React from 'react';
import { Head, Link } from '@inertiajs/react';
import RibbonLayout from '../Components/Desktop/RibbonLayout';
import { BITMAPS } from '../Components/Desktop/AssetMap';

export default function ModulePlaceholder({ slug, moduleMeta = {}, hasAccess = true }) {
    return (
        <RibbonLayout
            activeWorkspaceTab={moduleMeta.title || slug}
            statusText={`Modul: ${moduleMeta.module || '-'} > ${moduleMeta.title || slug}`}
        >
            <Head title={moduleMeta.title || slug} />

            <div className="flex flex-1 items-center justify-center bg-[#f0f0f0] p-6">
                <div className="w-[480px] max-w-full rounded-[3px] border border-[#b6c4d4] bg-white p-5 shadow-sm">
                    <div className="flex items-start gap-3">
                        <img src={BITMAPS.info} alt="" className="h-8 w-8 shrink-0 object-contain" />
                        <div className="space-y-2">
                            <div className="text-[11px] uppercase tracking-wider text-[#64748b]">
                                {moduleMeta.module} • Terjadwal di {moduleMeta.phase}
                            </div>
                            <h1 className="text-[16px] font-semibold text-[#1e293b]">{moduleMeta.title}</h1>
                            <p className="text-[12px] leading-relaxed text-[#475569]">
                                Halaman ini adalah placeholder navigasi Fase 1. Implementasi penuh tabel, form, dan
                                logika transaksi akan dibangun pada <strong>{moduleMeta.phase}</strong>.
                            </p>
                            <div className="pt-1">
                                <span
                                    className={`inline-block rounded-[2px] border px-2 py-0.5 text-[11px] ${
                                        hasAccess
                                            ? 'border-[#86efac] bg-[#f0fdf4] text-[#166534]'
                                            : 'border-[#fca5a5] bg-[#fef2f2] text-[#991b1b]'
                                    }`}
                                >
                                    Status Hak Akses Anda: {hasAccess ? 'Diizinkan (View)' : 'Tidak Memiliki Akses'}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div className="mt-5 flex justify-end border-t border-[#e2e8f0] pt-3">
                        <Link
                            href="/"
                            className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3 text-[12px] text-[#1e293b]"
                        >
                            <img src={BITMAPS.kembali} alt="" className="h-4 w-4 object-contain" />
                            <span>Kembali ke Menu Utama</span>
                        </Link>
                    </div>
                </div>
            </div>
        </RibbonLayout>
    );
}
