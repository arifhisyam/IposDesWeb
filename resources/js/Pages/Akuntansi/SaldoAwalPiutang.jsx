import React, { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import ActionToolbar from '@/Components/Desktop/ActionToolbar';
import { BITMAPS } from '@/Components/Desktop/AssetMap';
import { num, rp, tgl, today } from '../Pembelian/Shared/money';

const inp = 'h-6 border border-[#9fb3c8] bg-white px-1';
const blank = () => ({ id: null, customer_id: '', no_faktur_ref: '', tanggal: today(), jatuh_tempo: '', total: '', keterangan: '' });

/**
 * Saldo Awal Piutang (Akutansi/16): piutang pelanggan sebelum memakai aplikasi. Tiap baris menjadi
 * faktur piutang (nomor SP) yang muncul di Pembayaran Piutang dan bisa dilunasi.
 */
export default function SaldoAwalPiutang({ rows, filters = {}, nextNo, customers, can = {} }) {
    const { errors, flash } = usePage().props;
    const [f, setF] = useState(blank());
    const [sel, setSel] = useState(null);
    const [q, setQ] = useState(filters.q || '');
    const [busy, setBusy] = useState(false);
    const set = (k, v) => setF((p) => ({ ...p, [k]: v }));

    const save = () => {
        setBusy(true);
        const payload = { ...f, total: num(f.total), jatuh_tempo: f.jatuh_tempo || null };
        const opt = { preserveScroll: true, onFinish: () => setBusy(false), onSuccess: () => { setF(blank()); setSel(null); } };
        f.id ? router.put(`/akuntansi/saldo-awal-piutang/${f.id}`, payload, opt) : router.post('/akuntansi/saldo-awal-piutang', payload, opt);
    };
    const edit = (r) => setF({
        id: r.id, customer_id: r.customer_id, no_faktur_ref: r.no_faktur_ref || '', tanggal: String(r.tanggal).slice(0, 10),
        jatuh_tempo: r.jatuh_tempo ? String(r.jatuh_tempo).slice(0, 10) : '', total: Number(r.total), keterangan: r.keterangan || '',
    });
    const del = () => sel && confirm(`Hapus saldo awal piutang ${sel.no_transaksi}?`)
        && router.delete(`/akuntansi/saldo-awal-piutang/${sel.id}`, { preserveScroll: true, onSuccess: () => setSel(null) });
    const cari = () => router.get('/akuntansi/saldo-awal-piutang', { q }, { preserveState: true, replace: true });

    const totalSisa = rows.reduce((s, r) => s + Number(r.sisa_piutang), 0);
    const err = Object.values(errors || {})[0];

    return (
        <RibbonLayout title="Saldo Awal Piutang - i P o s 4.0.9.0" initialRibbon="akuntansi" activeWorkspaceTab="Saldo Awal Piutang"
            shortcutHints="[F11] : Simpan, [F12] : Hapus, [CTRL+END] : Keluar">
            <div className="flex flex-1 flex-col overflow-hidden bg-[#f4f7fb] p-2 text-[12px]"
                onKeyDown={(e) => { if (e.key === 'F11') { e.preventDefault(); save(); } if (e.key === 'F12') { e.preventDefault(); del(); } }}>
                <fieldset className="mb-2 grid grid-cols-2 gap-x-6 gap-y-1 border border-[#c4d0de] p-2">
                    <legend className="px-1 text-[#334155]">{f.id ? 'Ubah Saldo Awal Piutang' : `Saldo Awal Piutang Baru (${nextNo})`}</legend>
                    <label className="flex items-center gap-2"><span className="w-28 text-right">Pelanggan :</span>
                        <select value={f.customer_id} onChange={(e) => set('customer_id', e.target.value)} className={`${inp} w-72`}>
                            <option value="">- pilih -</option>{customers.map((c) => <option key={c.id} value={c.id}>{c.kode} - {c.nama}</option>)}
                        </select></label>
                    <label className="flex items-center gap-2"><span className="w-28 text-right">No Faktur Pelanggan :</span>
                        <input value={f.no_faktur_ref} onChange={(e) => set('no_faktur_ref', e.target.value)} className={`${inp} w-48`} /></label>
                    <label className="flex items-center gap-2"><span className="w-28 text-right">Tanggal :</span>
                        <input type="date" value={f.tanggal} onChange={(e) => set('tanggal', e.target.value)} className={`${inp} w-40`} /></label>
                    <label className="flex items-center gap-2"><span className="w-28 text-right">Jatuh Tempo :</span>
                        <input type="date" value={f.jatuh_tempo} onChange={(e) => set('jatuh_tempo', e.target.value)} className={`${inp} w-40`} /></label>
                    <label className="flex items-center gap-2"><span className="w-28 text-right">Jumlah Piutang :</span>
                        <input type="number" min="0" step="any" value={f.total} onChange={(e) => set('total', e.target.value)} className={`${inp} w-40 text-right`} /></label>
                    <label className="flex items-center gap-2"><span className="w-28 text-right">Keterangan :</span>
                        <input value={f.keterangan} onChange={(e) => set('keterangan', e.target.value)} className={`${inp} w-72`} /></label>
                </fieldset>

                {(err || flash?.success) && (
                    <div className={`mb-2 border px-2 py-1 ${err ? 'border-red-300 bg-red-50 text-red-700' : 'border-[#bbf7d0] bg-[#f0fdf4] text-[#166534]'}`}>{err || flash.success}</div>
                )}

                <div className="mb-1 flex items-center gap-2">
                    <span className="w-28 text-right">Kata Kunci :</span>
                    <input value={q} onChange={(e) => setQ(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && cari()} className={`${inp} flex-1`} />
                    <button type="button" onClick={cari} className="win-btn flex h-[26px] w-[40px] items-center justify-center rounded-[2px]"><img src={BITMAPS.cari} alt="Cari" className="h-4 w-4" /></button>
                    {!rows.length && <span className="ml-4 font-semibold">Tidak ada data yang ditemukan.</span>}
                </div>

                <div className="flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="w-full border-collapse">
                        <thead className="sticky top-0 bg-gradient-to-b from-white to-[#dfe8f2]">
                            <tr>{['No Transaksi', 'No Faktur Lama', 'Tanggal', 'Jatuh Tempo', 'Kd Pel.', 'Nama', 'Jumlah', 'Terbayar', 'Sisa Piutang', 'Keterangan'].map((c) => (
                                <th key={c} className="border border-[#c4d0de] px-2 py-1 font-normal">{c}</th>))}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} onClick={() => setSel(r)} onDoubleClick={() => edit(r)}
                                    className={`cursor-default ${sel?.id === r.id ? 'bg-[#cfe3fb]' : 'hover:bg-[#f2f7fd]'}`}>
                                    <td className="border-b border-[#e5ebf2] px-2">{r.no_transaksi}</td>
                                    <td className="border-b border-[#e5ebf2] px-2">{r.no_faktur_ref}</td>
                                    <td className="border-b border-[#e5ebf2] px-2">{tgl(r.tanggal)}</td>
                                    <td className="border-b border-[#e5ebf2] px-2">{tgl(r.jatuh_tempo)}</td>
                                    <td className="border-b border-[#e5ebf2] px-2">{r.customer?.kode}</td>
                                    <td className="border-b border-[#e5ebf2] px-2">{r.customer?.nama}</td>
                                    <td className="border-b border-[#e5ebf2] px-2 text-right">{rp(r.total)}</td>
                                    <td className="border-b border-[#e5ebf2] px-2 text-right">{rp(r.terbayar)}</td>
                                    <td className="border-b border-[#e5ebf2] px-2 text-right">{rp(r.sisa_piutang)}</td>
                                    <td className="border-b border-[#e5ebf2] px-2">{r.keterangan}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div className="flex justify-end gap-2 py-1">Total Sisa Piutang : <b className="inline-block w-40 border border-[#c4d0de] bg-[#eef2f6] px-1 text-right">{rp(totalSisa)}</b></div>

                <ActionToolbar actions={[
                    { key: 'simpan', label: busy ? 'Menyimpan...' : 'Simpan', shortcut: 'F11', disabled: busy || !(f.id ? can.edit : can.create), onClick: save },
                    { key: 'batal', label: 'Batal', onClick: () => setF(blank()) },
                    { key: 'edit', label: 'Edit', shortcut: 'Enter', disabled: !sel, onClick: () => sel && edit(sel) },
                    { key: 'hapus', label: 'Hapus', shortcut: 'F12', disabled: !sel || !can.delete, onClick: del },
                    { key: 'tutup', label: 'Tutup', align: 'right', onClick: () => closeWorkspaceTab('Saldo Awal Piutang') },
                ]} />
            </div>
        </RibbonLayout>
    );
}
