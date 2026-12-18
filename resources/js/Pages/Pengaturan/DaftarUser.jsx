import React, { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import DesktopModal from '@/Components/Desktop/DesktopModal';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Daftar User';
const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';
const EMPTY = { username: '', name: '', location_code: 'UTM', user_group_id: '', is_active: true, login_gudang_mode: 'TERBATAS', login_shift: false, password: '' };

/** Daftar User (Pengaturan/02): tambah, ubah, reset password, nonaktifkan, hapus. */
export default function DaftarUser({ users, groups, locations, can }) {
    const { flash = {}, errors: pageErrors = {} } = usePage().props;
    const [selected, setSelected] = useState(null);
    const [editing, setEditing] = useState(null); // null | 'new' | user
    const [resetFor, setResetFor] = useState(null);
    const [konfirmasi, setKonfirmasi] = useState('');
    const [newPass, setNewPass] = useState('');
    const [confirmDel, setConfirmDel] = useState(false);
    const form = useForm(EMPTY);

    const openNew = () => { form.setData({ ...EMPTY, user_group_id: groups[0]?.id || '' }); form.clearErrors(); setEditing('new'); };
    const openEdit = (u) => { form.setData({ username: u.username, name: u.name, location_code: u.location_code, user_group_id: u.user_group_id, is_active: u.is_active, login_gudang_mode: u.login_gudang_mode || 'TERBATAS', login_shift: !!u.login_shift, password: '' }); form.clearErrors(); setEditing(u); };

    const submit = (e) => {
        e.preventDefault();
        if ((form.data.password || konfirmasi) && form.data.password !== konfirmasi) { window.alert('Konfirmasi password tidak sama dengan Password.'); return; }
        const opts = { preserveScroll: true, onSuccess: () => { setEditing(null); setKonfirmasi(''); } };
        if (editing === 'new') { form.post('/pengaturan/user', opts); } else { form.put(`/pengaturan/user/${editing.id}`, opts); }
    };

    const current = users.find((u) => u.id === selected);
    const listErr = pageErrors.user || pageErrors.user_group_id || pageErrors.is_active;

    return (
        <RibbonLayout title="Daftar User - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <div className="w-[760px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.userSmall} alt="" className="h-4 w-4 object-contain" /><span>Daftar User</span></div>
                    <div className="p-2">
                        {(listErr || flash.success) && (
                            <div className={`mb-2 border px-2 py-1 ${listErr ? 'border-[#fca5a5] bg-[#fef2f2] text-[#991b1b]' : 'border-[#86efac] bg-[#f0fdf4] text-[#166534]'}`}>{String(listErr || flash.success)}</div>
                        )}
                        <div className="h-[320px] overflow-auto border border-[#b6c4d4] bg-white">
                            <table className="w-full border-collapse">
                                <thead className="sticky top-0"><tr className="win-table-header">
                                    {['User ID', 'Nama User', 'Kantor/Gudang', 'Akses', 'Status', 'Login Terakhir'].map((h) => <th key={h} className="border border-[#cbd5e1] px-2 py-1 text-center font-normal">{h}</th>)}
                                </tr></thead>
                                <tbody>
                                    {users.map((u) => (
                                        <tr key={u.id} onClick={() => setSelected(u.id)} onDoubleClick={() => can.edit && openEdit(u)}
                                            className={`cursor-default ${selected === u.id ? 'bg-[#cfe3f8]' : 'hover:bg-[#f1f6fc]'}`}>
                                            <td className="border border-[#e2e8f0] px-2 py-1 uppercase">{u.username}</td>
                                            <td className="border border-[#e2e8f0] px-2">{u.name}</td>
                                            <td className="border border-[#e2e8f0] px-2">{u.location_code}</td>
                                            <td className="border border-[#e2e8f0] px-2 uppercase">{u.group}</td>
                                            <td className="border border-[#e2e8f0] px-2">{u.is_active ? 'Aktif' : <span className="text-[#b91c1c]">Nonaktif</span>}</td>
                                            <td className="border border-[#e2e8f0] px-2">{u.last_login_at || '-'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div className="mt-2 flex items-center gap-2">
                            {can.create && <button type="button" onClick={openNew} className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"><img src={BITMAPS.tambah} alt="" className="h-4 w-4" />Baru</button>}
                            {can.edit && <button type="button" disabled={!current} onClick={() => openEdit(current)} className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"><img src={BITMAPS.edit} alt="" className="h-4 w-4" />Edit</button>}
                            {can.edit && <button type="button" disabled={!current} onClick={() => { setResetFor(current); setNewPass(''); }} className="win-btn h-[28px] rounded-[2px] px-3">Reset Password</button>}
                            {can.delete && <button type="button" disabled={!current} onClick={() => setConfirmDel(true)} className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"><img src={BITMAPS.hapus} alt="" className="h-4 w-4" />Hapus</button>}
                            <button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn ml-auto flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button>
                        </div>
                    </div>
                </div>
            </div>

            <DesktopModal open={Boolean(editing)} onClose={() => setEditing(null)} title="Tambah / Edit User" icon={BITMAPS.userSmall} widthClass="w-[440px]">
                <form onSubmit={submit} className="space-y-2 p-3">
                    {[['username', 'User ID'], ['name', 'Nama User']].map(([f, l]) => (
                        <div key={f}><div className="flex items-center gap-2"><label className="w-[110px] text-right">{l} :</label>
                            <input className={`${box} flex-1`} value={form.data[f]} onChange={(e) => form.setData(f, e.target.value)} /></div>
                            {form.errors[f] && <div className="pl-[118px] text-[11px] text-[#b91c1c]">{form.errors[f]}</div>}</div>
                    ))}
                    <div className="flex items-start gap-2"><label className="w-[110px] pt-0.5 text-right">Login Gudang/Dept. :</label>
                        <div className="space-y-0.5">
                            {[['TERBATAS', 'Terbatas dari hak akses user.'], ['UMUM', 'Sesuai dari Pengaturan Umum.']].map(([v, l]) => (
                                <label key={v} className="flex items-center gap-1.5"><input type="radio" checked={form.data.login_gudang_mode === v} onChange={() => form.setData('login_gudang_mode', v)} />{l}</label>
                            ))}
                        </div></div>
                    <div className="flex items-center gap-2"><label className="w-[110px] text-right">Akses Gudang/Dept. :</label>
                        <select className={`${box} flex-1`} value={form.data.location_code} onChange={(e) => form.setData('location_code', e.target.value)}>
                            {locations.map((l) => <option key={l}>{l}</option>)}
                        </select></div>
                    <div><div className="flex items-center gap-2"><label className="w-[110px] text-right">Kelompok User :</label>
                        <select className={`${box} flex-1`} value={form.data.user_group_id} onChange={(e) => form.setData('user_group_id', e.target.value)}>
                            {groups.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
                        </select></div>{form.errors.user_group_id && <div className="pl-[118px] text-[11px] text-[#b91c1c]">{form.errors.user_group_id}</div>}</div>
                    <div className="flex items-center gap-2"><label className="w-[110px] text-right">Login dengan shift :</label>
                        <label className="flex items-center gap-1.5"><input type="checkbox" checked={!!form.data.login_shift} onChange={(e) => form.setData('login_shift', e.target.checked)} />Saat login tampil pilihan shift.</label></div>
                    <div><div className="flex items-center gap-2"><label className="w-[110px] text-right">Password :</label>
                        <input type="password" autoComplete="new-password" className={`${box} flex-1`} value={form.data.password} placeholder={editing === 'new' ? '' : '(kosongkan jika tidak diubah)'} onChange={(e) => form.setData('password', e.target.value)} /></div>
                        {form.errors.password && <div className="pl-[118px] text-[11px] text-[#b91c1c]">{form.errors.password}</div>}</div>
                    <div className="flex items-center gap-2"><label className="w-[110px] text-right">Konfirmasi :</label>
                        <input type="password" autoComplete="new-password" className={`${box} flex-1`} value={konfirmasi} onChange={(e) => setKonfirmasi(e.target.value)} /></div>
                    <div><div className="flex items-center gap-2"><label className="w-[110px] text-right">Status Aktif :</label>
                        <input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} /><span className="text-[11px] text-[#475569]">User nonaktif tidak bisa login.</span></div>
                        {form.errors.is_active && <div className="pl-[118px] text-[11px] text-[#b91c1c]">{form.errors.is_active}</div>}</div>
                    <div className="flex justify-end gap-2 pt-1">
                        <button type="submit" disabled={form.processing} className="win-btn flex h-[28px] w-[100px] items-center justify-center gap-1.5 rounded-[2px]"><img src={BITMAPS.simpan} alt="" className="h-4 w-4" />Simpan</button>
                        <button type="button" onClick={() => setEditing(null)} className="win-btn flex h-[28px] w-[100px] items-center justify-center gap-1.5 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Batal</button>
                    </div>
                </form>
            </DesktopModal>

            <DesktopModal open={Boolean(resetFor)} onClose={() => setResetFor(null)} title={`Reset Password - ${resetFor?.username || ''}`} widthClass="w-[380px]">
                <form className="space-y-2 p-3" onSubmit={(e) => { e.preventDefault(); router.put(`/pengaturan/user/${resetFor.id}/reset-password`, { password: newPass }, { preserveScroll: true, onSuccess: () => setResetFor(null) }); }}>
                    <div className="flex items-center gap-2"><label className="w-[110px] text-right">Password Baru :</label>
                        <input type="password" autoComplete="new-password" className={`${box} flex-1`} value={newPass} onChange={(e) => setNewPass(e.target.value)} /></div>
                    {pageErrors.password && <div className="pl-[118px] text-[11px] text-[#b91c1c]">{pageErrors.password}</div>}
                    <div className="flex justify-end gap-2"><button type="submit" disabled={newPass.length < 4} className="win-btn h-[26px] rounded-[2px] px-4">Reset</button>
                        <button type="button" onClick={() => setResetFor(null)} className="win-btn h-[26px] rounded-[2px] px-4">Batal</button></div>
                </form>
            </DesktopModal>

            <DesktopConfirm open={confirmDel} message={`Hapus user ${current?.username}?`} onNo={() => setConfirmDel(false)}
                onYes={() => { setConfirmDel(false); router.delete(`/pengaturan/user/${current.id}`, { preserveScroll: true }); }} />
        </RibbonLayout>
    );
}
