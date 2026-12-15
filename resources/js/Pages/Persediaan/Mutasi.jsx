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
export default function Mutasi({ rows, totals, filters, warehouses, can = {} }) {
    const [f, setF] = useState(filters);
    const [selected, setSelected] = useState(null);
    const apply = (next = f) => router.get('/persediaan/mutasi', { ...next, aktif: next.aktif ? 1 : 0 }, { preserveState: true, replace: true });
    const query = new URLSearchParams({ ...f, aktif: f.aktif ? 1 : 0 }).toString();

    const kartuStok = (r) => router.visit(`/master/kartu-stok?kode=${encodeURIComponent(r.kode)}&month=${Number(f.sampai.slice(5, 7))}&year=${f.sampai.slice(0, 4)}${f.gudang ? `&warehouse_id=${f.gudang}` : ''}`);

    const columns = [
        { key: 'kode', label: 'Kode Item', width: 110 },
        { key: 'nama', label: 'Nama Item' },
        { key: 'satuan', label: 'Satuan', width: 60, align: 'center' },
        { key: 'stok_awal', label: 'Stok Awal', width: 100, align: 'right', render: (r) => n2(r.stok_awal) },
        { key: 'masuk', label: 'Masuk', width: 100, align: 'right', render: (r) => <span className="text-[#15803d]">{n2(r.masuk)}</span> },
        { key: 'keluar', label: 'Keluar', width: 100, align: 'right', render: (r) => <span className="text-[#b91c1c]">{n2(r.keluar)}</span> },
        { key: 'stok_akhir', label: 'Stok Akhir', width: 100, align: 'right', render: (r) => <b>{n2(r.stok_akhir)}</b> },
        { key: 'hpp', label: 'HPP', width: 110, align: 'right', render: (r) => n2(r.hpp) },
        { key: 'nilai_akhir', label: 'Nilai Akhir', width: 130, align: 'right', render: (r) => n2(r.nilai_akhir) },
    ];

    return (
        <RibbonLayout title="Mutasi Item - i P o s 4.0.9.0" initialRibbon="persediaan" activeWorkspaceTab={TAB}
            shortcutHints="[Enter] : Kartu Stok, [CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px]">
                <div className="flex flex-wrap items-center gap-2 px-2 py-2">
                    <label>Periode :</label>
                    <input type="date" value={f.dari} onChange={(e) => setF({ ...f, dari: e.target.value })} className={inp} />
                    <span>s/d</span>
                    <input type="date" value={f.sampai} onChange={(e) => setF({ ...f, sampai: e.target.value })} className={inp} />
                    <label className="ml-3">Gudang :</label>
                    <select value={f.gudang} onChange={(e) => setF({ ...f, gudang: e.target.value })} className={`${inp} w-[130px]`}>
                        <option value="">(Semua)</option>
                        {warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode}</option>)}
                    </select>
                    <label className="ml-3">Kata Kunci :</label>
                    <input value={f.q} onChange={(e) => setF({ ...f, q: e.target.value })} onKeyDown={(e) => e.key === 'Enter' && apply()} className={`${inp} w-[180px]`} />
                    <label className="ml-3 flex items-center gap-1"><input type="checkbox" checked={!!f.aktif} onChange={(e) => setF({ ...f, aktif: e.target.checked })} /> Hanya item yang ada stok/mutasi</label>
                    <button type="button" onClick={() => apply()} className="win-btn ml-2 flex h-[24px] items-center gap-1 rounded-[2px] px-3"><img src={BITMAPS.proses} alt="" className="h-4 w-4" /> Tampilkan</button>
                </div>
                <DataTable className="mx-px" columns={columns} rows={rows} rowKey="item_id" selectedKey={selected}
                    onSelectRow={(r) => setSelected(r.item_id)} onDoubleClickRow={kartuStok} emptyText="Tidak ada mutasi pada periode ini." />
                <div className="flex items-center justify-end gap-2 px-2 py-1">
                    {[['Stok Awal', totals.stok_awal], ['Masuk', totals.masuk], ['Keluar', totals.keluar], ['Stok Akhir', totals.stok_akhir], ['Nilai Akhir', totals.nilai_akhir]].map(([l, v]) => (
                        <React.Fragment key={l}><span>{l} :</span><b className="inline-block w-32 border border-[#c4d0de] bg-[#eef2f6] px-1 text-right">{n2(v)}</b></React.Fragment>
                    ))}
                </div>
                <ActionToolbar actions={[
                    { key: 'pilih', label: 'Kartu Stok', icon: BITMAPS.kartuStok, onClick: () => { const r = rows.find((x) => x.item_id === selected); if (r) kartuStok(r); }, disabled: !selected },
                    { key: 'cetak', label: 'Ekspor CSV', onClick: () => window.open(`/persediaan/mutasi/csv?${query}`, '_blank'), disabled: !can.print },
                    { key: 'tutup', align: 'right', onClick: () => closeWorkspaceTab(TAB) },
                ]} />
            </div>
        </RibbonLayout>
    );
}
