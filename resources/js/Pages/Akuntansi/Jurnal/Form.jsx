import React, { useEffect, useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import ActionToolbar from '@/Components/Desktop/ActionToolbar';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import { fmt, parseNum } from '@/Components/Desktop/InvDetailGrid';

const TITLE = 'Jurnal Umum';
const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';
const th = 'border-b border-r border-[#cbd5e1] px-2 py-[3px] text-center font-normal text-[#1e293b]';
const td = 'border-b border-r border-[#e4e9ef] px-1 h-[24px]';
const cents = (v) => Math.round((Number(v) || 0) * 100);

const blank = () => ({ key: Math.random().toString(36).slice(2), account_kode: '', keterangan: '', debit: '', debitText: '', kredit: '', kreditText: '' });
const fromDoc = (l) => ({
    key: Math.random().toString(36).slice(2), account_kode: l.account_kode, keterangan: l.keterangan || '',
    debit: Number(l.debit) || '', debitText: Number(l.debit) ? String(l.debit).replace('.', ',') : '',
    kredit: Number(l.kredit) || '', kreditText: Number(l.kredit) ? String(l.kredit).replace('.', ',') : '',
});

/**
 * Form Jurnal Umum manual / penyesuaian. Total Debit wajib sama dengan Total Kredit
 * (dibandingkan dalam satuan sen); tombol Simpan dinonaktifkan selama belum seimbang.
 */
function Form({ base, journal: doc, nextNumber, accounts, currentUser, can }) {
    const { errors = {}, flash = {} } = usePage().props;
    const err = Object.values(errors)[0];
    const isNew = !doc;
    const [h, setH] = useState(() => ({ tanggal: doc?.tanggal || new Date().toISOString().slice(0, 10), keterangan: doc?.keterangan || '' }));
    const [lines, setLines] = useState(() => (doc ? doc.lines.map(fromDoc) : [blank(), blank()]));
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [busy, setBusy] = useState(false);

    const patch = (i, p) => setLines((cur) => cur.map((l, x) => (x === i ? { ...l, ...p } : l)));
    const setSide = (i, side, text) => {
        const v = parseNum(text);
        const other = side === 'debit' ? { kredit: '', kreditText: '' } : { debit: '', debitText: '' };
        patch(i, { [`${side}Text`]: text, [side]: v, ...(v ? other : {}) });
    };

    const totals = useMemo(() => lines.reduce((t, l) => ({ d: t.d + cents(l.debit), k: t.k + cents(l.kredit) }), { d: 0, k: 0 }), [lines]);
    const balanced = totals.d === totals.k && totals.d > 0;

    const save = () => {
        if (busy || !(isNew ? can.create : can.edit)) return;
        if (!balanced) {
            window.alert(`Jurnal belum seimbang: Total Debit ${fmt(totals.d / 100)} dan Total Kredit ${fmt(totals.k / 100)}.`);

            return;
        }
        const payload = {
            tanggal: h.tanggal,
            keterangan: h.keterangan || null,
            lines: lines.filter((l) => l.account_kode || l.debit || l.kredit).map((l) => ({ account_kode: l.account_kode, keterangan: l.keterangan || null, debit: Number(l.debit) || 0, kredit: Number(l.kredit) || 0 })),
        };
        const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
        if (isNew) router.post(base, payload, opts);
        else router.put(`${base}/${doc.id}`, payload, opts);
    };

    useEffect(() => {
        const onKey = (e) => {
            if (e.key === 'F11') { e.preventDefault(); save(); }
            else if (e.key === 'F12') { e.preventDefault(); if (doc && can.delete) setConfirmDelete(true); }
            else if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(TITLE); }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    return (
        <RibbonLayout title={`${TITLE} - i P o s 4.0.9.0`} initialRibbon="akuntansi" activeWorkspaceTab={TITLE}
            shortcutHints="[F11] : Simpan, [F12] : Hapus, [CTRL+END] : Keluar">
            <Head title={TITLE} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px] text-[#111827]">
                <div className="flex flex-wrap gap-6 px-2 pb-2 pt-3">
                    <div className="space-y-[7px]">
                        <div className="flex items-center gap-2"><label className="w-[100px] text-right">No Transaksi :</label><input readOnly value={doc ? doc.no_transaksi : nextNumber || ''} className={`${box} w-[170px]`} /></div>
                        <div className="flex items-center gap-2"><label className="w-[100px] text-right">Tanggal :</label><input type="date" value={h.tanggal} onChange={(e) => setH((p) => ({ ...p, tanggal: e.target.value }))} className={`${box} w-[170px]`} /></div>
                    </div>
                    <div className="space-y-[7px]">
                        <div className="flex items-center gap-2"><label className="w-[90px] text-right">Keterangan :</label><input value={h.keterangan} onChange={(e) => setH((p) => ({ ...p, keterangan: e.target.value }))} className={`${box} w-[360px]`} /></div>
                        {(err || flash.success) && <div className={`font-semibold ${err ? 'text-[#b91c1c]' : 'text-[#166534]'}`}>{String(err || flash.success)}</div>}
                    </div>
                    <div className="ml-auto space-y-[7px] pr-1 text-right">
                        <div>User : <b>{currentUser.name}</b></div>
                        <div>Dept. : <b>{currentUser.dept}</b></div>
                    </div>
                </div>

                <div className="mx-px flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 z-10">
                            <tr className="win-table-header">{['No', 'Kode / Nama Acc', 'Keterangan', 'Debet', 'Kredit', ''].map((c) => <th key={c} className={th}>{c}</th>)}</tr>
                        </thead>
                        <tbody>
                            {lines.map((l, i) => (
                                <tr key={l.key}>
                                    <td className={`${td} w-[40px] text-center`}>{i + 1}</td>
                                    <td className={`${td} w-[340px] p-0`}>
                                        <select value={l.account_kode} onChange={(e) => patch(i, { account_kode: e.target.value })} className="h-full w-full bg-transparent px-1 outline-none">
                                            <option value="">(pilih akun)</option>
                                            {accounts.map((a) => <option key={a.kode} value={a.kode}>{a.kode} - {a.nama}</option>)}
                                        </select>
                                    </td>
                                    <td className={`${td} p-0`}><input value={l.keterangan} onChange={(e) => patch(i, { keterangan: e.target.value })} className="h-full w-full bg-transparent px-1 outline-none" /></td>
                                    <td className={`${td} w-[140px] p-0`}><input value={l.debitText} onChange={(e) => setSide(i, 'debit', e.target.value)} className="h-full w-full bg-[#fffbe6] px-1 text-right outline-none" /></td>
                                    <td className={`${td} w-[140px] p-0`}><input value={l.kreditText} onChange={(e) => setSide(i, 'kredit', e.target.value)} className="h-full w-full bg-[#fffbe6] px-1 text-right outline-none" /></td>
                                    <td className={`${td} w-[24px] text-center`}>
                                        <button type="button" title="Hapus baris" onClick={() => setLines((cur) => (cur.length > 2 ? cur.filter((_, x) => x !== i) : cur))} className="text-[#b91c1c]">×</button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <div className="flex items-center gap-2 px-2 py-1">
                    <button type="button" onClick={() => setLines((cur) => [...cur, blank()])} className="win-btn h-[26px] rounded-[2px] px-3">Tambah Baris</button>
                    <div className="ml-auto flex items-center gap-2">
                        <span>Total Debet :</span><b className="inline-block w-36 border border-[#c4d0de] bg-white px-1 text-right">{fmt(totals.d / 100)}</b>
                        <span>Total Kredit :</span><b className="inline-block w-36 border border-[#c4d0de] bg-white px-1 text-right">{fmt(totals.k / 100)}</b>
                        <b className={balanced ? 'text-[#166534]' : 'text-[#b91c1c]'}>{balanced ? 'Seimbang' : `Selisih ${fmt(Math.abs(totals.d - totals.k) / 100)}`}</b>
                    </div>
                </div>

                <ActionToolbar actions={[
                    { key: 'tambah', label: 'Tambah', onClick: () => router.visit(`${base}/baru`), disabled: !can.create || isNew },
                    { key: 'simpan', label: busy ? 'Menyimpan...' : 'Simpan', shortcut: 'F11', onClick: save, disabled: busy || !balanced || !(isNew ? can.create : can.edit) },
                    { key: 'hapus', onClick: () => setConfirmDelete(true), disabled: isNew || !can.delete },
                    { key: 'kembali', label: 'Daftar Jurnal', onClick: () => router.visit(base) },
                    { key: 'tutup', align: 'right', onClick: () => closeWorkspaceTab(TITLE) },
                ]} />
            </div>
            <DesktopConfirm open={confirmDelete} message={`Apakah jurnal ${doc?.no_transaksi ?? ''} akan dihapus ?`}
                onYes={() => { setConfirmDelete(false); router.delete(`${base}/${doc.id}`, { data: { from: 'form' } }); }}
                onNo={() => setConfirmDelete(false)} />
        </RibbonLayout>
    );
}

export default function JurnalForm(props) {
    return <Form key={props.journal?.id ?? 'new'} {...props} />;
}
