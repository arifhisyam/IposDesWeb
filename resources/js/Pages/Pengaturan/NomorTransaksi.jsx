import React, { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Pengaturan Nomor Transaksi';
const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';

/** Pratinjau nomor di browser: aturan sama dengan TransactionNumberService::render(). */
function render(parts, digit, n, kantor, date = new Date()) {
    const mm = String(date.getMonth() + 1).padStart(2, '0');
    const yy = String(date.getFullYear()).slice(-2);
    const map = { '[BLNTHN]': mm + yy, '[BLN]': mm, '[THN]': yy, '[CNT]': String(n).padStart(Math.max(1, digit), '0'), '[DEPT]': kantor };

    return parts.join('').replace(/\[BLNTHN\]|\[BLN\]|\[THN\]|\[CNT\]|\[DEPT\]/g, (t) => map[t]);
}

/** Pengaturan Nomor Transaksi (Pengaturan/17). */
export default function NomorTransaksi({ kantor, locations, modules, tokens, resetModes, maxLength }) {
    const { errors = {}, flash = {} } = usePage().props;
    const [prefix, setPrefix] = useState(modules[0].prefix);
    const mod = modules.find((m) => m.prefix === prefix);
    const [format, setFormat] = useState(mod.format);
    const [digit, setDigit] = useState(mod.digit_count);
    const [reset, setReset] = useState(mod.reset_mode);
    const [last, setLast] = useState(mod.last_number);
    const [confirmReset, setConfirmReset] = useState(false);
    const [busy, setBusy] = useState(false);

    useEffect(() => { setFormat(mod.format); setDigit(mod.digit_count); setReset(mod.reset_mode); setLast(mod.last_number); }, [prefix, modules]); // eslint-disable-line react-hooks/exhaustive-deps
    useEffect(() => {
        const onKey = (e) => { if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(TAB); } };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    const example = render(format, Number(digit) || 1, Number(last || 0) + 1, kantor);
    const tooLong = example.length > maxLength;
    const err = errors.format || errors.last_number || errors.prefix || errors.modul || errors.kantor;
    const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    const save = () => router.put('/pengaturan/nomor-transaksi', { kantor, prefix, format, digit_count: digit, reset_mode: reset, last_number: last }, opts);

    return (
        <RibbonLayout title="Pengaturan Nomor Transaksi - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <div className="w-[860px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.notrs ?? BITMAPS.pengaturan} alt="" className="h-4 w-4 object-contain" /><span>Pengaturan Nomor</span></div>
                    <div className="space-y-3 p-4">
                        {(err || flash.success) && (
                            <div className={`border px-2 py-1 ${err ? 'border-[#fca5a5] bg-[#fef2f2] text-[#991b1b]' : 'border-[#86efac] bg-[#f0fdf4] text-[#166534]'}`}>{String(err || flash.success)}</div>
                        )}
                        <div className="flex items-center gap-2"><label className="w-[130px] text-right">Dept / Gudang :</label>
                            <select className={`${box} w-[120px]`} value={kantor} onChange={(e) => router.get('/pengaturan/nomor-transaksi', { kantor: e.target.value }, { preserveScroll: true })}>
                                {locations.map((l) => <option key={l}>{l}</option>)}
                            </select></div>
                        <div className="flex items-center gap-2"><label className="w-[130px] text-right text-[13px]">Modul Transaksi :</label>
                            <select className={`${box} w-[300px]`} value={prefix} onChange={(e) => setPrefix(e.target.value)}>
                                {modules.map((m) => <option key={m.prefix} value={m.prefix}>{m.label} ({m.prefix})</option>)}
                            </select></div>

                        <div className="flex items-center gap-2"><label className="w-[130px] text-right">Format :</label>
                            <datalist id="tokens">{tokens.map((t) => <option key={t} value={t} />)}</datalist>
                            {format.map((p, i) => (
                                <input key={i} list="tokens" className={`${box} w-[96px]`} value={p} maxLength={20}
                                    onChange={(e) => setFormat((f) => f.map((x, j) => (j === i ? e.target.value : x)))} />
                            ))}
                        </div>
                        <div className="flex items-center gap-2"><label className="w-[130px] text-right">Digit Cnt :</label>
                            <input type="number" min="1" max="10" className={`${box} w-[90px] text-right`} value={digit} onChange={(e) => setDigit(e.target.value)} />
                            <label className="ml-4">Reset Nomor :</label>
                            <select className={`${box} w-[160px]`} value={reset} onChange={(e) => setReset(e.target.value)}>
                                {Object.entries(resetModes).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
                            </select></div>
                        <div className="flex items-center gap-2"><label className="w-[130px] text-right">No Terakhir :</label>
                            <input type="number" min="0" className={`${box} w-[200px]`} value={last} onChange={(e) => setLast(e.target.value)} /></div>
                        <div className="flex items-center gap-2"><label className="w-[130px] text-right text-[13px]">Contoh :</label>
                            <div className={`h-[26px] w-[290px] px-2 leading-[26px] ${tooLong ? 'bg-[#fca5a5]' : 'bg-[#ff69b4]'}`}>{example}</div>
                            <button type="button" disabled={busy || tooLong} onClick={save} className="win-btn flex h-[28px] w-[100px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.simpan} alt="" className="h-4 w-4" />Simpan</button>
                        </div>
                        <div className="text-[11.5px] leading-relaxed">
                            <div>Kode Otomatis : [BLN] = Bulan 2 Digit, [THN] = Tahun 2 Digit, [BLNTHN] = Bulan dan Tahun 4 Digit, [CNT] = Count, [DEPT] = Dept./Gudang</div>
                            <div>Kode Sendiri : Bisa diketik sendiri.</div>
                            <div>Penting : Pastikan hasil dari No Transaksi tidak lebih dari {maxLength} karakter. Format wajib memuat [CNT] dan kode tanggal sesuai mode reset agar nomor tidak ganda.</div>
                        </div>
                        <div className="flex justify-between pt-1">
                            <button type="button" onClick={() => setConfirmReset(true)} className="win-btn flex h-[28px] items-center gap-2 rounded-[2px] px-4"><img src={BITMAPS.refresh} alt="" className="h-4 w-4" />Reset No Terakhir</button>
                            <button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[100px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button>
                        </div>
                    </div>
                </div>
            </div>
            <DesktopConfirm open={confirmReset} message={`Reset No Terakhir untuk ${mod.label} (${kantor}) menjadi 0? Tindakan ini dapat menyebabkan nomor bentrok bila dokumen sudah ada.`}
                onNo={() => setConfirmReset(false)}
                onYes={() => { setConfirmReset(false); router.post('/pengaturan/nomor-transaksi/reset', { kantor, prefix }, opts); }} />
        </RibbonLayout>
    );
}
