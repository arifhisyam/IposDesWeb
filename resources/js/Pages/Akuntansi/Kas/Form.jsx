import React, { useEffect, useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab, useUnsavedGuard } from '@/Components/Desktop/RibbonLayout';
import ActionToolbar from '@/Components/Desktop/ActionToolbar';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import { fmt, parseNum } from '@/Components/Desktop/InvDetailGrid';

const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';
const th = 'border-b border-r border-[#cbd5e1] px-2 py-[3px] text-center font-normal text-[#1e293b]';
const td = 'border-b border-r border-[#e4e9ef] px-1 h-[24px]';

const LABEL = {
    MASUK: { akun: 'Masuk ke Akun', lawan: 'Kode Akun', judul: 'Dari Dana :' },
    KELUAR: { akun: 'Keluar dari Akun', lawan: 'Kode Akun', judul: 'Untuk Dana :' },
    TRANSFER: { akun: 'Dari Akun', tujuan: 'Transfer Ke' },
};

const blank = () => ({ key: Math.random().toString(36).slice(2), account_kode: '', keterangan: '', jumlah: '', jumlahText: '' });
const fromDoc = (l) => ({ key: Math.random().toString(36).slice(2), account_kode: l.account_kode, keterangan: l.keterangan || '', jumlah: Number(l.jumlah), jumlahText: String(l.jumlah).replace('.', ',') });

/**
 * Form Kas Masuk / Kas Keluar (satu akun kas/bank + tabel akun lawan) dan Kas Transfer
 * (akun asal, akun tujuan, jumlah). Simpan otomatis memposting jurnal seimbang.
 */
function Form({ jenis, title, listTitle, base, transaction: doc, nextNumber, cashAccounts, accounts, currentUser, can }) {
    const { errors = {}, flash = {} } = usePage().props;
    const err = Object.values(errors)[0];
    const isNew = !doc;
    const isTransfer = jenis === 'TRANSFER';
    const [h, setH] = useState(() => ({
        tanggal: doc?.tanggal || new Date().toISOString().slice(0, 10),
        account_kode: doc?.account_kode || cashAccounts[0]?.kode || '',
        account_tujuan: doc?.account_tujuan || cashAccounts.find((a) => a.kode !== (doc?.account_kode || cashAccounts[0]?.kode))?.kode || '',
        keterangan: doc?.keterangan || '',
        jumlah: doc && isTransfer ? Number(doc.total) : '',
        jumlahText: doc && isTransfer ? String(doc.total).replace('.', ',') : '',
    }));
    const [lines, setLines] = useState(() => (doc && !isTransfer && doc.lines.length ? doc.lines.map(fromDoc) : [blank()]));
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [busy, setBusy] = useState(false);

    const set = (k, v) => setH((p) => ({ ...p, [k]: v }));
    const patch = (i, p) => setLines((cur) => cur.map((l, x) => (x === i ? { ...l, ...p } : l)));
    const total = useMemo(
        () => (isTransfer ? Number(h.jumlah) || 0 : Math.round(lines.reduce((t, l) => t + (Number(l.jumlah) || 0), 0) * 100) / 100),
        [lines, h.jumlah, isTransfer],
    );

    const save = () => {
        if (busy || !(isNew ? can.create : can.edit)) return;
        const payload = isTransfer
            ? { tanggal: h.tanggal, account_kode: h.account_kode, account_tujuan: h.account_tujuan, jumlah: Number(h.jumlah) || 0, keterangan: h.keterangan || null }
            : {
                tanggal: h.tanggal,
                account_kode: h.account_kode,
                keterangan: h.keterangan || null,
                lines: lines.filter((l) => l.account_kode || Number(l.jumlah)).map((l) => ({ account_kode: l.account_kode, keterangan: l.keterangan || null, jumlah: Number(l.jumlah) || 0 })),
            };
        const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
        if (isNew) router.post(base, payload, opts);
        else router.put(`${base}/${doc.id}`, payload, opts);
    };

    const baseline = useMemo(() => JSON.stringify([h, lines]), []);
    useUnsavedGuard(title, JSON.stringify([h, lines]) !== baseline && !busy, save);

    useEffect(() => {
        const onKey = (e) => {
            if (e.key === 'F11') { e.preventDefault(); save(); }
            else if (e.key === 'F12') { e.preventDefault(); if (doc && can.delete) setConfirmDelete(true); }
            else if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(title); }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    const labels = LABEL[jenis];

    return (
        <RibbonLayout title={`${title} - i P o s 4.0.9.0`} initialRibbon="akuntansi" activeWorkspaceTab={title}
            shortcutHints="[F11] : Simpan, [F12] : Hapus, [CTRL+END] : Keluar">
            <Head title={title} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px] text-[#111827]">
                <div className="flex flex-wrap gap-6 px-2 pb-2 pt-3">
                    <div className="space-y-[7px]">
                        <div className="flex items-center gap-2"><label className="w-[110px] text-right">No Transaksi :</label><input readOnly value={doc ? doc.no_transaksi : nextNumber || ''} className={`${box} w-[170px]`} /></div>
                        <div className="flex items-center gap-2"><label className="w-[110px] text-right">Tanggal :</label><input type="date" value={h.tanggal} onChange={(e) => set('tanggal', e.target.value)} className={`${box} w-[170px]`} /></div>
                        <div className="flex items-center gap-2"><label className="w-[110px] text-right">Mata Uang :</label><input readOnly value="IDR" className={`${box} w-[60px]`} /></div>
                    </div>
                    <div className="space-y-[7px]">
                        <div className="flex items-center gap-2">
                            <label className="w-[110px] text-right">{labels.akun} :</label>
                            <select value={h.account_kode} onChange={(e) => set('account_kode', e.target.value)} className={`${box} w-[300px]`}>
                                {cashAccounts.map((a) => <option key={a.kode} value={a.kode}>{a.kode} - {a.nama}</option>)}
                            </select>
                        </div>
                        {isTransfer && (
                            <>
                                <div className="flex items-center gap-2">
                                    <label className="w-[110px] text-right">{labels.tujuan} :</label>
                                    <select value={h.account_tujuan} onChange={(e) => set('account_tujuan', e.target.value)} className={`${box} w-[300px]`}>
                                        {cashAccounts.map((a) => <option key={a.kode} value={a.kode}>{a.kode} - {a.nama}</option>)}
                                    </select>
                                </div>
                                <div className="flex items-center gap-2">
                                    <label className="w-[110px] text-right">Jumlah :</label>
                                    <input value={h.jumlahText} onChange={(e) => setH((p) => ({ ...p, jumlahText: e.target.value, jumlah: parseNum(e.target.value) }))} className={`${box} w-[160px] text-right`} />
                                </div>
                            </>
                        )}
                        <div className="flex items-center gap-2"><label className="w-[110px] text-right">Keterangan :</label><input value={h.keterangan} onChange={(e) => set('keterangan', e.target.value)} className={`${box} w-[300px]`} /></div>
                        {(err || flash.success) && <div className={`font-semibold ${err ? 'text-[#b91c1c]' : 'text-[#166534]'}`}>{String(err || flash.success)}</div>}
                    </div>
                    <div className="ml-auto space-y-[7px] pr-1 text-right">
                        <div>User : <b>{currentUser.name}</b></div>
                        <div>Dept. : <b>{currentUser.dept}</b></div>
                    </div>
                </div>

                {!isTransfer && <div className="px-1 pt-1 text-[13px] font-bold">{labels.judul}</div>}
                {!isTransfer && (
                    <div className="mx-px flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                        <table className="w-full border-collapse text-[12px]">
                            <thead className="sticky top-0 z-10">
                                <tr className="win-table-header">
                                    {['No', labels.lawan, 'Keterangan', 'Total', ''].map((c) => <th key={c} className={th}>{c}</th>)}
                                </tr>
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
                                        <td className={`${td} w-[150px] p-0`}>
                                            <input value={l.jumlahText} onChange={(e) => patch(i, { jumlahText: e.target.value, jumlah: parseNum(e.target.value) })}
                                                className="h-full w-full bg-[#fffbe6] px-1 text-right outline-none" />
                                        </td>
                                        <td className={`${td} w-[24px] text-center`}>
                                            <button type="button" title="Hapus baris" onClick={() => setLines((cur) => (cur.length > 1 ? cur.filter((_, x) => x !== i) : [blank()]))} className="text-[#b91c1c]">×</button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {isTransfer && <div className="flex-1" />}

                <div className="flex items-center gap-2 px-2 py-1">
                    {!isTransfer && <button type="button" onClick={() => setLines((cur) => [...cur, blank()])} className="win-btn h-[26px] rounded-[2px] px-3">Tambah Baris</button>}
                    <div className="ml-auto flex items-center gap-2">
                        <span>Total :</span><b className="inline-block w-40 border border-[#c4d0de] bg-white px-1 text-right">{fmt(total)}</b>
                    </div>
                </div>

                <ActionToolbar actions={[
                    { key: 'tambah', label: 'Tambah', onClick: () => router.visit(`${base}/baru`), disabled: !can.create || isNew },
                    { key: 'simpan', label: busy ? 'Menyimpan...' : 'Simpan', shortcut: 'F11', onClick: save, disabled: busy || !(isNew ? can.create : can.edit) },
                    { key: 'hapus', onClick: () => setConfirmDelete(true), disabled: isNew || !can.delete },
                    { key: 'kembali', label: listTitle, onClick: () => router.visit(base) },
                    { key: 'tutup', align: 'right', onClick: () => closeWorkspaceTab(title) },
                ]} />
            </div>

            <DesktopConfirm open={confirmDelete} message={`Apakah data ${doc?.no_transaksi ?? ''} akan dihapus ?`}
                onYes={() => { setConfirmDelete(false); router.delete(`${base}/${doc.id}`, { data: { from: 'form' } }); }}
                onNo={() => setConfirmDelete(false)} />
        </RibbonLayout>
    );
}

export default function KasForm(props) {
    return <Form key={`${props.jenis}-${props.transaction?.id ?? 'new'}`} {...props} />;
}
