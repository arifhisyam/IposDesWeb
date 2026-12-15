import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DataTable from '@/Components/Desktop/DataTable';
import ActionToolbar from '@/Components/Desktop/ActionToolbar';
import DesktopModal from '@/Components/Desktop/DesktopModal';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Daftar Perkiraan';
const inp = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] focus:border-[#3b82f6] focus:outline-none';
const money = (n) => Number(n || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const blankForm = (kelompok, groups) => {
    const g = groups.find((x) => x.key === kelompok) || groups[0];

    return { id: null, kode: g ? `${g.digit}-` : '', nama: '', kelompok: g?.key || 'ASET', parent_kode: '', is_header: false, saldo_normal: g?.saldo_normal || 'D', mata_uang: 'IDR', keterangan: '', is_active: true };
};

/**
 * Daftar Rekening Perkiraan (Akutansi/01 s/d 09): tab Aktiva, Kewajiban, Modal, Pendapatan, HPP, Biaya,
 * Pendapatan Lain, Biaya Lain dan Semua Akun; hierarki Induk/Detail ditampilkan berjenjang.
 */
export default function Perkiraan({ accounts, groups, can = {} }) {
    const { errors = {}, flash = {} } = usePage().props;
    const [tab, setTab] = useState(groups[0]?.key || 'ASET');
    const [q, setQ] = useState('');
    const [selected, setSelected] = useState(null);
    const [form, setForm] = useState(null);
    const [confirm, setConfirm] = useState(false);
    const [busy, setBusy] = useState(false);
    const keywordRef = useRef(null);

    const rows = useMemo(() => {
        const k = q.trim().toLowerCase();

        return accounts.filter((a) => (tab === 'ALL' || a.kelompok === tab) && (!k || a.kode.toLowerCase().includes(k) || a.nama.toLowerCase().includes(k)));
    }, [accounts, tab, q]);

    const selectedRow = accounts.find((a) => a.id === selected) || null;
    const parents = useMemo(
        () => accounts.filter((a) => a.is_header && form && a.kelompok === form.kelompok && a.kode !== form.kode),
        [accounts, form],
    );
    const err = Object.values(errors)[0];

    const set = (k, v) => setForm((f) => {
        const next = { ...f, [k]: v };
        if (k === 'kelompok') {
            const g = groups.find((x) => x.key === v);
            next.saldo_normal = g?.saldo_normal || next.saldo_normal;
            next.parent_kode = '';
            if (!f.id && g && !String(f.kode).startsWith(g.digit)) {
                next.kode = `${g.digit}-`;
            }
        }

        return next;
    });

    const add = () => can.create && setForm(blankForm(tab === 'ALL' ? 'ASET' : tab, groups));
    const edit = () => selectedRow && can.edit && setForm({ ...selectedRow, parent_kode: selectedRow.parent_kode || '', keterangan: selectedRow.keterangan || '' });
    const save = () => {
        const opts = {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => setForm(null),
        };
        if (form.id) {
            router.put(`/akuntansi/perkiraan/${form.id}`, form, opts);
        } else {
            router.post('/akuntansi/perkiraan', form, opts);
        }
    };
    const remove = () => {
        setConfirm(false);
        router.delete(`/akuntansi/perkiraan/${selectedRow.id}`, { preserveScroll: true, onSuccess: () => setSelected(null) });
    };

    useEffect(() => {
        const onKey = (e) => {
            if (form) {
                return;
            }
            if (e.key === 'F9') { e.preventDefault(); add(); }
            else if (e.key === 'F11') { e.preventDefault(); edit(); }
            else if (e.key === 'F12') { e.preventDefault(); if (selectedRow && can.delete) setConfirm(true); }
            else if (e.key === 'F5') { e.preventDefault(); keywordRef.current?.focus(); }
            else if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(TAB); }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    const columns = [
        {
            key: 'kode',
            label: 'Kode Akun',
            width: 160,
            render: (r) => (
                <span style={{ paddingLeft: r.level * 14 }} className={r.is_header ? 'font-semibold' : ''}>{r.kode}</span>
            ),
        },
        { key: 'nama', label: 'Nama Akun', render: (r) => <span className={r.is_header ? 'font-semibold' : ''}>{r.nama}</span> },
        { key: 'is_header', label: 'Jenis', width: 70, align: 'center', render: (r) => (r.is_header ? 'Induk' : 'Detail') },
        { key: 'saldo_normal', label: 'Saldo Normal', width: 90, align: 'center', render: (r) => (r.saldo_normal === 'D' ? 'Debit' : 'Kredit') },
        { key: 'mata_uang', label: 'Mata Uang', width: 80, align: 'center' },
        { key: 'saldo', label: 'Saldo', width: 150, align: 'right', render: (r) => money(r.saldo) },
        { key: 'is_active', label: 'Aktif', width: 50, align: 'center', render: (r) => (r.is_active ? '✓' : '') },
    ];

    const tabs = [...groups, { key: 'ALL', label: 'Semua Akun' }];

    return (
        <RibbonLayout title="Daftar Perkiraan - i P o s 4.0.9.0" initialRibbon="akuntansi" activeWorkspaceTab={TAB}
            shortcutHints="[F9] : Baru, [F11] : Edit, [F12] : Hapus, [F5] : Kata Kunci, [CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px]">
                <div className="flex gap-px border-b border-[#b6c4d4] bg-[#e7edf4] px-2 pt-2">
                    {tabs.map((t) => (
                        <button key={t.key} type="button" onClick={() => { setTab(t.key); setSelected(null); }}
                            className={`rounded-t-[3px] border border-b-0 px-3 py-1 ${tab === t.key ? 'border-[#9fb3c8] bg-white font-semibold' : 'border-transparent text-[#334155] hover:bg-[#f5f8fb]'}`}>
                            {t.label}
                        </button>
                    ))}
                </div>
                <div className="flex items-center gap-2 px-2 py-2">
                    <label className="w-[80px] text-right">Kata Kunci :</label>
                    <input ref={keywordRef} value={q} onChange={(e) => setQ(e.target.value)} className={`${inp} w-[320px]`} placeholder="kode / nama akun" />
                    <img src={BITMAPS.cari} alt="" className="h-4 w-4" />
                    <span className="ml-4 text-[#475569]">{rows.length} akun</span>
                    {(err || flash.success) && !form && (
                        <span className={`ml-auto font-semibold ${err ? 'text-[#b91c1c]' : 'text-[#166534]'}`}>{err || flash.success}</span>
                    )}
                </div>
                <DataTable
                    className="mx-px"
                    columns={columns}
                    rows={rows}
                    selectedKey={selected}
                    onSelectRow={(r) => setSelected(r.id)}
                    onDoubleClickRow={(r) => { setSelected(r.id); if (can.edit) setForm({ ...r, parent_kode: r.parent_kode || '', keterangan: r.keterangan || '' }); }}
                />
                <ActionToolbar actions={[
                    { key: 'baru', onClick: add, disabled: !can.create },
                    { key: 'edit', onClick: edit, disabled: !selectedRow || !can.edit },
                    { key: 'hapus', onClick: () => setConfirm(true), disabled: !selectedRow || !can.delete },
                    { key: 'tutup', align: 'right', onClick: () => closeWorkspaceTab(TAB) },
                ]} />
            </div>

            <DesktopModal open={!!form} onClose={() => setForm(null)} title={form?.id ? 'Edit Perkiraan' : 'Perkiraan Baru'} icon={BITMAPS.perkiraan} widthClass="w-[520px]">
                {form && (
                    <div className="space-y-2 p-3 text-[12px]">
                        {[
                            ['Kelompok', (
                                <select value={form.kelompok} onChange={(e) => set('kelompok', e.target.value)} className={`${inp} w-[200px]`}>
                                    {groups.map((g) => <option key={g.key} value={g.key}>{g.label}</option>)}
                                </select>
                            )],
                            ['Kode Akun', <input autoFocus value={form.kode} onChange={(e) => set('kode', e.target.value)} className={`${inp} w-[160px] font-mono`} />],
                            ['Nama Akun', <input value={form.nama} onChange={(e) => set('nama', e.target.value)} className={`${inp} w-[320px]`} />],
                            ['Akun Induk', (
                                <select value={form.parent_kode} onChange={(e) => set('parent_kode', e.target.value)} className={`${inp} w-[320px]`}>
                                    <option value="">(Tanpa induk)</option>
                                    {parents.map((p) => <option key={p.kode} value={p.kode}>{p.kode} - {p.nama}</option>)}
                                </select>
                            )],
                            ['Jenis', (
                                <span className="flex gap-4">
                                    <label className="flex items-center gap-1"><input type="radio" checked={form.is_header} onChange={() => set('is_header', true)} /> Induk</label>
                                    <label className="flex items-center gap-1"><input type="radio" checked={!form.is_header} onChange={() => set('is_header', false)} /> Detail</label>
                                </span>
                            )],
                            ['Saldo Normal', (
                                <span className="flex gap-4">
                                    <label className="flex items-center gap-1"><input type="radio" checked={form.saldo_normal === 'D'} onChange={() => set('saldo_normal', 'D')} /> Debit</label>
                                    <label className="flex items-center gap-1"><input type="radio" checked={form.saldo_normal === 'K'} onChange={() => set('saldo_normal', 'K')} /> Kredit</label>
                                </span>
                            )],
                            ['Mata Uang', <input value={form.mata_uang} maxLength={5} onChange={(e) => set('mata_uang', e.target.value.toUpperCase())} className={`${inp} w-[80px]`} />],
                            ['Keterangan', <input value={form.keterangan} onChange={(e) => set('keterangan', e.target.value)} className={`${inp} w-[320px]`} />],
                            ['Status', <label className="flex items-center gap-1"><input type="checkbox" checked={form.is_active} onChange={(e) => set('is_active', e.target.checked)} /> Aktif</label>],
                        ].map(([label, el]) => (
                            <div key={label} className="flex items-center gap-2">
                                <span className="w-[96px] text-right">{label} :</span>
                                {el}
                            </div>
                        ))}
                        {err && <div className="font-semibold text-[#b91c1c]">{err}</div>}
                        <div className="flex justify-end gap-2 border-t border-[#c4ceda] pt-2">
                            <button type="button" disabled={busy} onClick={save} className="win-btn flex h-[26px] items-center gap-1.5 rounded-[2px] px-3">
                                <img src={BITMAPS.simpan} alt="" className="h-4 w-4" /> Simpan
                            </button>
                            <button type="button" onClick={() => setForm(null)} className="win-btn flex h-[26px] items-center gap-1.5 rounded-[2px] px-3">
                                <img src={BITMAPS.batal} alt="" className="h-4 w-4" /> Batal
                            </button>
                        </div>
                    </div>
                )}
            </DesktopModal>

            <DesktopConfirm open={confirm} message={`Apakah akun ${selectedRow?.kode ?? ''} - ${selectedRow?.nama ?? ''} akan dihapus ?`} onYes={remove} onNo={() => setConfirm(false)} />
        </RibbonLayout>
    );
}
