import React, { useEffect, useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import DesktopModal from '@/Components/Desktop/DesktopModal';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Kelompok User Akses';
const LEDGER = 'ledger';
const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';

/** Kelompok Akses User (Pengaturan/01, 11-16): matrix permission per grup + Akses Akun Buku Besar. */
export default function KelompokAkses({ groups, selectedId, matrix, ledger, accounts, can }) {
    const { errors = {}, flash = {} } = usePage().props;
    const group = groups.find((g) => g.id === selectedId) || null;
    const locked = Boolean(group?.is_super_admin) || !can.edit;

    const initial = useMemo(() => {
        const out = {};
        Object.entries(matrix || {}).forEach(([tab, def]) => {
            out[tab] = {};
            def.rows.forEach((r) => { out[tab][r.key] = { ...r.flags }; });
        });
        return out;
    }, [matrix]);

    const [tab, setTab] = useState('master');
    const [perms, setPerms] = useState(initial);
    const [all, setAll] = useState(Boolean(ledger?.all));
    const [slots, setSlots] = useState(ledger?.accounts || ['', '', '', '']);
    const [busy, setBusy] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [newOpen, setNewOpen] = useState(false);
    const [newGroup, setNewGroup] = useState({ code: '', name: '' });

    useEffect(() => {
        setPerms(initial);
        setAll(Boolean(ledger?.all));
        setSlots(ledger?.accounts || ['', '', '', '']);
    }, [initial, ledger]);

    useEffect(() => {
        const onKey = (e) => { if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(TAB); } };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    const err = Object.values(errors)[0];
    const toggle = (tabKey, key, col) => setPerms((p) => ({ ...p, [tabKey]: { ...p[tabKey], [key]: { ...p[tabKey][key], [col]: !p[tabKey][key][col] } } }));
    const toggleColumn = (tabKey, col, value) => setPerms((p) => {
        const rows = {};
        Object.entries(p[tabKey]).forEach(([k, f]) => { rows[k] = { ...f, [col]: value }; });

        return { ...p, [tabKey]: rows };
    });

    const save = () => {
        const permissions = {};
        Object.values(perms).forEach((rows) => Object.entries(rows).forEach(([k, f]) => { permissions[k] = f; }));
        router.put(`/pengaturan/kelompok-akses/${group.id}`, {
            name: group.name, description: group.description, permissions,
            all_ledger_accounts: all, ledger_accounts: slots.filter(Boolean),
        }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };

    const chooseGroup = (id) => router.get('/pengaturan/kelompok-akses', id ? { group: id } : {}, { preserveScroll: true });
    const def = matrix?.[tab];

    return (
        <RibbonLayout title="Kelompok User Akses - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] p-2 text-[12px] text-[#111827]">
                <div className="mb-2 flex items-center gap-2">
                    <label>Kelompok User :</label>
                    <select value={selectedId || ''} onChange={(e) => chooseGroup(e.target.value)} className={`${box} w-[220px]`}>
                        <option value="" />
                        {groups.map((g) => <option key={g.id} value={g.id}>{g.name} ({g.code})</option>)}
                    </select>
                    {can.create && <button type="button" onClick={() => setNewOpen(true)} className="win-btn h-[24px] rounded-[2px] px-3">Baru</button>}
                    {can.delete && group && !group.is_super_admin && (
                        <button type="button" onClick={() => setConfirmDelete(true)} className="win-btn h-[24px] rounded-[2px] px-3">Hapus</button>
                    )}
                    {group?.is_super_admin && <span className="text-[#475569]">Administrator memiliki akses penuh dan tidak dapat diubah.</span>}
                </div>

                {(err || flash.success) && (
                    <div className={`mb-2 rounded-[2px] border px-2 py-1 ${err ? 'border-[#fca5a5] bg-[#fef2f2] text-[#991b1b]' : 'border-[#86efac] bg-[#f0fdf4] text-[#166534]'}`}>
                        {String(err || flash.success)}
                    </div>
                )}

                <div className="flex min-h-0 flex-1 gap-1">
                    <div className="flex w-[162px] shrink-0 flex-col gap-px">
                        {Object.entries(matrix || {}).map(([k, d]) => (
                            <button key={k} type="button" onClick={() => setTab(k)}
                                className={`border border-[#b6c4d4] px-2 py-1.5 text-left ${tab === k ? 'bg-white' : 'bg-[#e1e7ee] hover:bg-[#eef3f8]'}`}>{d.label}</button>
                        ))}
                        {matrix && (
                            <button type="button" onClick={() => setTab(LEDGER)}
                                className={`border border-[#b6c4d4] px-2 py-1.5 text-left ${tab === LEDGER ? 'bg-white' : 'bg-[#e1e7ee] hover:bg-[#eef3f8]'}`}>Akses Akun Buku Besar</button>
                        )}
                    </div>

                    <div className="min-w-0 flex-1 overflow-auto border border-[#b6c4d4] bg-white">
                        {!group && <div className="p-4 text-[#64748b]">Pilih Kelompok User terlebih dahulu.</div>}

                        {group && tab !== LEDGER && def && (
                            <table className="w-full border-collapse text-[12px]">
                                <thead className="sticky top-0">
                                    <tr className="win-table-header">
                                        <th className="border border-[#cbd5e1] px-2 py-1 text-center font-normal">Modul</th>
                                        {Object.entries(def.columns).map(([col, label]) => (
                                            <th key={col} className="w-[90px] border border-[#cbd5e1] px-1 py-1 text-center font-normal">
                                                <label className="flex items-center justify-center gap-1" title="Centang semua">
                                                    {!locked && <input type="checkbox" onChange={(e) => toggleColumn(tab, col, e.target.checked)}
                                                        checked={Object.values(perms[tab] || {}).every((f) => f[col])} />}
                                                    {label}
                                                </label>
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {def.rows.map((r) => (
                                        <tr key={r.key} className="hover:bg-[#f1f6fc]">
                                            <td className="border border-[#e2e8f0] px-2 py-1">{r.label}</td>
                                            {Object.keys(def.columns).map((col) => (
                                                <td key={col} className="border border-[#e2e8f0] text-center">
                                                    <input type="checkbox" disabled={locked} checked={Boolean(perms[tab]?.[r.key]?.[col])} onChange={() => toggle(tab, r.key, col)} />
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}

                        {group && tab === LEDGER && (
                            <div className="space-y-3 p-4">
                                <label className="flex items-start gap-2">
                                    <span className="w-[170px] text-right">Bisa Akses Semua akun pada buku besar :</span>
                                    <input type="checkbox" disabled={locked} checked={group.is_super_admin || all} onChange={(e) => setAll(e.target.checked)} />
                                    <span>Jika dicentang maka user dapat mengakses semua akun buku besar.</span>
                                </label>
                                {slots.map((val, i) => (
                                    <div key={i} className="flex items-center gap-2">
                                        <label className="w-[170px] text-right">Akun Akses {i + 1} :</label>
                                        <select disabled={locked || all} value={val} className={`${box} w-[360px]`}
                                            onChange={(e) => setSlots((s) => s.map((x, j) => (j === i ? e.target.value : x)))}>
                                            <option value="" />
                                            {accounts.map((a) => <option key={a.kode} value={a.kode}>{a.kode} - {a.nama}</option>)}
                                        </select>
                                    </div>
                                ))}
                                <p className="pl-[178px] text-[11px] text-[#475569]">Akun turunan dari akun yang dipilih ikut diizinkan. Berlaku pada Kas Masuk/Keluar/Transfer, Jurnal Umum, dan laporan buku besar.</p>
                            </div>
                        )}
                    </div>
                </div>

                <div className="mt-2 flex justify-end gap-2">
                    <button type="button" disabled={!group || locked || busy} onClick={save} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]">
                        <img src={BITMAPS.simpan} alt="" className="h-4 w-4" />{busy ? 'Menyimpan...' : 'Simpan'}
                    </button>
                    <button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]">
                        <img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup
                    </button>
                </div>
            </div>

            <DesktopConfirm open={confirmDelete} message={`Hapus kelompok ${group?.name}?`}
                onNo={() => setConfirmDelete(false)}
                onYes={() => { setConfirmDelete(false); router.delete(`/pengaturan/kelompok-akses/${group.id}`); }} />

            <DesktopModal open={newOpen} onClose={() => setNewOpen(false)} title="Kelompok User Baru" widthClass="w-[380px]">
                <form className="space-y-2 p-3" onSubmit={(e) => { e.preventDefault(); router.post('/pengaturan/kelompok-akses', newGroup, { onSuccess: () => { setNewOpen(false); setNewGroup({ code: '', name: '' }); } }); }}>
                    <div className="flex items-center gap-2"><label className="w-[80px] text-right">Kode :</label><input className={`${box} flex-1 uppercase`} value={newGroup.code} onChange={(e) => setNewGroup({ ...newGroup, code: e.target.value })} /></div>
                    <div className="flex items-center gap-2"><label className="w-[80px] text-right">Nama :</label><input className={`${box} flex-1`} value={newGroup.name} onChange={(e) => setNewGroup({ ...newGroup, name: e.target.value })} /></div>
                    {(errors.code || errors.name) && <div className="text-[11px] text-[#b91c1c]">{errors.code || errors.name}</div>}
                    <div className="flex justify-end gap-2 pt-1">
                        <button type="submit" className="win-btn h-[26px] rounded-[2px] px-4">Simpan</button>
                        <button type="button" onClick={() => setNewOpen(false)} className="win-btn h-[26px] rounded-[2px] px-4">Batal</button>
                    </div>
                </form>
            </DesktopModal>
        </RibbonLayout>
    );
}
