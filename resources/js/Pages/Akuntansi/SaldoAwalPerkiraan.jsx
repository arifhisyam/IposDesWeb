import React, { useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import ActionToolbar from '@/Components/Desktop/ActionToolbar';

const TAB = 'Saldo Awal Perkiraan';
const money = (n) => Number(n || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const toNum = (v) => {
    const s = String(v ?? '').trim();
    if (!s) return 0;
    const n = Number(s.includes(',') ? s.replace(/\./g, '').replace(',', '.') : s);

    return Number.isFinite(n) ? n : 0;
};
const td = 'border-b border-r border-[#e4e9ef] px-2 py-[2px]';

/**
 * Saldo Awal Perkiraan (Akutansi/14): input neraca awal; Total Debit wajib sama dengan Total Kredit.
 * Persediaan, Hutang Usaha & Piutang Usaha diisi dari menu saldo awal masing-masing (tampil terkunci).
 */
export default function SaldoAwalPerkiraan({ rows, tanggal: tglAwal, groups, can = {} }) {
    const { errors = {}, flash = {} } = usePage().props;
    const [tanggal, setTanggal] = useState(String(tglAwal).slice(0, 10));
    const [vals, setVals] = useState(() => Object.fromEntries(rows.map((r) => [r.kode, { debit: r.debit || '', kredit: r.kredit || '' }])));
    const [hideZero, setHideZero] = useState(false);
    const [busy, setBusy] = useState(false);
    const err = Object.values(errors)[0];

    const editable = rows.filter((r) => !r.locked);
    const totals = useMemo(() => editable.reduce((t, r) => ({
        d: t.d + toNum(vals[r.kode]?.debit),
        k: t.k + toNum(vals[r.kode]?.kredit),
    }), { d: 0, k: 0 }), [vals, editable]);
    const selisih = Math.round((totals.d - totals.k) * 100) / 100;

    const setVal = (kode, side, v) => setVals((p) => ({ ...p, [kode]: { ...p[kode], [side]: v, ...(v !== '' && toNum(v) !== 0 ? { [side === 'debit' ? 'kredit' : 'debit']: '' } : {}) } }));

    const save = () => {
        if (selisih !== 0) {
            window.alert(`Total Debit dan Total Kredit belum seimbang (selisih ${money(selisih)}).`);

            return;
        }
        router.put('/akuntansi/saldo-awal-perkiraan', {
            tanggal,
            rows: editable.map((r) => ({ kode: r.kode, debit: toNum(vals[r.kode]?.debit), kredit: toNum(vals[r.kode]?.kredit) }))
                .filter((r) => r.debit || r.kredit),
        }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };

    return (
        <RibbonLayout title="Saldo Awal Perkiraan - i P o s 4.0.9.0" initialRibbon="akuntansi" activeWorkspaceTab={TAB}
            shortcutHints="[F11] : Simpan, [CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px]"
                onKeyDown={(e) => { if (e.key === 'F11') { e.preventDefault(); save(); } if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(TAB); } }}>
                <div className="flex items-center gap-3 px-2 py-2">
                    <label>Tanggal Saldo Awal :</label>
                    <input type="date" value={tanggal} onChange={(e) => setTanggal(e.target.value)} className="h-[22px] border border-[#8e9bab] bg-white px-1" />
                    <label className="ml-4 flex items-center gap-1"><input type="checkbox" checked={hideZero} onChange={(e) => setHideZero(e.target.checked)} /> Sembunyikan akun bersaldo nol</label>
                    {(err || flash.success) && <span className={`ml-auto font-semibold ${err ? 'text-[#b91c1c]' : 'text-[#166534]'}`}>{err || flash.success}</span>}
                </div>
                <div className="mx-px flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="w-full border-collapse">
                        <thead className="sticky top-0 z-10">
                            <tr className="win-table-header">
                                {['Kode Akun', 'Nama Akun', 'Saldo Normal', 'Debit', 'Kredit', 'Keterangan'].map((c) => (
                                    <th key={c} className="border-b border-r border-[#cbd5e1] px-2 py-[3px] font-normal">{c}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {groups.map((g) => {
                                const list = rows.filter((r) => r.kelompok === g.key)
                                    .filter((r) => !hideZero || r.locked || toNum(vals[r.kode]?.debit) || toNum(vals[r.kode]?.kredit));
                                if (!list.length) return null;

                                return (
                                    <React.Fragment key={g.key}>
                                        <tr className="bg-[#eef3f8]"><td colSpan={6} className="px-2 py-[2px] font-semibold">{g.label}</td></tr>
                                        {list.map((r) => (
                                            <tr key={r.kode} className={r.locked ? 'bg-[#f7f7f7] text-[#64748b]' : ''}>
                                                <td className={`${td} w-[110px] font-mono`}>{r.kode}</td>
                                                <td className={td}>{r.nama}{!r.is_active && ' (non-aktif)'}</td>
                                                <td className={`${td} w-[90px] text-center`}>{r.saldo_normal === 'D' ? 'Debit' : 'Kredit'}</td>
                                                {['debit', 'kredit'].map((side) => (
                                                    <td key={side} className={`${td} w-[170px] p-0`}>
                                                        {r.locked ? (
                                                            <div className="px-2 text-right">{money(r[side])}</div>
                                                        ) : (
                                                            <input disabled={!can.edit} value={vals[r.kode]?.[side] ?? ''} onChange={(e) => setVal(r.kode, side, e.target.value)}
                                                                className="h-[22px] w-full bg-transparent px-2 text-right outline-none focus:bg-[#fffbe6]" />
                                                        )}
                                                    </td>
                                                ))}
                                                <td className={`${td} w-[220px] text-[11px]`}>{r.locked ? `Diisi dari menu ${r.locked}` : ''}</td>
                                            </tr>
                                        ))}
                                    </React.Fragment>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
                <div className="flex items-center justify-end gap-3 px-2 py-1">
                    <span>Total Debit :</span><b className="inline-block w-40 border border-[#c4d0de] bg-[#eef2f6] px-1 text-right">{money(totals.d)}</b>
                    <span>Total Kredit :</span><b className="inline-block w-40 border border-[#c4d0de] bg-[#eef2f6] px-1 text-right">{money(totals.k)}</b>
                    <span>Selisih :</span><b className={`inline-block w-36 border px-1 text-right ${selisih === 0 ? 'border-[#bbf7d0] bg-[#f0fdf4] text-[#166534]' : 'border-red-300 bg-red-50 text-red-700'}`}>{money(selisih)}</b>
                </div>
                <ActionToolbar actions={[
                    { key: 'simpan', label: busy ? 'Menyimpan...' : 'Simpan', shortcut: 'F11', onClick: save, disabled: busy || !can.edit },
                    { key: 'tutup', align: 'right', onClick: () => closeWorkspaceTab(TAB) },
                ]} />
            </div>
        </RibbonLayout>
    );
}
