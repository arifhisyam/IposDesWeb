import React, { useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import ActionToolbar from '@/Components/Desktop/ActionToolbar';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Setting Perkiraan';
const sel = 'h-[22px] w-[360px] border border-[#8e9bab] bg-white px-1 text-[12px] focus:border-[#3b82f6] focus:outline-none';

/**
 * Setting Perkiraan / pemetaan akun otomatis (Akutansi/17 s/d 21):
 * Data Item, Pembelian, Penjualan, Hutang Piutang, Lain-lain.
 */
export default function SettingAkun({ groups, accounts, can = {} }) {
    const { errors = {}, flash = {} } = usePage().props;
    const initial = useMemo(() => Object.fromEntries(groups.flatMap((g) => g.links.map((l) => [l.kunci, l.account_kode]))), [groups]);
    const [tab, setTab] = useState(groups[0]?.key);
    const [links, setLinks] = useState(initial);
    const [busy, setBusy] = useState(false);
    const dirty = JSON.stringify(links) !== JSON.stringify(initial);
    const current = groups.find((g) => g.key === tab) || groups[0];
    const err = Object.values(errors)[0];
    const nameOf = (kode) => accounts.find((a) => a.kode === kode)?.nama;

    const save = () => router.put('/akuntansi/setting-perkiraan', { links }, {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    });

    return (
        <RibbonLayout title="Setting Perkiraan - i P o s 4.0.9.0" initialRibbon="akuntansi" activeWorkspaceTab={TAB}
            shortcutHints="[F11] : Simpan, [Esc] : Batal, [CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px]"
                onKeyDown={(e) => {
                    if (e.key === 'F11') { e.preventDefault(); if (dirty && can.edit) save(); }
                    if (e.key === 'Escape') { setLinks(initial); }
                    if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(TAB); }
                }}>
                <div className="flex gap-px border-b border-[#b6c4d4] bg-[#e7edf4] px-2 pt-2">
                    {groups.map((g) => (
                        <button key={g.key} type="button" onClick={() => setTab(g.key)}
                            className={`rounded-t-[3px] border border-b-0 px-3 py-1 ${tab === g.key ? 'border-[#9fb3c8] bg-white font-semibold' : 'border-transparent text-[#334155] hover:bg-[#f5f8fb]'}`}>
                            {g.label}
                        </button>
                    ))}
                </div>

                <div className="flex-1 overflow-auto bg-white p-4">
                    <p className="mb-3 text-[#475569]">
                        Akun di bawah dipakai otomatis saat transaksi diposting ke jurnal. Akun per item (Tab Akunting di Data Item),
                        per bank dan per e-money tetap diutamakan bila diisi.
                    </p>
                    <table className="border-collapse">
                        <tbody>
                            {current?.links.map((l) => (
                                <tr key={l.kunci}>
                                    <td className="w-[300px] py-1 pr-3 text-right">{l.keterangan} :</td>
                                    <td className="py-1">
                                        <select disabled={!can.edit} value={links[l.kunci] || ''} onChange={(e) => setLinks((p) => ({ ...p, [l.kunci]: e.target.value }))} className={sel}>
                                            {!nameOf(links[l.kunci]) && <option value={links[l.kunci] || ''}>{links[l.kunci] || '- pilih -'}</option>}
                                            {accounts.map((a) => <option key={a.kode} value={a.kode}>{a.kode} - {a.nama}</option>)}
                                        </select>
                                    </td>
                                    <td className="py-1 pl-2 font-mono text-[11px] text-[#64748b]">{l.kunci}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {(err || flash.success) && (
                        <div className={`mt-3 font-semibold ${err ? 'text-[#b91c1c]' : 'text-[#166534]'}`}>{err || flash.success}</div>
                    )}
                </div>

                <ActionToolbar actions={[
                    { key: 'simpan', label: busy ? 'Menyimpan...' : 'Simpan', shortcut: 'F11', onClick: save, disabled: !dirty || busy || !can.edit },
                    { key: 'batal', onClick: () => setLinks(initial), disabled: !dirty },
                    { key: 'tutup', align: 'right', icon: BITMAPS.tutup, onClick: () => closeWorkspaceTab(TAB) },
                ]} />
            </div>
        </RibbonLayout>
    );
}
