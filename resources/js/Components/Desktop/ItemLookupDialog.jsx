import React, { useEffect, useRef, useState } from 'react';
import DesktopModal from './DesktopModal';
import ItemBaruDialog from './ItemBaruDialog';
import { BITMAPS } from './AssetMap';

const inp = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';
const fmt = (n) => Number(n || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const COLUMNS = [
    { key: 'kode', label: 'Kode Item', width: 120 },
    { key: 'barcode', label: 'Barcode', width: 112 },
    { key: 'nama', label: 'Nama Item', width: 188 },
    { key: 'stok', label: 'Stok', width: 88, num: true },
    { key: 'satuan', label: 'Satuan', width: 75 },
    { key: 'rak', label: 'Rak', width: 75 },
    { key: 'jenis', label: 'Jenis', width: 75 },
    { key: 'harga_jual', label: 'Harga Jual', width: 125, num: true },
    { key: 'merek', label: 'Merek', width: 75 },
    { key: 'tipe', label: 'Tipe', width: 75 },
];

const FIELD_URUT = [
    { value: 'kode', label: 'Kode Item' },
    { value: 'barcode', label: 'Barcode' },
    { value: 'nama', label: 'Nama Item' },
];

/**
 * Dialog "Daftar Item" (pencarian item bertingkat) seperti iPos desktop.
 * onPick(item) menerima objek item lengkap (units, harga_pokok, is_serial, ...).
 */
export default function ItemLookupDialog({ open, onClose, onPick, warehouses = [], brands = [], defaultWarehouseId = '', initialQuery = '' }) {
    const [f, setF] = useState({ k1: '', k2: '', k3: '', supplier: '', brand_id: '', gudang: '', urut: 'kode', arah: 'asc' });
    const [rows, setRows] = useState([]);
    const [meta, setMeta] = useState({ page: 1, last: 1 });
    const [sel, setSel] = useState(0);
    const [loaded, setLoaded] = useState(false);
    const [addOpen, setAddOpen] = useState(false);
    const k1Ref = useRef(null);

    const load = async (page = 1, state = f) => {
        const p = new URLSearchParams({ ...state, page });
        try {
            const res = await fetch(`/persediaan/lookup/daftar-item?${p.toString()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            }).then((r) => r.json());
            setRows(res.data || []);
            setMeta({ page: res.current_page || 1, last: res.last_page || 1 });
            setSel(0);
        } catch {
            setRows([]);
        }
        setLoaded(true);
    };

    useEffect(() => {
        if (!open) {
            setAddOpen(false);
            return;
        }
        const state = { k1: initialQuery || '', k2: '', k3: '', supplier: '', brand_id: '', gudang: defaultWarehouseId ? String(defaultWarehouseId) : '', urut: 'kode', arah: 'asc' };
        setF(state);
        setLoaded(false);
        load(1, state);
        setTimeout(() => k1Ref.current?.focus(), 50);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const pick = (row) => {
        if (row) {
            onPick(row);
        }
    };

    useEffect(() => {
        if (!open || addOpen) {
            return undefined;
        }
        const onKey = (e) => {
            if (e.ctrlKey && e.key === 'ArrowDown') {
                e.preventDefault();
                setSel((s) => Math.min(s + 1, rows.length - 1));
            } else if (e.ctrlKey && e.key === 'ArrowUp') {
                e.preventDefault();
                setSel((s) => Math.max(s - 1, 0));
            } else if (e.key === 'Escape') {
                e.preventDefault();
                onClose?.();
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    const set = (patch, run = false) => {
        const next = { ...f, ...patch };
        setF(next);
        if (run) {
            load(1, next);
        }
    };

    const enterSearch = (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            load(1);
        }
    };

    const selected = rows[sel];

    const handleItemSaved = (item) => {
        setAddOpen(false);
        // Tampilkan item yang baru disimpan agar langsung bisa dipilih
        const next = { ...f, k1: item?.kode || f.k1, k2: '', k3: '', supplier: '', brand_id: '' };
        setF(next);
        load(1, next);
        setTimeout(() => k1Ref.current?.focus(), 50);
    };

    return (
        <>
        <DesktopModal open={open} onClose={onClose} title="Daftar Item" icon={BITMAPS.cari} widthClass="w-[1000px]">
            <div className="flex h-[600px] flex-col bg-[#f0f0f0] p-3 text-[12px]">
                <div className="space-y-[7px]">
                    <div className="flex items-center gap-2">
                        <label className="w-[98px] text-right">Kata Kunci 1 :</label>
                        <input ref={k1Ref} value={f.k1} onChange={(e) => set({ k1: e.target.value })} onKeyDown={enterSearch} className={`${inp} w-[662px]`} />
                    </div>
                    <div className="flex items-center gap-2">
                        <label className="w-[98px] text-right">Kata Kunci 2 :</label>
                        <input value={f.k2} onChange={(e) => set({ k2: e.target.value })} onKeyDown={enterSearch} className={`${inp} w-[188px]`} />
                        <span className="w-[130px]">Jenis / Satuan / Rak</span>
                        <label className="ml-[70px] w-[90px] text-right">Merek :</label>
                        <select value={f.brand_id} onChange={(e) => set({ brand_id: e.target.value }, true)} className={`${inp} w-[162px]`}>
                            <option value="" />
                            {brands.map((b) => (
                                <option key={b.id} value={b.id}>{b.nama}</option>
                            ))}
                        </select>
                    </div>
                    <div className="flex items-center gap-2">
                        <label className="w-[98px] text-right">Kata Kunci 3 :</label>
                        <input value={f.k3} onChange={(e) => set({ k3: e.target.value })} onKeyDown={enterSearch} className={`${inp} w-[188px]`} />
                        <span className="w-[130px]">Keterangan</span>
                        <label className="ml-[70px] w-[90px] text-right">Kantor/Gudang :</label>
                        <select value={f.gudang} onChange={(e) => set({ gudang: e.target.value }, true)} className={`${inp} w-[162px]`}>
                            <option value="">(Semua)</option>
                            {warehouses.map((w) => (
                                <option key={w.id} value={w.id}>{w.kode}</option>
                            ))}
                        </select>
                    </div>
                    <div className="flex items-center gap-2">
                        <label className="w-[98px] text-right">Kode Supplier :</label>
                        <input value={f.supplier} onChange={(e) => set({ supplier: e.target.value })} onKeyDown={enterSearch} className={`${inp} w-[188px]`} />
                    </div>
                    <div className="flex items-center gap-2">
                        <label className="w-[98px] text-right">Urut berdasar :</label>
                        <select value={f.urut} onChange={(e) => set({ urut: e.target.value }, true)} className={`${inp} w-[188px]`}>
                            {FIELD_URUT.map((o) => (
                                <option key={o.value} value={o.value}>{o.label}</option>
                            ))}
                        </select>
                        {['asc', 'desc'].map((dir) => (
                            <button
                                key={dir}
                                type="button"
                                onClick={() => set({ arah: dir }, true)}
                                className={`win-btn flex h-[26px] w-[32px] items-center justify-center rounded-[2px] ${f.arah === dir ? 'border-[#5b9bd5] bg-[#cde4f7]' : ''}`}
                            >
                                <img src={dir === 'asc' ? BITMAPS.sortAsc : BITMAPS.sortDesc} alt={dir} className="h-4 w-4 object-contain" />
                            </button>
                        ))}
                        <button type="button" title="Cari" onClick={() => load(1)} className="win-btn ml-3 flex h-[26px] w-[52px] items-center justify-center rounded-[2px]">
                            <img src={BITMAPS.cari} alt="Cari" className="h-4 w-4 object-contain" />
                        </button>
                        <button
                            type="button"
                            title="Segarkan"
                            onClick={() => {
                                const reset = { k1: '', k2: '', k3: '', supplier: '', brand_id: '', gudang: f.gudang, urut: 'kode', arah: 'asc' };
                                setF(reset);
                                load(1, reset);
                            }}
                            className="win-btn flex h-[26px] w-[52px] items-center justify-center rounded-[2px]"
                        >
                            <img src={BITMAPS.kembali} alt="Segarkan" className="h-4 w-4 object-contain" />
                        </button>
                        {loaded && rows.length === 0 && (
                            <span className="ml-8 font-bold text-[#111827]">Tidak ada data yang ditemukan.</span>
                        )}
                    </div>
                </div>

                <div className="mt-2 flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="border-collapse text-[12px]">
                        <thead className="sticky top-0 z-10">
                            <tr className="win-table-header">
                                <th className="w-[20px] border-b border-r border-[#cbd5e1]" />
                                {COLUMNS.map((c) => (
                                    <th key={c.key} style={{ width: c.width, minWidth: c.width }} className="border-b border-r border-[#cbd5e1] px-2 py-[3px] text-center font-normal">
                                        {c.label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r, i) => (
                                <tr
                                    key={r.id}
                                    onClick={() => setSel(i)}
                                    onDoubleClick={() => pick(r)}
                                    className={`cursor-default ${i === sel ? 'bg-[#cce4ff]' : 'hover:bg-[#eaf3ff]'}`}
                                >
                                    <td className="border-b border-r border-[#eef2f6] text-center text-[9px]">{i === sel ? '▶' : ''}</td>
                                    {COLUMNS.map((c) => (
                                        <td key={c.key} className={`whitespace-nowrap border-b border-r border-[#eef2f6] px-2 py-[2px] ${c.num ? 'text-right' : ''}`}>
                                            {c.num ? (r[c.key] === null || r[c.key] === undefined ? '' : fmt(r[c.key])) : r[c.key]}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <div className="mt-2 flex items-center gap-2">
                    <button type="button" disabled={meta.page <= 1} onClick={() => load(meta.page - 1)} className="win-btn flex h-[28px] w-[38px] items-center justify-center rounded-[2px]">
                        <img src={BITMAPS.navPrev} alt="" className="h-4 w-4 object-contain" />
                    </button>
                    <span className="w-[50px] text-center">{rows.length ? `${meta.page}/${meta.last}` : '-'}</span>
                    <button type="button" disabled={meta.page >= meta.last} onClick={() => load(meta.page + 1)} className="win-btn flex h-[28px] w-[38px] items-center justify-center rounded-[2px]">
                        <img src={BITMAPS.navNext} alt="" className="h-4 w-4 object-contain" />
                    </button>
                    <button
                        type="button"
                        onClick={() => setAddOpen(true)}
                        className="win-btn ml-2 flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"
                    >
                        <img src={BITMAPS.formTambah} alt="" className="h-4 w-4 object-contain" />
                        <span>Tambah</span>
                    </button>
                    <button
                        type="button"
                        disabled={!selected}
                        onClick={() => selected && window.alert(`${selected.kode} - ${selected.nama}\nHarga Pokok : ${fmt(selected.harga_pokok)}\nHarga Jual  : ${fmt(selected.harga_jual)}`)}
                        className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"
                    >
                        <img src={BITMAPS.formLihatHarga} alt="" className="h-4 w-4 object-contain" />
                        <span>Lihat Harga</span>
                    </button>
                    <span className="ml-1 text-[12px] text-[#334155]">Gunakan Tombol CTRL + Up/Down untuk berpindah</span>
                    <div className="ml-auto flex gap-2">
                        <button type="button" disabled={!selected} onClick={() => pick(selected)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]">
                            <img src={BITMAPS.formPilih} alt="" className="h-4 w-4 object-contain" />
                            <span>Pilih</span>
                        </button>
                        <button type="button" onClick={onClose} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]">
                            <img src={BITMAPS.tutup} alt="" className="h-4 w-4 object-contain" />
                            <span>Tutup</span>
                        </button>
                    </div>
                </div>
            </div>
        </DesktopModal>
        <ItemBaruDialog open={open && addOpen} onClose={() => setAddOpen(false)} onSaved={handleItemSaved} />
        </>
    );
}
