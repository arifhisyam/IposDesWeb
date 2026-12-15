import React, { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import RibbonLayout from '@/Components/Desktop/RibbonLayout';
import ActionToolbar from '@/Components/Desktop/ActionToolbar';
import { BITMAPS } from '@/Components/Desktop/AssetMap';
import { rp, tgl, today } from '../Shared/money';

const inp = 'h-6 border border-[#9fb3c8] bg-white px-1';

/** Label status seperti iPos: BG belum cair dibedakan antara belum / sudah jatuh tempo. */
export const bgLabel = (r) => {
    if (r.status !== 'Pending') return r.status === 'Tolak' ? 'Ditolak' : r.status === 'Batal' ? 'Batal' : 'Cair';
    const jt = r.tgl_jatuh_tempo_bg ? String(r.tgl_jatuh_tempo_bg).slice(0, 10) : null;
    return jt && jt <= today() ? 'Jatuh Tempo' : 'Belum Jatuh Tempo';
};

/**
 * Status Pembayaran BG/Cek Hutang: ubah status BG yang belum cair menjadi Cair / Tolak / Batal
 * (beserta tanggalnya) di tabel, lalu Simpan sekaligus. Batal = kembalikan perubahan.
 */
export default function StatusBg({ rows, filters, suppliers }) {
    const { flash, errors } = usePage().props;
    const [f, setF] = useState({ supplier_id: '', nomor: '', status: '', ...filters });
    const [changes, setChanges] = useState({}); // id -> {status, tgl_cair}
    const [busy, setBusy] = useState(false);

    const cari = () => router.get('/pembelian/status-bg', f, { preserveState: true, onSuccess: () => setChanges({}) });
    const change = (r, patch) => setChanges((p) => {
        const next = { ...p, [r.id]: { status: '', tgl_cair: today(), ...p[r.id], ...patch } };
        if (!next[r.id].status) delete next[r.id];
        return next;
    });
    const updates = Object.entries(changes).map(([id, c]) => ({ id: Number(id), status: c.status, tgl_cair: c.tgl_cair }));
    const simpan = () => {
        if (!updates.length) return;
        if (!confirm(`Simpan perubahan status ${updates.length} BG/Cek?`)) return;
        setBusy(true);
        router.put('/pembelian/status-bg', { updates }, { preserveScroll: true, onSuccess: () => setChanges({}), onFinish: () => setBusy(false) });
    };
    const pending = rows.filter((r) => r.status === 'Pending');
    const total = pending.reduce((s, r) => s + Number(r.total), 0);
    const err = Object.values(errors || {})[0];

    return (
        <RibbonLayout title="Status Pembayaran BG/Cek Hutang - i P o s 4.0.9.0" initialRibbon="pembelian" activeWorkspaceTab="Status Pembayaran BG/Cek Hutang"
            shortcutHints="[F11] : Simpan, [F12] : Batal, [CTRL+END] : Keluar">
            <div className="flex flex-1 flex-col overflow-hidden bg-[#f4f7fb] p-2 text-[12px] print:bg-white"
                onKeyDown={(e) => { if (e.key === 'F11') { e.preventDefault(); simpan(); } if (e.key === 'F12') { e.preventDefault(); setChanges({}); } }}>
                <div className="space-y-1.5 pb-2 print:hidden">
                    <label className="flex items-center gap-2"><span className="w-16 text-right">Supplier :</span>
                        <select value={f.supplier_id} onChange={(e) => setF({ ...f, supplier_id: e.target.value })} className={`${inp} w-56`}>
                            <option value="">Semua</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.kode} - {s.nama}</option>)}</select>
                        <span className="ml-4">Status :</span>
                        <select value={f.status} onChange={(e) => setF({ ...f, status: e.target.value })} className={`${inp} w-40`}>
                            <option value="">Semua</option><option value="Pending">Belum Cair</option><option value="Jatuh Tempo">Jatuh Tempo</option>
                            <option value="Cair">Cair</option><option value="Tolak">Ditolak</option><option value="Batal">Batal</option></select>
                    </label>
                    <div className="flex items-center gap-2"><span className="w-16 text-right">Nomor :</span>
                        <input value={f.nomor} onChange={(e) => setF({ ...f, nomor: e.target.value })} onKeyDown={(e) => e.key === 'Enter' && cari()} className={`${inp} w-[416px]`} />
                        <button type="button" onClick={cari} className="win-btn flex h-[26px] items-center gap-1.5 rounded-[2px] px-3"><img src={BITMAPS.cari} alt="" className="h-4 w-4" />Cari</button>
                        <button type="button" title="Segarkan" onClick={() => { const n = { supplier_id: '', nomor: '', status: '' }; setF(n); router.get('/pembelian/status-bg', n, { onSuccess: () => setChanges({}) }); }}
                            className="win-btn flex h-[26px] w-[44px] items-center justify-center rounded-[2px]"><img src={BITMAPS.refresh} alt="" className="h-4 w-4" /></button>
                    </div>
                </div>
                <h2 className="hidden pb-2 text-center text-[14px] font-semibold print:block">STATUS PEMBAYARAN BG/CEK HUTANG</h2>
                {(err || flash?.success) && <div className={`mb-1 border px-2 py-1 print:hidden ${err ? 'border-red-300 bg-red-50 text-red-700' : 'border-[#bbf7d0] bg-[#f0fdf4] text-[#166534]'}`}>{err || flash.success}</div>}

                <div className="flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="w-full border-collapse">
                        <thead className="sticky top-0 bg-gradient-to-b from-white to-[#dfe8f2]"><tr>
                            {['No Transaksi', 'Nama Supplier', 'Mata Uang', 'Jumlah Bayar', 'Nomor Cek / BG', 'Jth Tempo', 'Status Lunas', 'Tgl Trs / Lunas'].map((c) => (
                                <th key={c} className="border border-[#c4d0de] px-2 py-1 font-normal">{c}</th>))}</tr></thead>
                        <tbody>
                            {rows.map((r) => {
                                const c = changes[r.id];
                                const label = bgLabel(r);
                                return (
                                    <tr key={r.id} className={`border-b border-[#e5ebf2] ${c ? 'bg-[#fff8dc]' : label === 'Jatuh Tempo' ? 'bg-[#fef2f2]' : ''}`}>
                                        <td className="px-2">{r.no_transaksi}</td>
                                        <td className="px-2">{r.supplier?.nama}</td>
                                        <td className="px-2">{r.mata_uang}</td>
                                        <td className="px-2 text-right">{rp(r.total)}</td>
                                        <td className="px-2">{r.no_bg}</td>
                                        <td className="px-2">{tgl(r.tgl_jatuh_tempo_bg)}</td>
                                        <td className="w-40 px-1">
                                            {r.status === 'Pending' ? (
                                                <select value={c?.status || ''} onChange={(e) => change(r, { status: e.target.value })} className={`${inp} w-full print:border-0`}>
                                                    <option value="">{label}</option><option value="Cair">Cair</option><option value="Tolak">Ditolak</option><option value="Batal">Batal</option>
                                                </select>
                                            ) : <span className="px-1 font-medium">{label}</span>}
                                        </td>
                                        <td className="w-36 px-1">
                                            {c ? <input type="date" value={c.tgl_cair} onChange={(e) => change(r, { tgl_cair: e.target.value })} className={`${inp} w-full`} />
                                                : <span className="px-1">{tgl(r.status === 'Pending' ? r.tanggal : r.tgl_cair)}</span>}
                                        </td>
                                    </tr>
                                );
                            })}
                            {!rows.length && <tr><td colSpan={8} className="p-3 text-center text-[#64748b]">Tidak ada data yang ditemukan.</td></tr>}
                        </tbody>
                    </table>
                </div>
                <div className="flex items-center justify-end gap-2 py-1">Total belum cair ({pending.length}) : <b className="inline-block w-40 border border-[#c4d0de] bg-[#eef2f6] px-1 text-right">{rp(total)}</b></div>
                <div className="print:hidden">
                    <ActionToolbar actions={[
                        { key: 'simpan', label: busy ? 'Menyimpan...' : `Simpan${updates.length ? ` (${updates.length})` : ''}`, shortcut: 'F11', disabled: busy || !updates.length, onClick: simpan },
                        { key: 'batal', label: 'Batal', shortcut: 'F12', disabled: !updates.length, onClick: () => setChanges({}) },
                        { key: 'cetak', label: 'Cetak', onClick: () => window.print() },
                        { key: 'tutup', label: 'Tutup', align: 'right', onClick: () => router.visit('/') },
                    ]} />
                </div>
            </div>
        </RibbonLayout>
    );
}
