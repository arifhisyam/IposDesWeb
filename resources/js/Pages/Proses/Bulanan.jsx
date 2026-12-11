import React, { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Proses Bulanan';
const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';
const label = (p) => (p ? `${MONTHS[Number(p.slice(5, 7)) - 1]} ${p.slice(0, 4)}` : '-');

/**
 * Proses Bulanan (Proses Data/01): hitung ulang saldo persediaan dan jurnal satu bulan, lalu kunci
 * periode. Pengunci berurutan; buka kunci hanya dari bulan terakhir dan wajib alasan (izin khusus).
 */
export default function Bulanan({ defaults, locked, lastLocked, logs, can }) {
    const { errors = {}, flash = {} } = usePage().props;
    const err = Object.values(errors)[0];
    const [bulan, setBulan] = useState(defaults.bulan);
    const [tahun, setTahun] = useState(defaults.tahun);
    const [perbaikan, setPerbaikan] = useState(false);
    const [alasan, setAlasan] = useState('');
    const [confirm, setConfirm] = useState(null); // 'proses' | 'buka'
    const [busy, setBusy] = useState(false);

    useEffect(() => { setBulan(defaults.bulan); setTahun(defaults.tahun); }, [defaults.bulan, defaults.tahun]);

    const periode = `${tahun}-${String(bulan).padStart(2, '0')}`;
    const isLocked = locked.includes(periode);
    const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setAlasan('') };

    const run = () => {
        const kind = confirm;
        setConfirm(null);
        if (kind === 'proses') {
            router.post('/proses/bulanan', { bulan, tahun, perbaikan_stok: perbaikan, konfirmasi: true }, opts);
        } else if (kind === 'buka') {
            router.post('/proses/bulanan/buka-kunci', { bulan, tahun, alasan, konfirmasi: true }, opts);
        }
    };

    useEffect(() => {
        const onKey = (e) => {
            if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(TAB); }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    return (
        <RibbonLayout title="Proses Bulanan - i P o s 4.0.9.0" initialRibbon="proses" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto border border-[#b6c4d4] bg-[#f0f0f0] p-4 text-[12px] text-[#111827]">
                <div className="w-[560px] border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.rekapBulanan} alt="" className="h-4 w-4 object-contain" /><span>Proses Bulanan</span></div>
                    <div className="space-y-3 px-4 py-3">
                        <h2 className="text-center text-[18px]">PROSES BULANAN</h2>
                        <p>Proses Bulanan adalah proses perhitungan Data Persediaan dan Penjurnalan.</p>
                        <p>Proses ini dapat dilakukan setiap saat jika anda membutuhkan informasi Persediaan, Jurnal, dan Laporan yang berkaitan dengan Akuntansi.</p>
                        <p>Apabila terdapat perubahan data pada bulan sebelumnya maka anda diwajibkan untuk melakukan proses ini agar nilai-nilainya dapat berpindah pada bulan berikutnya. Proses ini sebaiknya dilakukan pada saat tidak ada aktivitas/tutup toko.</p>
                        <p className="text-[#b45309]">Bulan yang diproses akan <b>dikunci</b>: transaksi pada bulan tersebut tidak dapat dibuat, diubah, atau dihapus. Penguncian harus berurutan dari bulan pertama.</p>

                        <div className="flex items-center justify-center gap-2 pt-2">
                            <label>Periode :</label>
                            <select value={bulan} onChange={(e) => setBulan(Number(e.target.value))} className={`${box} w-[140px]`}>
                                {MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}
                            </select>
                            <input type="number" min="2000" max="2100" value={tahun} onChange={(e) => setTahun(Number(e.target.value) || tahun)} className={`${box} w-[70px]`} />
                            {isLocked && <span className="rounded bg-[#fee2e2] px-1.5 text-[#991b1b]">Terkunci</span>}
                        </div>
                        <div className="flex items-center justify-center gap-2">
                            <label>Perbaikan Stok :</label>
                            <input type="checkbox" checked={perbaikan} onChange={(e) => setPerbaikan(e.target.checked)} />
                        </div>
                        <div className="flex justify-center">
                            <button type="button" onClick={() => setConfirm('proses')} disabled={busy || !can.process}
                                className="win-btn flex h-[30px] w-[120px] items-center justify-center gap-2 rounded-[2px] font-semibold">
                                <img src={BITMAPS.proses} alt="" className="h-4 w-4" />{busy ? 'Memproses...' : 'Proses'}
                            </button>
                        </div>
                        <div className="min-h-[18px] text-center font-semibold">
                            {err ? <span className="text-[#b91c1c]">{String(err)}</span> : flash.success ? <span className="text-[#166534]">{flash.success}</span> : '-'}
                        </div>
                        <div className="h-[18px] border border-[#9ca3af] bg-white"><div className="h-full bg-[#22c55e] transition-all" style={{ width: busy ? '60%' : flash.success && !err ? '100%' : '0%' }} /></div>

                        {can.unlock && (
                            <fieldset className="border border-[#c4ceda] p-2">
                                <legend className="px-1">Buka Kunci Periode</legend>
                                <div className="mb-1">Periode terkunci terakhir: <b>{label(lastLocked)}</b> (buka kunci hanya bisa mundur berurutan dari bulan ini).</div>
                                <div className="flex items-center gap-2">
                                    <label>Alasan :</label>
                                    <input value={alasan} onChange={(e) => setAlasan(e.target.value)} placeholder={`Alasan membuka ${label(periode)}`} className={`${box} flex-1`} />
                                    <button type="button" disabled={busy || !alasan.trim() || !isLocked} onClick={() => setConfirm('buka')} className="win-btn h-[26px] rounded-[2px] px-3">Buka Kunci</button>
                                </div>
                            </fieldset>
                        )}

                        {logs.length > 0 && (
                            <div className="max-h-[110px] overflow-auto border border-[#c4ceda] bg-white">
                                <table className="w-full text-[11px]">
                                    <thead><tr className="win-table-header"><th className="px-1 text-left font-normal">Waktu</th><th className="px-1 text-left font-normal">Periode</th><th className="px-1 text-left font-normal">Aksi</th><th className="px-1 text-left font-normal">User</th><th className="px-1 text-left font-normal">Alasan</th></tr></thead>
                                    <tbody>{logs.map((l) => <tr key={l.id}><td className="px-1">{l.waktu}</td><td className="px-1">{label(l.periode)}</td><td className="px-1">{l.aksi}</td><td className="px-1">{l.user}</td><td className="px-1">{l.alasan}</td></tr>)}</tbody>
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
                    ? `Buka kunci periode ${label(periode)}? Transaksi di periode ini dapat diubah kembali.`
                    : `Proses dan KUNCI periode ${label(periode)}? Transaksi pada bulan ini tidak dapat diubah setelah dikunci.`} />
        </RibbonLayout>
    );
}
