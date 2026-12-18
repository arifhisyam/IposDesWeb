import React, { useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import DataTable from '@/Components/Desktop/DataTable';
import ActionToolbar from '@/Components/Desktop/ActionToolbar';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Stok Minimum';
const inp = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] focus:border-[#3b82f6] focus:outline-none';
const n2 = (v) => Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });

/**
 * Monitoring Stok Minimum (Persediaan/06): item yang stoknya <= stok minimum per gudang,
 * siap diekspor (CSV) atau dijadikan rencana Pesanan Pembelian.
 */
export default function StokMinimum({ rows, filters, warehouses, jenis = [], suppliers = [], can = {} }) {
    const [f, setF] = useState({ gudang: '', q: '', item_dari: '', item_sampai: '', jenis: '', supplier: '', urut: 'kode', arah: 'asc', ...filters });
    const [checked, setChecked] = useState({});
    const [selected, setSelected] = useState(null);
    const keyOf = (r) => `${r.item_id}:${r.warehouse_id}`;
    const data = useMemo(() => rows.map((r) => ({ ...r, key: keyOf(r) })), [rows]);
    const picked = data.filter((r) => checked[r.key]);

    const apply = (next = f) => router.get('/persediaan/stok-minimum', next, { preserveState: true, replace: true });
    const query = new URLSearchParams(Object.entries(f).filter(([, v]) => v !== '' && v !== null)).toString();

    const buatPo = () => {
        const list = picked.length ? picked : data;
        if (!list.length) return;
        const gudangs = [...new Set(list.map((r) => r.warehouse_id))];
        const suppliers = [...new Set(list.map((r) => r.supplier_id).filter(Boolean))];
        router.visit('/pembelian/po/baru', {
            data: {
                warehouse_id: gudangs.length === 1 ? gudangs[0] : '',
                supplier_id: suppliers.length === 1 ? suppliers[0] : '',
                items: list.map((r) => ({ item_id: r.item_id, qty: r.saran_pesan || r.kurang || 1 })),
            },
        });
    };

    const allChecked = data.length > 0 && picked.length === data.length;
    const columns = [
        {
            key: 'pilih', label: <input type="checkbox" checked={allChecked} onChange={(e) => setChecked(e.target.checked ? Object.fromEntries(data.map((r) => [r.key, true])) : {})} />,
            width: 28, align: 'center', sortable: false,
            render: (r) => <input type="checkbox" checked={!!checked[r.key]} onClick={(e) => e.stopPropagation()} onChange={(e) => setChecked((p) => ({ ...p, [r.key]: e.target.checked }))} />,
        },
        { key: 'kode', label: 'Kode Item', width: 110 },
        { key: 'nama', label: 'Nama Item' },
        { key: 'jenis', label: 'Jenis', width: 90 },
        { key: 'gudang', label: 'Gudang', width: 70, align: 'center' },
        { key: 'satuan', label: 'Satuan', width: 60, align: 'center' },
        { key: 'stok', label: 'Stok', width: 80, align: 'right', render: (r) => <span className={r.stok <= 0 ? 'font-semibold text-[#b91c1c]' : ''}>{n2(r.stok)}</span> },
        { key: 'stok_minimum', label: 'Stok Min', width: 80, align: 'right', render: (r) => n2(r.stok_minimum) },
        { key: 'stok_maksimum', label: 'Stok Max', width: 80, align: 'right', render: (r) => n2(r.stok_maksimum) },
        { key: 'kurang', label: 'Kurang', width: 80, align: 'right', render: (r) => n2(r.kurang) },
        { key: 'saran_pesan', label: 'Saran Pesan', width: 90, align: 'right', render: (r) => <b>{n2(r.saran_pesan)}</b> },
        { key: 'supplier', label: 'Supplier Utama', width: 180 },
    ];

    return (
        <RibbonLayout title="Stok Minimum - i P o s 4.0.9.0" initialRibbon="persediaan" activeWorkspaceTab={TAB}
            shortcutHints="[F5] : Cari, [CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px]">
                <div className="flex gap-6 px-2 py-2">
                    <div className="space-y-1.5">
                        <div className="flex items-center gap-2"><label className="w-[80px] text-right">Dari Item :</label><input value={f.item_dari} onChange={(e) => setF({ ...f, item_dari: e.target.value })} className={`${inp} w-[150px]`} /><span>s/d</span><input value={f.item_sampai} onChange={(e) => setF({ ...f, item_sampai: e.target.value })} className={`${inp} w-[150px]`} /></div>
                        <div className="flex items-center gap-2"><label className="w-[80px] text-right">Jenis :</label><select value={f.jenis} onChange={(e) => setF({ ...f, jenis: e.target.value })} className={`${inp} w-[150px]`}><option value="" />{jenis.map((j) => <option key={j.id} value={j.id}>{j.nama}</option>)}</select></div>
                        <div className="flex items-center gap-2"><label className="w-[80px] text-right">Supplier :</label><select value={f.supplier} onChange={(e) => setF({ ...f, supplier: e.target.value })} className={`${inp} w-[150px]`}><option value="" />{suppliers.map((x) => <option key={x.id} value={x.id}>{x.nama}</option>)}</select></div>
                        <div className="flex items-center gap-2"><label className="w-[80px] text-right">Dept./Gudang :</label><select value={f.gudang} onChange={(e) => setF({ ...f, gudang: e.target.value })} className={`${inp} w-[150px]`}><option value="">(Semua)</option>{warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode}</option>)}</select>
                            <label className="ml-3">Urut Berdasar :</label>
                            <select value={f.urut} onChange={(e) => setF({ ...f, urut: e.target.value })} className={`${inp} w-[110px]`}><option value="kode">Kode Item</option><option value="nama">Nama Item</option></select>
                            <button type="button" title="Urut naik" onClick={() => setF({ ...f, arah: 'asc' })} className={`win-btn h-[22px] w-[26px] rounded-[2px] ${f.arah === 'asc' ? 'bg-[#cfe3fb]' : ''}`}>▲</button>
                            <button type="button" title="Urut turun" onClick={() => setF({ ...f, arah: 'desc' })} className={`win-btn h-[22px] w-[26px] rounded-[2px] ${f.arah === 'desc' ? 'bg-[#cfe3fb]' : ''}`}>▼</button></div>
                    </div>
                    <div><button type="button" onClick={() => apply()} className="win-btn flex h-[32px] w-[90px] items-center justify-center gap-1 rounded-[2px] font-bold text-[#b91c1c]"><img src={BITMAPS.proses} alt="" className="h-4 w-4" />Proses</button></div>
                    <span className="ml-auto self-end font-bold">{data.length ? `${data.length} item di bawah stok minimum${picked.length ? `, ${picked.length} dipilih` : ''}` : 'Tidak ada data yang ditemukan.'}</span>
                </div>
                <DataTable className="mx-px" columns={columns} rows={data} rowKey="key" selectedKey={selected} onSelectRow={(r) => setSelected(r.key)}
                    emptyText="" />
                <ActionToolbar actions={[
                    { key: 'proses', label: picked.length ? `Buat PO (${picked.length} item)` : 'Buat PO (semua)', icon: BITMAPS.pembelian, onClick: buatPo, disabled: !data.length || !can.po },
                    { key: 'cetak', label: 'Ekspor CSV', onClick: () => window.open(`/persediaan/stok-minimum/csv?${query}`, '_blank'), disabled: !can.print },
                    { key: 'tutup', align: 'right', onClick: () => closeWorkspaceTab(TAB) },
                ]} />
            </div>
        </RibbonLayout>
    );
}
