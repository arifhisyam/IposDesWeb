import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DataTable from '@/Components/Desktop/DataTable';
import ActionToolbar from '@/Components/Desktop/ActionToolbar';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Mutasi Item';
const inp = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] focus:border-[#3b82f6] focus:outline-none';
const n2 = (v) => Number(v || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/**
 * Kontrol Mutasi Barang (Persediaan/07): stok awal, masuk, keluar dan stok akhir per item
 * dalam periode terpilih (opsional per gudang), beserta nilai persediaan akhir.
 */
const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

export default function Mutasi({ rows, totals, filters, warehouses, jenis = [], can = {} }) {
    const [f, setF] = useState({ item_dari: '', item_sampai: '', jenis: '', urut: 'kode', arah: 'asc', ...filters });
    const [selected, setSelected] = useState(null);
    const sampai = new Date(`${f.sampai}T00:00:00`);
    const [bulan, setBulan] = useState(sampai.getMonth());
    const [tahun, setTahun] = useState(sampai.getFullYear());
    const pad = (n) => String(n).padStart(2, '0');
    const periodeOf = (b, t) => ({ dari: `${t}-${pad(b + 1)}-01`, sampai: `${t}-${pad(b + 1)}-${pad(new Date(t, b + 1, 0).getDate())}` });
    const payload = (next = f) => ({ ...next, ...periodeOf(bulan, tahun), aktif: 1 });
    const apply = (next = f) => router.get('/persediaan/mutasi', payload(next), { preserveState: true, replace: true });
    const query = new URLSearchParams(payload()).toString();
    const kartuStok = (r) => router.visit(`/master/kartu-stok?kode=${encodeURIComponent(r.kode)}&month=${bulan + 1}&year=${tahun}${f.gudang ? `&warehouse_id=${f.gudang}` : ''}`);
    const tot = (q, h) => (Number(q || 0) * Number(h || 0));

    const columns = [
        { key: 'kode', label: 'Kode Item', width: 100 },
        { key: 'nama', label: 'Nama Item' },
        { key: 'jenis', label: 'Jenis', width: 80 },
        { key: 'rak', label: 'Rak', width: 60 },
        { key: 'satuan', label: 'Satuan', width: 60, align: 'center' },
        { key: 'stok_awal', label: 'Jumlah Awal', width: 90, align: 'right', render: (r) => n2(r.stok_awal) },
        { key: 'ta', label: 'Total Awal', width: 100, align: 'right', render: (r) => n2(tot(r.stok_awal, r.hpp)) },
        { key: 'masuk', label: 'Jumlah Masuk', width: 90, align: 'right', render: (r) => n2(r.masuk) },
        { key: 'tm', label: 'Total Masuk', width: 100, align: 'right', render: (r) => n2(tot(r.masuk, r.hpp)) },
        { key: 'keluar', label: 'Jumlah Keluar', width: 90, align: 'right', render: (r) => n2(r.keluar) },
        { key: 'tk', label: 'Total Keluar', width: 100, align: 'right', render: (r) => n2(tot(r.keluar, r.hpp)) },
        { key: 'stok_akhir', label: 'Jumlah Akhir', width: 90, align: 'right', render: (r) => n2(r.stok_akhir) },
        { key: 'nilai_akhir', label: 'Total Akhir', width: 110, align: 'right', render: (r) => n2(r.nilai_akhir) },
    ];

    return (
        <RibbonLayout title="Mutasi Item - i P o s 4.0.9.0" initialRibbon="persediaan" activeWorkspaceTab={TAB}
            shortcutHints="[Enter] : Kartu Stok, [CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px]">
                <div className="flex gap-6 px-2 py-2">
                    <div className="space-y-1.5">
                        <div className="flex items-center gap-2"><label className="w-[70px] text-right">Dari Item :</label><input value={f.item_dari} onChange={(e) => setF({ ...f, item_dari: e.target.value })} className={`${inp} w-[150px]`} /><span>s/d</span><input value={f.item_sampai} onChange={(e) => setF({ ...f, item_sampai: e.target.value })} className={`${inp} w-[150px]`} /></div>
                        <div className="flex items-center gap-2"><label className="w-[70px] text-right">Gudang :</label>
                            <select value={f.gudang} onChange={(e) => setF({ ...f, gudang: e.target.value })} className={`${inp} w-[150px]`}><option value="">(Semua)</option>{warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode}</option>)}</select></div>
                        <div className="flex items-center gap-2"><label className="w-[70px] text-right">Jenis :</label>
                            <select value={f.jenis} onChange={(e) => setF({ ...f, jenis: e.target.value })} className={`${inp} w-[150px]`}><option value="" />{jenis.map((j) => <option key={j.id} value={j.id}>{j.nama}</option>)}</select></div>
                        <div className="flex items-center gap-2"><label className="w-[70px] text-right">Periode :</label>
                            <select value={bulan} onChange={(e) => setBulan(Number(e.target.value))} className={`${inp} w-[110px]`}>{BULAN.map((b, i) => <option key={b} value={i}>{b}</option>)}</select>
                            <input type="number" value={tahun} onChange={(e) => setTahun(Number(e.target.value))} className={`${inp} w-[64px]`} />
                            <label className="ml-3">Urut :</label>
                            <select value={f.urut} onChange={(e) => setF({ ...f, urut: e.target.value })} className={`${inp} w-[110px]`}><option value="kode">Kode Item</option><option value="nama">Nama Item</option></select>
                            <button type="button" title="Urut naik" onClick={() => setF({ ...f, arah: 'asc' })} className={`win-btn h-[22px] w-[26px] rounded-[2px] ${f.arah === 'asc' ? 'bg-[#cfe3fb]' : ''}`}>▲</button>
                            <button type="button" title="Urut turun" onClick={() => setF({ ...f, arah: 'desc' })} className={`win-btn h-[22px] w-[26px] rounded-[2px] ${f.arah === 'desc' ? 'bg-[#cfe3fb]' : ''}`}>▼</button></div>
                    </div>
                    <div className="space-y-2">
                        <button type="button" onClick={() => router.visit('/proses/bulanan')} className="win-btn flex h-[28px] w-[100px] items-center justify-center gap-1 rounded-[2px] font-bold text-[#b91c1c]"><img src={BITMAPS.proses} alt="" className="h-4 w-4" />Proses Bulanan</button><br />
                        <button type="button" onClick={() => apply()} className="win-btn flex h-[28px] w-[100px] items-center justify-center gap-1 rounded-[2px] font-bold text-[#b91c1c]"><img src={BITMAPS.proses} alt="" className="h-4 w-4" />Tampil Mutasi</button>
                    </div>
                </div>
                <DataTable className="mx-px" columns={columns} rows={rows} rowKey="item_id" selectedKey={selected}
                    onSelectRow={(r) => setSelected(r.item_id)} onDoubleClickRow={kartuStok} emptyText="" />
                <div className="flex items-center justify-end gap-2 px-2 py-1">
                    {[['Awal', totals.stok_awal], ['Masuk', totals.masuk], ['Keluar', totals.keluar], ['Akhir', totals.stok_akhir], ['Total Akhir', totals.nilai_akhir]].map(([l, v]) => (
                        <React.Fragment key={l}><span>{l} :</span><b className="inline-block w-28 border border-[#c4d0de] bg-[#eef2f6] px-1 text-right">{n2(v)}</b></React.Fragment>
                    ))}
                </div>
                <div className="px-3 pb-1 text-[11px]">Apabila Data Mutasi belum terhitung maka klik tombol 'PROSES BULANAN'</div>
                <ActionToolbar actions={[
                    { key: 'pilih', label: 'Kartu Stok', icon: BITMAPS.kartuStok, onClick: () => { const r = rows.find((x) => x.item_id === selected); if (r) kartuStok(r); }, disabled: !selected },
                    { key: 'cetak', label: 'Ekspor CSV', onClick: () => window.open(`/persediaan/mutasi/csv?${query}`, '_blank'), disabled: !can.print },
                    { key: 'tutup', align: 'right', onClick: () => closeWorkspaceTab(TAB) },
                ]} />
            </div>
        </RibbonLayout>
    );
}
