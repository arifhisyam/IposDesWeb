import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout from '../Components/Desktop/RibbonLayout';
import DesktopModal from '../Components/Desktop/DesktopModal';
import { BITMAPS } from '../Components/Desktop/AssetMap';

export default function MenuUtama({ trialInfo = {} }) {
    const { auth, activeConnection, flash } = usePage().props;
    const [showActivationModal, setShowActivationModal] = useState(false);

    const quickItems = [
        { key: 'daftar-item', label: 'Daftar Item', icon: BITMAPS.daftarItem },
        { key: 'beli', label: 'Pembelian', icon: BITMAPS.pembelian },
        { key: 'jual', label: 'Penjualan', icon: BITMAPS.penjualan },
        { key: 'proses-bulanan', label: 'Proses Rekap', icon: BITMAPS.rekapBulanan },
    ];

    return (
        <RibbonLayout
            activeWorkspaceTab="Menu Utama"
            statusText={
                flash?.success ||
                `Selamat Datang di Program Toko iPos Web 4.0 • Login sebagai ${auth?.user?.username || 'ADMIN'}`
            }
        >
            <Head title="Menu Utama" />

            {/* Clean green wallpaper without center shadow overlay */}
            <div
                className="relative flex flex-1 flex-col items-center justify-between overflow-hidden bg-cover bg-center bg-no-repeat"
                style={{
                    backgroundImage: `url('${BITMAPS.bgMain}')`,
                    backgroundColor: '#679f28',
                }}
            >
                {/* Top Trial Notice & Aktivasi Button */}
                <div className="relative flex w-full items-start justify-center px-4 pt-3">
                    <p className="text-center text-[13px] font-bold text-[#6b0f1a] drop-shadow-[0_1px_0_rgba(255,255,255,0.45)]">
                        Program sudah dibuka sebanyak {trialInfo.opened_count ?? 5} kali dari {trialInfo.max_trial ?? 99}{' '}
                        batas Trial Program.
                    </p>
                    <button
                        type="button"
                        onClick={() => setShowActivationModal(true)}
                        className="win-btn absolute right-3 top-2.5 flex items-center gap-2 rounded-[2px] px-4 py-1.5 text-[12px] font-medium text-[#1e293b] shadow"
                    >
                        <img src={BITMAPS.checkLarge} alt="Aktivasi" className="h-5 w-5 object-contain" />
                        <span>Aktivasi</span>
                    </button>
                </div>

                {/* Bottom Quick Flow Cards */}
                <div className="mb-8 flex flex-wrap items-center justify-center gap-2 px-4">
                    {quickItems.map((item, idx) => (
                        <React.Fragment key={item.key}>
                            <button
                                type="button"
                                onClick={() => router.visit(`/modul/${item.key}`)}
                                className="flex h-[74px] w-[108px] flex-col items-center justify-center gap-1.5 rounded-[2px] border border-[#cbd5e1] bg-[#f4f6f8] px-2 py-2 shadow-[0_2px_6px_rgba(0,0,0,0.2)] transition hover:bg-white"
                            >
                                <img src={item.icon} alt={item.label} className="h-9 w-9 object-contain" />
                                <span className="text-[11.5px] text-[#1e293b]">{item.label}</span>
                            </button>
                            {idx < quickItems.length - 1 && (
                                <img src={BITMAPS.arrowRight} alt="→" className="h-9 w-12 object-contain" />
                            )}
                        </React.Fragment>
                    ))}
                </div>
            </div>

            <DesktopModal
                open={showActivationModal}
                onClose={() => setShowActivationModal(false)}
                title="Status Aktivasi & Sistem"
                icon={BITMAPS.checkLarge}
                widthClass="w-[400px]"
            >
                <div className="space-y-3 p-4 text-[12px]">
                    <div className="rounded-[2px] border border-[#cbd5e1] bg-white p-3">
                        <div>
                            <strong>User:</strong> {auth?.user?.username} ({auth?.user?.name})
                        </div>
                        <div>
                            <strong>Grup Akses:</strong> {auth?.user?.user_group?.name || '-'}
                        </div>
                        <div>
                            <strong>Database Aktif:</strong> {activeConnection?.name} ({activeConnection?.driver})
                        </div>
                    </div>
                    <div className="flex justify-end">
                        <button
                            type="button"
                            onClick={() => setShowActivationModal(false)}
                            className="win-btn h-[26px] rounded-[2px] px-4"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </DesktopModal>
        </RibbonLayout>
    );
}
