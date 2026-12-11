import React, { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import DesktopModal from '@/Components/Desktop/DesktopModal';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Customer Display';
const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';
const EMPTY = { nama: '', tipe: 'web_serial', baudrate: 9600, template: 'generic', baris: 2, kolom: 20 };

/** Kirim teks uji ke Customer Display lewat Web Serial (Chrome/Edge). */
async function testSerial(d, lines) {
    if (!('serial' in navigator)) { throw new Error('Browser ini tidak mendukung Web Serial. Gunakan Chrome atau Edge.'); }
    const port = await navigator.serial.requestPort();
    await port.open({ baudRate: Number(d.baudrate) || 9600 });
    const writer = port.writable.getWriter();
    const pad = (t) => String(t || '').slice(0, d.kolom).padEnd(d.kolom, ' ');
    const text = d.template === 'vfd_cd5220'
        ? `\x1B\x40\x1B\x51\x41${pad(lines[0])}\r\x1B\x51\x42${pad(lines[1])}\r`
        : `${pad(lines[0])}\r\n${pad(lines[1])}\r\n`;
    await writer.write(new TextEncoder().encode(text));
    writer.releaseLock();
    await port.close();
}

/** Customer Display (Pengaturan/21): daftar tipe display (Web Serial atau Dual-Screen Browser) + pesan layar. */
export default function CustomerDisplay({ displays, messages, options }) {
    const { flash = {}, errors: pageErrors = {} } = usePage().props;
    const [selected, setSelected] = useState(null);
    const [editing, setEditing] = useState(null);
    const [confirmDel, setConfirmDel] = useState(false);
    const [testMsg, setTestMsg] = useState('');
    const form = useForm(EMPTY);
    const msg = useForm(messages);
    const cur = displays.find((x) => x.id === selected);

    const open = (d) => {
        form.setData(d ? { nama: d.nama, tipe: d.tipe, baudrate: d.baudrate || 9600, template: d.template, baris: d.baris, kolom: d.kolom } : EMPTY);
        form.clearErrors();
        setEditing(d || 'new');
    };
    const submit = (e) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') { form.post('/pengaturan/customer-display', opts); } else { form.put(`/pengaturan/customer-display/${editing.id}`, opts); }
    };
    const test = async () => {
        setTestMsg('');
        try {
            if (cur.tipe === 'dual_screen') { setTestMsg('Dual-Screen: buka terminal Kasir di jendela kedua pada monitor pelanggan.'); return; }
            await testSerial(cur, [msg.data.display_welcome_1, msg.data.display_welcome_2]);
            setTestMsg('Teks uji terkirim ke Customer Display.');
        } catch (err) { setTestMsg(String(err.message || err)); }
    };
    const err = (k) => form.errors[k] && <div className="pl-[118px] text-[11px] text-[#b91c1c]">{form.errors[k]}</div>;

    return (
        <RibbonLayout title="Customer Display - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <div className="w-[760px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.monitor} alt="" className="h-4 w-4 object-contain" /><span>Customer Display</span></div>
                    <div className="space-y-3 p-3">
                        {(flash.success || testMsg || Object.keys(pageErrors).length > 0) && <div className="border border-[#b6c4d4] bg-white px-2 py-1">{Object.values(pageErrors)[0] || testMsg || flash.success}</div>}
                        <div className="h-[170px] overflow-auto border border-[#b6c4d4] bg-white">
                            <table className="w-full border-collapse">
                                <thead className="sticky top-0">
                                    <tr className="win-table-header">{['Aktif', 'Nama Alat', 'Tipe', 'Baudrate', 'Template', 'Layar'].map((h) => <th key={h} className="border border-[#cbd5e1] px-2 py-1 text-left font-normal">{h}</th>)}</tr>
                                </thead>
                                <tbody>
                                    {displays.map((d) => (
                                        <tr key={d.id} onClick={() => setSelected(d.id)} onDoubleClick={() => open(d)} className={selected === d.id ? 'bg-[#cfe3f8]' : 'hover:bg-[#f1f6fc]'}>
                                            <td className="border border-[#e2e8f0] px-2 text-center">{d.is_active ? '✔' : ''}</td>
                                            <td className="border border-[#e2e8f0] px-2">{d.nama}</td>
                                            <td className="border border-[#e2e8f0] px-2">{options.tipe[d.tipe]}</td>
                                            <td className="border border-[#e2e8f0] px-2">{d.baudrate || '-'}</td>
                                            <td className="border border-[#e2e8f0] px-2">{d.tipe === 'web_serial' ? options.template[d.template] : '-'}</td>
                                            <td className="border border-[#e2e8f0] px-2">{d.baris} x {d.kolom}</td>
                                        </tr>
                                    ))}
                                    {displays.length === 0 && <tr><td colSpan={6} className="p-3 text-center text-[#64748b]">Belum ada Customer Display.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                        <div className="flex gap-2">
                            <button type="button" onClick={() => open(null)} className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"><img src={BITMAPS.tambah} alt="" className="h-4 w-4" />Tambah</button>
                            <button type="button" disabled={!cur} onClick={() => open(cur)} className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"><img src={BITMAPS.edit} alt="" className="h-4 w-4" />Edit</button>
                            <button type="button" disabled={!cur || cur.is_active} onClick={() => router.post(`/pengaturan/customer-display/${cur.id}/aktif`, {}, { preserveScroll: true })} className="win-btn h-[28px] rounded-[2px] px-3">Jadikan Aktif</button>
                            <button type="button" disabled={!cur} onClick={test} className="win-btn h-[28px] rounded-[2px] px-3">Test</button>
                            <button type="button" disabled={!cur} onClick={() => setConfirmDel(true)} className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"><img src={BITMAPS.hapus} alt="" className="h-4 w-4" />Hapus</button>
                        </div>
                        <form onSubmit={(e) => { e.preventDefault(); msg.post('/pengaturan/customer-display/pesan', { preserveScroll: true }); }} className="grid grid-cols-2 gap-x-4 gap-y-1 border border-[#b6c4d4] bg-white p-3">
                            <div className="font-semibold">Text Selamat Datang</div><div className="font-semibold">Text Terima Kasih</div>
                            {[['display_welcome_1', 'Baris 1'], ['display_thanks_1', 'Baris 1'], ['display_welcome_2', 'Baris 2'], ['display_thanks_2', 'Baris 2']].map(([k, l]) => (
                                <div key={k} className="flex items-center gap-2"><label className="w-[50px] text-right">{l} :</label><input maxLength={40} className={`${box} flex-1`} value={msg.data[k] || ''} onChange={(e) => msg.setData(k, e.target.value)} /></div>
                            ))}
                            <div className="col-span-2 flex justify-end"><button type="submit" disabled={msg.processing} className="win-btn flex h-[26px] items-center gap-2 rounded-[2px] px-4"><img src={BITMAPS.simpan} alt="" className="h-4 w-4" />Simpan Pesan</button></div>
                        </form>
                        <div className="flex justify-end"><button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button></div>
                    </div>
                </div>
            </div>

            <DesktopModal open={Boolean(editing)} onClose={() => setEditing(null)} title={editing === 'new' ? 'Tambah Customer Display' : 'Ubah Customer Display'} icon={BITMAPS.monitor} widthClass="w-[440px]">
                <form onSubmit={submit} className="space-y-2 p-3">
                    <div><div className="flex items-center gap-2"><label className="w-[110px] text-right">Nama Alat :</label><input className={`${box} flex-1`} value={form.data.nama} onChange={(e) => form.setData('nama', e.target.value)} /></div>{err('nama')}</div>
                    <div className="flex items-center gap-2"><label className="w-[110px] text-right">Tipe :</label>
                        <select className={`${box} flex-1`} value={form.data.tipe} onChange={(e) => form.setData('tipe', e.target.value)}>{Object.entries(options.tipe).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></div>
                    {form.data.tipe === 'web_serial' && (
                        <>
                            <div><div className="flex items-center gap-2"><label className="w-[110px] text-right">Baudrate :</label>
                                <select className={`${box} flex-1`} value={form.data.baudrate} onChange={(e) => form.setData('baudrate', Number(e.target.value))}>{options.baudrate.map((b) => <option key={b}>{b}</option>)}</select></div>{err('baudrate')}</div>
                            <div className="flex items-center gap-2"><label className="w-[110px] text-right">Template :</label>
                                <select className={`${box} flex-1`} value={form.data.template} onChange={(e) => form.setData('template', e.target.value)}>{Object.entries(options.template).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></div>
                        </>
                    )}
                    <div className="flex items-center gap-2"><label className="w-[110px] text-right">Baris x Kolom :</label>
                        <input type="number" min="1" max="4" className={`${box} w-[60px] text-right`} value={form.data.baris} onChange={(e) => form.setData('baris', e.target.value)} /><span>x</span>
                        <input type="number" min="8" max="40" className={`${box} w-[60px] text-right`} value={form.data.kolom} onChange={(e) => form.setData('kolom', e.target.value)} /></div>
                    <div className="flex justify-end gap-2 pt-1">
                        <button type="submit" disabled={form.processing} className="win-btn flex h-[28px] w-[100px] items-center justify-center gap-1.5 rounded-[2px]"><img src={BITMAPS.simpan} alt="" className="h-4 w-4" />Simpan</button>
                        <button type="button" onClick={() => setEditing(null)} className="win-btn flex h-[28px] w-[100px] items-center justify-center gap-1.5 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button>
                    </div>
                </form>
            </DesktopModal>
            <DesktopConfirm open={confirmDel} message={`Hapus Customer Display ${cur?.nama}?`} onNo={() => setConfirmDel(false)} onYes={() => { setConfirmDel(false); router.delete(`/pengaturan/customer-display/${cur.id}`, { preserveScroll: true }); }} />
        </RibbonLayout>
    );
}
