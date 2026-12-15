import React, { useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import DesktopModal from '../../Components/Desktop/DesktopModal';
import { BITMAPS } from '../../Components/Desktop/AssetMap';

export default function Login({ activeConnection = {}, trialInfo = {} }) {
    const { flash } = usePage().props;
    const [showModal, setShowModal] = useState(true);
    const [showActivationModal, setShowActivationModal] = useState(false);

    const { data, setData, post, processing, errors } = useForm({
        username: '',
        password: '',
    });

    const quickItems = [
        { label: 'Daftar Item', icon: BITMAPS.daftarItem },
        { label: 'Pembelian', icon: BITMAPS.pembelian },
        { label: 'Penjualan', icon: BITMAPS.penjualan },
        { label: 'Proses Rekap', icon: BITMAPS.rekapBulanan },
    ];

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/login');
    };

    return (
        <div className="flex h-screen w-screen flex-col overflow-hidden bg-[#f0f0f0] text-[12px] text-[#1f2937]">
            <Head title="Login" />

            {/* Top Shell Header */}
            <div className="flex flex-col border-b border-[#b6c4d4] bg-gradient-to-b from-[#f8fbff] to-[#e4edf7]">
                <div className="relative flex h-7 items-center px-1.5">
                    <div className="flex h-6 w-10 items-center justify-center rounded border border-[#c79a4b] bg-gradient-to-b from-[#ffe29a] via-[#f7b94c] to-[#e2931e] shadow-sm">
                        <img src={BITMAPS.appIcon} alt="iPos 4" className="h-4 w-4 object-contain" />
                    </div>
                    <div className="pointer-events-none absolute inset-0 flex items-center justify-center text-[12px] tracking-wide text-[#334155]">
                        Menu Utama - i P o s 4.0.9.0
                    </div>
                    <div className="ml-auto flex items-center gap-2 pr-1">
                        <Link
                            href="/database-connection"
                            className="win-btn flex h-5 items-center gap-1 rounded-[2px] px-2 text-[11px] text-[#1e293b]"
                            title="Ganti Koneksi Database"
                        >
                            <img src={BITMAPS.databaseSmall} alt="" className="h-3.5 w-3.5 object-contain" />
                            <span>Koneksi DB</span>
                        </Link>
                    </div>
                </div>

                <div className="flex items-end border-t border-[#d5e1ee] bg-[#edf3f9] px-1 pt-1">
                    <div className="rounded-t border border-b-0 border-[#b6c4d4] bg-white px-3 py-0.5 text-[11px] font-medium text-[#1e293b]">
                        Menu Utama
                    </div>
                </div>
            </div>

            {/* Main Canvas matching green Menu Utama wallpaper */}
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

                {/* Center Login Modal matching Login/Form Login.png (empty inputs, no DB row) */}
                <div className="flex flex-1 items-center justify-center px-4">
                    {showModal && (
                        <div className="w-[380px] max-w-full overflow-hidden rounded-[3px] border border-[#6b7280] bg-[#f0f0f0] shadow-[0_8px_28px_rgba(0,0,0,0.35)]">
                            <div className="win-titlebar flex h-7 items-center justify-between px-2">
                                <div className="flex items-center gap-1.5">
                                    <img src={BITMAPS.userSmall} alt="Login" className="h-4 w-4 object-contain" />
                                    <span className="text-[12px] text-[#1e293b]">Login</span>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setShowModal(false)}
                                    className="flex h-5 w-6 items-center justify-center rounded-[2px] text-[13px] font-semibold text-[#475569] hover:bg-[#e11d48] hover:text-white"
                                    title="Tutup"
                                >
                                    ×
                                </button>
                            </div>

                            <form onSubmit={handleSubmit} className="px-4 pb-3 pt-4">
                                {(flash?.success || errors.username || errors.password) && (
                                    <div
                                        className={`mb-3 rounded-[2px] border px-2.5 py-1.5 text-[11px] ${
                                            errors.username || errors.password
                                                ? 'border-[#fca5a5] bg-[#fef2f2] text-[#991b1b]'
                                                : 'border-[#86efac] bg-[#f0fdf4] text-[#166534]'
                                        }`}
                                    >
                                        {errors.username || errors.password || flash?.success}
                                    </div>
                                )}

                                <div className="flex items-center gap-3">
                                    <div className="flex w-[90px] shrink-0 items-center justify-center">
                                        <img
                                            src={BITMAPS.userLogin}
                                            alt="User Login"
                                            className="h-[86px] w-[86px] object-contain"
                                        />
                                    </div>

                                    <div className="flex flex-1 flex-col gap-2.5">
                                        <div className="flex items-center gap-2">
                                            <label htmlFor="username" className="w-[62px] text-right text-[12px]">
                                                User :
                                            </label>
                                            <input
                                                id="username"
                                                type="text"
                                                value={data.username}
                                                onChange={(e) => setData('username', e.target.value)}
                                                autoComplete="off"
                                                autoFocus
                                                className="win-input h-[24px] flex-1 px-2 text-[12px] text-[#111827]"
                                            />
                                        </div>

                                        <div className="flex items-center gap-2">
                                            <label htmlFor="password" className="w-[62px] text-right text-[12px]">
                                                Password :
                                            </label>
                                            <input
                                                id="password"
                                                type="password"
                                                value={data.password}
                                                onChange={(e) => setData('password', e.target.value)}
                                                autoComplete="off"
                                                className="win-input h-[24px] flex-1 px-2 text-[12px] text-[#111827]"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div className="mt-4 flex items-center justify-between">
                                    <span className="text-[11px] text-[#374151]">User : admin, Password : admin</span>
                                    <div className="flex items-center gap-2">
                                        <button
                                            type="submit"
                                            disabled={processing}
                                            className="win-btn flex h-[28px] min-w-[78px] items-center justify-center gap-1.5 rounded-[2px] px-2.5 text-[12px] text-[#1f2937]"
                                        >
                                            <img src={BITMAPS.check} alt="Masuk" className="h-4 w-4 object-contain" />
                                            <span>{processing ? 'Masuk...' : 'Masuk'}</span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setShowModal(false)}
                                            className="win-btn flex h-[28px] min-w-[78px] items-center justify-center gap-1.5 rounded-[2px] px-2.5 text-[12px] text-[#1f2937]"
                                        >
                                            <img src={BITMAPS.tutup} alt="Tutup" className="h-4 w-4 object-contain" />
                                            <span>Tutup</span>
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    )}
                </div>

                {/* Bottom Quick Flow Cards */}
                <div className="mb-8 flex items-center justify-center gap-2 px-4">
                    {quickItems.map((item, idx) => (
                        <React.Fragment key={item.label}>
                            <button
                                type="button"
                                onClick={() => setShowModal(true)}
                                title="Silakan login terlebih dahulu"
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

            <div className="flex h-6 items-center justify-between border-t border-[#c4ceda] bg-[#eef2f6] px-2.5 text-[11px] text-[#334155]">
                <span>Selamat Datang di Program Toko iPos Web 4.0</span>
                <span className="text-[#64748b]">
                    Database: {activeConnection.name || 'dbkasir'} ({activeConnection.host || '127.0.0.1'})
                </span>
            </div>

            <DesktopModal
                open={showActivationModal}
                onClose={() => setShowActivationModal(false)}
                title="Informasi Aktivasi Program"
                icon={BITMAPS.checkLarge}
                widthClass="w-[380px]"
            >
                <div className="space-y-3 p-4 text-[12px]">
                    <p>
                        Edisi <strong>iPos Web 4.0</strong> — mode pengembangan lokal. Pengaturan aktivasi &amp; data
                        perusahaan penuh akan tersedia di <strong>Fase 8A (Data Perusahaan)</strong>.
                    </p>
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
        </div>
    );
}
