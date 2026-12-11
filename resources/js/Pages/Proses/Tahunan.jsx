import React, { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import { BITMAPS } from '@/Components/Desktop/AssetMap';
import { fmt } from '@/Components/Desktop/InvDetailGrid';

const TAB = 'Proses Tahunan';
const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';
const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const label = (p) => `${MONTHS[Number(p.slice(5, 7)) - 1]} ${p.slice(0, 4)}`;

/**
 * Proses Tahunan / Tutup Tahun (Proses Data/02): closing entry Pendapatan, HPP dan Biaya ke Laba
 * Ditahan, lalu carry-forward saldo neraca dan stok ke tahun buku berikutnya. Dapat dibuka kembali
 * (izin khusus + alasan wajib).
 */
export default function Tahunan({ defaultTahun, years, lockedPeriods, logs, can }) {
    const { errors = {}, flash = {} } = usePage().props;
    const err = Object.values(errors)[0];
    const [tahun, setTahun] = useState(defaultTahun);
    const [alasan, setAlasan] = useState('');
    const [confirm, setConfirm] = useState(null); // 'proses' | 'buka'
    const [busy, setBusy] = useState(false);

    const fy = years.find((y) => y.tahun === tahun);
    const closed = fy?.status === 'CLOSED';
    const missing = MONTHS.filter((_, i) => !lockedPeriods.includes(`${tahun}-${String(i + 1).padStart(2, '0')}`));
    const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setAlasan('') };

    const run = () => {
        const kind = confirm;
        setConfirm(null);
        if (kind === 'proses') router.post('/proses/tahunan', { tahun, konfirmasi: true }, opts);
        else if (kind === 'buka') router.post('/proses/tahunan/buka', { tahun, alasan, konfirmasi: true }, opts);
    };

    useEffect(() => {
        const onKey = (e) => {
            if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(TAB); }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    return (
        <RibbonLayout title="Proses Tahunan - i P o s 4.0.9.0" initialRibbon="proses" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto border border-[#b6c4d4] bg-[#f0f0f0] p-4 text-[12px] text-[#111827]">
                <div className="w-[580px] border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.rekapTahunan} alt="" className="h-4 w-4 object-contain" /><span>Proses Tahunan</span></div>
                    <div className="space-y-3 px-4 py-3">
                        <h2 className="text-center text-[18px]">PROSES TUTUP TAHUN</h2>
                        <p>Proses Tutup Tahun adalah proses penutupan data transaksi dan pemindahan saldo akhir ke saldo awal pada periode tahun berikutnya.</p>
                        <p>Proses ini dapat dilakukan setiap saat jika anda membutuhkan informasi Persediaan, Jurnal, dan Laporan yang berkaitan dengan Akuntansi.</p>
                        <p>Apabila terdapat perubahan data pada bulan yang telah berlalu maka anda diwajibkan untuk melakukan proses bulanan dan proses tutup tahun.</p>
                        <p>Apabila terdapat stok minus maka anda diwajibkan untuk melakukan opname stok.</p>

                        <div className="flex items-center justify-center gap-2 pt-2">
                            <label>Akhir Periode :</label>
                            <input readOnly value="Desember" className={`${box} w-[140px]`} />
                            <input type="number" min="2000" max="2100" value={tahun} onChange={(e) => setTahun(Number(e.target.value) || tahun)} className={`${box} w-[70px]`} />
                            {closed && <span className="rounded bg-[#fee2e2] px-1.5 text-[#991b1b]">Sudah ditutup</span>}
                        </div>
                        <div className="text-center">Periode Akuntansi : 01/01/{tahun} s/d 31/12/{tahun}</div>
                        {!closed && missing.length > 0 && (
                            <div className="text-center text-[#b45309]">Belum diproses (Proses Bulanan): {missing.join(', ')}.</div>
                        )}
                        <div className="flex justify-center">
                            <button type="button" onClick={() => setConfirm('proses')} disabled={busy || !can.process || closed}
                                className="win-btn flex h-[30px] w-[120px] items-center justify-center gap-2 rounded-[2px] font-semibold">
                                <img src={BITMAPS.proses} alt="" className="h-4 w-4" />{busy ? 'Memproses...' : 'Proses'}
                            </button>
                        </div>
                        <div className="min-h-[18px] text-center font-semibold">
                            {err ? <span className="text-[#b91c1c]">{String(err)}</span> : flash.success ? <span className="text-[#166534]">{flash.success}</span> : '-'}
                        </div>
                        <div className="h-[18px] border border-[#9ca3af] bg-white"><div className="h-full bg-[#22c55e] transition-all" style={{ width: busy ? '60%' : flash.success && !err ? '100%' : '0%' }} /></div>

                        {years.length > 0 && (
                            <div className="max-h-[100px] overflow-auto border border-[#c4ceda] bg-white">
                                <table className="w-full text-[11px]">
                                    <thead><tr className="win-table-header"><th className="px-1 text-left font-normal">Tahun</th><th className="px-1 text-left font-normal">Status</th><th className="px-1 text-right font-normal">Laba Bersih</th><th className="px-1 text-left font-normal">Ditutup</th><th className="px-1 text-left font-normal">Dibuka kembali</th></tr></thead>
                                    <tbody>{years.map((y) => <tr key={y.tahun}><td className="px-1">{y.tahun}</td><td className="px-1">{y.status === 'CLOSED' ? 'Ditutup' : 'Dibuka kembali'}</td><td className="px-1 text-right">{fmt(y.laba_bersih)}</td><td className="px-1">{y.closed_at}</td><td className="px-1">{y.reopened_at ? `${y.reopened_at} (${y.alasan_buka})` : ''}</td></tr>)}</tbody>
                                </table>
                            </div>
                        )}

                        {can.reopen && (
                            <fieldset className="border border-[#c4ceda] p-2">
                                <legend className="px-1">Buka Tutup Tahun</legend>
                                <div className="mb-1">Menghapus jurnal tutup dan saldo awal tahun {tahun + 1}. Hanya bisa bila tahun {tahun + 1} belum ditutup dan belum ada bulannya yang dikunci.</div>
                                <div className="flex items-center gap-2">
                                    <label>Alasan :</label>
                                    <input value={alasan} onChange={(e) => setAlasan(e.target.value)} placeholder={`Alasan membuka tutup tahun ${tahun}`} className={`${box} flex-1`} />
                                    <button type="button" disabled={busy || !alasan.trim() || !closed} onClick={() => setConfirm('buka')} className="win-btn h-[26px] rounded-[2px] px-3">Buka Tutup Tahun</button>
                                </div>
                            </fieldset>
                        )}

                        {logs.length > 0 && (
                            <div className="max-h-[90px] overflow-auto border border-[#c4ceda] bg-white">
                                <table className="w-full text-[11px]">
                                    <thead><tr className="win-table-header"><th className="px-1 text-left font-normal">Waktu</th><th className="px-1 text-left font-normal">Tahun</th><th className="px-1 text-left font-normal">Aksi</th><th className="px-1 text-left font-normal">User</th><th className="px-1 text-left font-normal">Alasan</th></tr></thead>
                                    <tbody>{logs.map((l) => <tr key={l.id}><td className="px-1">{l.waktu}</td><td className="px-1">{l.periode}</td><td className="px-1">{l.aksi}</td><td className="px-1">{l.user}</td><td className="px-1">{l.alasan}</td></tr>)}</tbody>
                                </table>
                            </div>
                        )}

                        <div className="flex justify-end">
                            <button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button>
                        </div>
                    </div>
                </div>
            </div>
            <DesktopConfirm open={!!confirm} onYes={run} onNo={() => setConfirm(null)}
                message={confirm === 'buka'
                    ? `Buka kembali tutup tahun ${tahun}? Jurnal tutup dan saldo awal tahun ${tahun + 1} akan dihapus.`
                    : `Tutup buku tahun ${tahun}? Saldo pendapatan, HPP dan biaya dipindahkan ke Laba Ditahan, dan seluruh transaksi tahun ${tahun} terkunci.`} />
        </RibbonLayout>
    );
}
