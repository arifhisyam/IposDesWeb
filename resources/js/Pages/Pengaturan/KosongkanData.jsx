import React, { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Kosongkan Data';

/**
 * Kosongkan Data Transaksi (Pengaturan > Database).
 * Backup .sql wajib dibuat di server sebelum data transaksi dihapus; file bisa diunduh setelah selesai.
 */
export default function KosongkanData({ info, defaultFile, result }) {
    const { flash = {} } = usePage().props;
    const [confirming, setConfirming] = useState(false);
    const form = useForm({ nama_file: defaultFile, acknowledge: false });

    const ask = () => {
        if (!form.data.nama_file.trim()) {
            form.setError('nama_file', 'Tentukan nama file untuk backup database sebelum menghapus data.');
            return;
        }
        setConfirming(true);
    };

    const run = () => {
        setConfirming(false);
        form.transform((d) => ({ ...d, acknowledge: true }));
        form.post('/pengaturan/kosongkan-data', { preserveScroll: true });
    };

    const firstError = form.errors.nama_file || form.errors.acknowledge;
    const status = form.processing
        ? 'Sedang membackup database dan mengosongkan data transaksi...'
        : firstError
          ? firstError
          : result
            ? 'Proses selesai.'
            : 'Klik tombol Proses untuk memulai.';

    return (
        <RibbonLayout title="Kosongkan Data - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <div className="w-[628px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2">
                        <img src={BITMAPS.databaseSmall} alt="" className="h-4 w-4 object-contain" />
                        <span>Kosongkan Data</span>
                    </div>

                    <div className="px-4 pb-4 pt-3 text-[13px] text-[#111827]">
                        <div className="font-bold">KOSONGKAN DATA TRANSAKSI</div>
                        <p className="mt-1.5">Kosongkan data transaksi berfungsi untuk mengosongkan data transaksi pada database.</p>
                        <p>Sebelum mengosongkan data anda diwajibkan untuk membackup database.</p>

                        <div className="mt-12 space-y-1.5">
                            <div className="flex items-center">
                                <label className="w-[156px] pr-1.5 text-right">Server Database :</label>
                                <input readOnly value={info.server} className="h-[24px] w-[306px] border border-[#a9b4c2] bg-[#ecf0f4] px-1.5" />
                            </div>
                            <div className="flex items-center">
                                <label className="w-[156px] pr-1.5 text-right">Database Saat ini :</label>
                                <input readOnly value={info.database} className="h-[24px] w-[306px] border border-[#a9b4c2] bg-[#ecf0f4] px-1.5" />
                            </div>
                        </div>

                        <p className="mt-12 pl-[30px]">Tentukan File untuk backup database sebelum menghapus data.</p>
                        <div className="mt-2 flex items-center">
                            <label className="w-[156px] pr-1.5 text-right">Nama File :</label>
                            <input
                                value={form.data.nama_file}
                                onChange={(e) => form.setData('nama_file', e.target.value)}
                                disabled={form.processing}
                                className="win-input h-[24px] w-[306px] px-1.5"
                            />
                        </div>
                        <p className="mt-1 pl-[156px] text-[11px] text-[#64748b]">File .sql disimpan di server dan bisa diunduh setelah proses selesai.</p>

                        <div className="mt-7 flex justify-center">
                            <button
                                type="button"
                                onClick={ask}
                                disabled={form.processing}
                                className="win-btn flex h-[40px] w-[120px] items-center justify-center gap-2 rounded-[2px] text-[14px] font-bold"
                            >
                                <img src={BITMAPS.pengaturan} alt="" className="h-5 w-5 object-contain" />
                                PROSES
                            </button>
                        </div>

                        <div className={`mt-6 text-center text-[12px] ${firstError ? 'text-[#b91c1c]' : 'text-[#374151]'}`}>{status}</div>
                        <div className="mx-auto mt-2 h-[20px] w-[442px] max-w-full overflow-hidden border border-[#a9b4c2] bg-[#e6e6e6]">
                            <div
                                className={`h-full bg-gradient-to-b from-[#5fd35f] to-[#2ea52e] transition-all ${form.processing ? 'w-full animate-pulse' : result ? 'w-full' : 'w-0'}`}
                            />
                        </div>

                        {result && flash.success && (
                            <div className="mt-3 border border-[#86efac] bg-[#f0fdf4] px-2 py-1.5 text-[12px] text-[#166534]">
                                {flash.success}{' '}
                                <a href={`/pengaturan/kosongkan-data/unduh?file=${encodeURIComponent(result.file)}`} className="font-semibold underline">
                                    Unduh file backup
                                </a>
                            </div>
                        )}

                        <div className="mt-5 flex justify-end">
                            <button
                                type="button"
                                onClick={() => closeWorkspaceTab(TAB)}
                                disabled={form.processing}
                                className="win-btn flex h-[30px] w-[104px] items-center justify-center gap-2 rounded-[2px]"
                            >
                                <img src={BITMAPS.tutup} alt="" className="h-4 w-4" />
                                Tutup
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <DesktopConfirm
                open={confirming}
                message={
                    <span>
                        Semua data transaksi (pembelian, penjualan, persediaan, kas, jurnal, dan saldo awal) akan <b>dihapus permanen</b>. Master data tetap
                        disimpan. Database akan dibackup lebih dulu ke file <b>{form.data.nama_file}</b>. Lanjutkan?
                    </span>
                }
                onYes={run}
                onNo={() => setConfirming(false)}
            />
        </RibbonLayout>
    );
}
