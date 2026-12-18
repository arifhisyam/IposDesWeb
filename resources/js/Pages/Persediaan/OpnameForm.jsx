import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import ActionToolbar from '@/Components/Desktop/ActionToolbar';
import SerialModal from '@/Components/Desktop/SerialModal';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import { fmt, parseNum } from '@/Components/Desktop/InvDetailGrid';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';
const th = 'border-b border-r border-[#cbd5e1] px-2 py-[3px] text-center font-normal text-[#1e293b]';
const td = 'border-b border-r border-[#e4e9ef] px-1 h-[24px]';

const pad = (n) => String(n).padStart(2, '0');
const nowLocal = () => {
    const d = new Date();

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};
const fetchJson = (url) => fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json());
const selisihOf = (l) => (l.fisik === '' || l.fisik === null ? 0 : Math.round((Number(l.fisik) - Number(l.buku || 0)) * 100) / 100);

const fromDoc = (l) => ({
    key: `${l.item_id}`, item_id: l.item_id, kode: l.kode, nama: l.nama, satuan: l.satuan || '', is_serial: !!l.is_serial,
    buku: Number(l.buku || 0), fisik: l.fisik ?? '', harga: Number(l.harga || 0), keterangan: l.keterangan || '', serials: l.serials || [],
});
const fromStock = (it) => ({
    key: `${it.id}`, item_id: it.id, kode: it.kode, nama: it.nama, satuan: it.satuan || '', is_serial: !!it.is_serial,
    buku: Number(it.stok || 0), fisik: '', harga: Number(it.harga_pokok || 0), keterangan: '', serials: [],
});

/**
 * Opname Stok (Persediaan/03): bandingkan stok sistem vs stok fisik per item di satu gudang,
 * hitung selisih lebih/kurang, simpan sebagai penyesuaian stok + jurnal selisih opname.
 */
function Form({ title, base, document: doc, nextNumber, warehouses, accounts, opnameAccounts, defaultWarehouseId, currentUser, can, modelOpname = 'scan_simpan' }) {
    const { errors = {}, flash = {} } = usePage().props;
    const err = Object.values(errors)[0];
    const isNew = !doc;
    const [h, setH] = useState(() => ({
        tanggal: doc?.tanggal || nowLocal(),
        warehouse_id: doc?.warehouse_id || defaultWarehouseId || warehouses[0]?.id || '',
        akun_kode: doc?.akun_kode || '',
        keterangan: doc?.keterangan || '',
    }));
    const [lines, setLines] = useState(() => (doc ? doc.lines.map(fromDoc) : []));
    const [filter, setFilter] = useState('');
    const [kode, setKode] = useState('');
    const [active, setActive] = useState(0);
    const [serialOpen, setSerialOpen] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [busy, setBusy] = useState(false);
    const [loading, setLoading] = useState(false);
    const kodeRef = useRef(null);
    const [gridMode, setGridMode] = useState(false);
    const [scan, setScan] = useState({ kode: '', item: null, fisik: '' });
    const [importOpen, setImportOpen] = useState(false);
    const scanMode = isNew && modelOpname === 'scan_simpan' && !gridMode;

    const set = (k, v) => setH((p) => ({ ...p, [k]: v }));
    const patch = (i, p) => setLines((cur) => cur.map((l, x) => (x === i ? { ...l, ...p } : l)));
    const activeLine = lines[active];

    const stockUrl = (extra) => `/persediaan/lookup/stok-gudang?gudang=${h.warehouse_id}&tanggal=${encodeURIComponent(h.tanggal)}${extra}`;

    const merge = (items) => setLines((cur) => {
        const have = new Set(cur.map((l) => l.item_id));

        return [...cur, ...items.filter((it) => !have.has(it.id)).map(fromStock)];
    });

    const ambilItem = async () => {
        if (!h.warehouse_id) return;
        setLoading(true);
        try {
            merge(await fetchJson(stockUrl(filter ? `&q=${encodeURIComponent(filter)}` : '')));
        } finally {
            setLoading(false);
        }
    };

    const addKode = async () => {
        const k = kode.trim();
        if (!k || !h.warehouse_id) return;
        const res = await fetchJson(stockUrl(`&q=${encodeURIComponent(k)}`));
        const exact = res.find((r) => r.kode.toLowerCase() === k.toLowerCase()) || (res.length === 1 ? res[0] : null);
        if (!exact) {
            window.alert(res.length ? 'Kode tidak unik, gunakan kode item yang lengkap.' : 'Item tidak ditemukan.');

            return;
        }
        merge([exact]);
        setKode('');
        setActive(Math.max(0, lines.findIndex((l) => l.item_id === exact.id)));
    };

    // Stok sistem mengikuti gudang & tanggal (hanya untuk transaksi baru; dokumen tersimpan memakai stok saat disimpan).
    useEffect(() => {
        if (!isNew || !lines.length || !h.warehouse_id) return;
        const ids = lines.map((l) => `ids[]=${l.item_id}`).join('&');
        fetchJson(stockUrl(`&${ids}`)).then((res) => {
            const map = Object.fromEntries(res.map((r) => [r.id, r]));
            setLines((cur) => cur.map((l) => (map[l.item_id] ? { ...l, buku: Number(map[l.item_id].stok || 0), harga: Number(map[l.item_id].harga_pokok || 0) } : l)));
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [h.warehouse_id, h.tanggal]);

    const counted = lines.filter((l) => l.fisik !== '' && l.fisik !== null);
    const totals = useMemo(() => counted.reduce((t, l) => {
        const s = selisihOf(l);
        const v = Math.round(Math.abs(s) * l.harga * 100) / 100;

        return s > 0 ? { ...t, lebih: t.lebih + v } : s < 0 ? { ...t, kurang: t.kurang + v } : t;
    }, { lebih: 0, kurang: 0 }), [counted]);

    const save = () => {
        if (busy || !(isNew ? can.create : can.edit)) return;
        if (!counted.length) {
            window.alert('Isi Stok Fisik minimal satu item.');

            return;
        }
        for (const l of counted) {
            const s = selisihOf(l);
            if (l.is_serial && s !== 0 && l.serials.length !== Math.round(Math.abs(s))) {
                window.alert(`Item ${l.kode}: isi Data Serial sebanyak ${Math.round(Math.abs(s))} (selisih ${s > 0 ? 'lebih' : 'kurang'}).`);

                return;
            }
        }
        const payload = {
            ...h,
            akun_kode: h.akun_kode || null,
            lines: counted.map((l) => ({ item_id: l.item_id, fisik: Number(l.fisik), keterangan: l.keterangan || null, serials: l.is_serial ? l.serials : [] })),
        };
        const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
        if (isNew) router.post(base, payload, opts);
        else router.put(`${base}/${doc.id}`, payload, opts);
    };

    useEffect(() => {
        const onKey = (e) => {
            if (e.key === 'F11') { e.preventDefault(); save(); }
            else if (e.key === 'F12') { e.preventDefault(); if (doc && can.delete) setConfirmDelete(true); }
            else if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(title); }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });


    // ---- Model "Scan opname dan simpan" (iPos): satu item per simpan.
    const scanFind = async () => {
        const k = scan.kode.trim();
        if (!k || !h.warehouse_id) return;
        const res = await fetchJson(stockUrl(`&q=${encodeURIComponent(k)}`));
        const exact = res.find((r) => r.kode.toLowerCase() === k.toLowerCase() || String(r.barcode || '').toLowerCase() === k.toLowerCase()) || (res.length === 1 ? res[0] : null);
        if (!exact) { window.alert(res.length ? 'Kode tidak unik, gunakan kode item yang lengkap.' : 'Item tidak ditemukan.'); return; }
        setScan({ kode: exact.kode, item: fromStock(exact), fisik: '' });
    };
    const scanSelisih = scan.item && scan.fisik !== '' ? Math.round((Number(scan.fisik) - scan.item.buku) * 100) / 100 : 0;
    const scanSave = () => {
        if (busy || !scan.item || scan.fisik === '') return window.alert('Isi Stok Fisik terlebih dahulu.');
        if (scan.item.is_serial && scanSelisih !== 0) return window.alert('Item serial: gunakan model opname "Tampil semua barang" untuk mengisi Data Serial.');
        router.post(base, { ...h, akun_kode: h.akun_kode || null, scan: 1, lines: [{ item_id: scan.item.item_id, fisik: Number(scan.fisik), keterangan: null, serials: [] }] },
            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => { setScan({ kode: '', item: null, fisik: '' }); kodeRef.current?.focus(); } });
    };
    const importCsv = async (file) => {
        const text = await file.text();
        const rows = text.split(/\r?\n/).map((r) => r.split(/[;,\t]/).map((c) => c.replace(/^"|"$/g, '').trim())).filter((r) => r.length >= 2 && r[0]);
        const data = rows.filter((r, i) => !(i === 0 && Number.isNaN(Number(String(r[1]).replace(',', '.')))));
        let ok = 0;
        for (const [kodeItem, fisik] of data) {
            const res = await fetchJson(stockUrl(`&q=${encodeURIComponent(kodeItem)}`));
            const it = res.find((r) => r.kode.toLowerCase() === kodeItem.toLowerCase());
            if (!it) continue;
            setLines((cur) => {
                const f = fromStock(it);
                f.fisik = Number(String(fisik).replace(',', '.'));
                return cur.some((l) => l.item_id === it.id) ? cur.map((l) => (l.item_id === it.id ? { ...l, fisik: f.fisik } : l)) : [...cur, f];
            });
            ok += 1;
        }
        setImportOpen(false);
        setGridMode(true);
        window.alert(`${ok} dari ${data.length} baris berhasil diimpor. Periksa lalu klik Simpan.`);
    };

    const activeSelisih = activeLine ? selisihOf(activeLine) : 0;


    if (scanMode) {
        const lab = 'w-[92px] text-right';
        return (
            <RibbonLayout title={`Opname Item : Scan opname dan simpan - i P o s 4.0.9.0`} initialRibbon="persediaan" activeWorkspaceTab={title}
                shortcutHints="[Enter] : Berikut, [F11] : Simpan Opname, [CTRL+END] : Keluar">
                <Head title={title} />
                <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px] text-[#111827]">
                    <div className="flex-1 space-y-[7px] overflow-auto px-3 pt-3">
                        {(err || flash.success) && <div className={`font-semibold ${err ? 'text-[#b91c1c]' : 'text-[#166534]'}`}>{String(err || flash.success)}</div>}
                        <div className="flex items-center gap-2"><label className={lab}>Tanggal :</label><input type="date" value={h.tanggal.slice(0, 10)} onChange={(e) => set('tanggal', `${e.target.value}T${h.tanggal.slice(11) || '00:00'}`)} className={`${box} w-[140px]`} />
                            <span className="ml-3 text-[#dc2626]">Stok dihitung sampai tanggal = {h.tanggal.slice(8, 10)}/{h.tanggal.slice(5, 7)}/{h.tanggal.slice(0, 4)} 23.59.59</span></div>
                        <div className="flex items-center gap-2"><label className={lab}>Kode Akun :</label>
                            <select value={h.akun_kode} onChange={(e) => set('akun_kode', e.target.value)} className={`${box} w-[240px]`}><option value="">{opnameAccounts?.kurang ? `${opnameAccounts.kurang} (otomatis)` : '- otomatis -'}</option>{Object.entries(accounts).map(([k, n]) => <option key={k} value={k}>{k} - {n}</option>)}</select></div>
                        <div className="flex items-center gap-2"><label className={lab}>Gudang :</label>
                            <select value={h.warehouse_id} onChange={(e) => { set('warehouse_id', Number(e.target.value)); setScan({ kode: '', item: null, fisik: '' }); }} className={`${box} w-[140px]`}>{warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode}</option>)}</select></div>
                        <div className="h-6" />
                        <div className="flex items-center gap-2"><label className={lab}>Kode Item :</label>
                            <input ref={kodeRef} autoFocus value={scan.kode} onChange={(e) => setScan({ kode: e.target.value, item: null, fisik: '' })} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); scanFind(); } }} className={`${box} w-[160px]`} />
                            <input readOnly value={scan.item?.kode || ''} className={`${box} w-[260px] bg-[#e9edf2]`} /></div>
                        <div className="flex items-center gap-2"><label className={lab}>Nama Item :</label><input readOnly value={scan.item?.nama || ''} className={`${box} w-[422px] bg-[#e9edf2]`} /></div>
                        <div className="flex items-center gap-2"><label className={lab}>Satuan :</label><input readOnly value={scan.item?.satuan || ''} className={`${box} w-[140px] bg-[#e9edf2]`} /></div>
                        <div className="h-2" />
                        <div className="flex items-center gap-2"><label className={lab}>Buku :</label><input readOnly value={fmt(scan.item?.buku || 0)} className={`${box} w-[140px] bg-[#e9edf2] text-right`} /></div>
                        <div className="flex items-center gap-2"><label className={lab}>Fisik :</label>
                            <input type="number" disabled={!scan.item} value={scan.fisik} onChange={(e) => setScan((p) => ({ ...p, fisik: e.target.value }))} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); scanSave(); } }} className={`${box} w-[140px] text-right`} /></div>
                        <div className="flex items-center gap-2"><label className={lab}>Selisih :</label><input readOnly value={fmt(scanSelisih)} className={`${box} w-[140px] bg-[#e9edf2] text-right`} /></div>
                        <div className="space-y-1.5 pt-1">
                            <button type="button" onClick={scanSave} disabled={busy || !scan.item} className="win-btn flex h-[28px] w-[140px] items-center justify-center gap-2 rounded-[2px] disabled:opacity-50"><img src={BITMAPS.simpan} alt="" className="h-4 w-4" />Simpan Opname</button><br />
                            <button type="button" disabled className="win-btn h-[28px] w-[140px] rounded-[2px] opacity-50">Data Serial</button>
                        </div>
                    </div>
                    <div className="flex items-center gap-2 border-t border-[#c5cfd9] px-2 py-2">
                        <button type="button" onClick={() => router.visit(base)} className="win-btn h-[28px] rounded-[2px] px-3">Tampil data Opname</button>
                        <button type="button" onClick={() => setImportOpen(true)} className="win-btn h-[28px] rounded-[2px] px-3">Import Excel</button>
                        <button type="button" onClick={() => setGridMode(true)} className="win-btn h-[28px] rounded-[2px] px-3" title="Isi opname banyak item sekaligus">Mode Daftar</button>
                        <div className="ml-auto"><button type="button" onClick={() => closeWorkspaceTab(title)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button></div>
                    </div>
                </div>
                {importOpen && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/30">
                        <div className="w-[470px] border border-[#6b7280] bg-[#f0f0f0] text-[12px] shadow-xl">
                            <div className="win-titlebar flex h-7 items-center px-2">Import Item dari Excel</div>
                            <div className="space-y-2 p-3">
                                <div className="font-bold">IMPORT DATA OPNAME DATASHEET</div>
                                <p>Import Data Opname berfungsi untuk menyesuaikan data stok dari file ke Program.</p>
                                <ol className="list-decimal pl-5">
                                    <li>Kolom pada file: Kode Item dan Fisik (CSV, pemisah titik koma / koma).</li>
                                    <li>Data disesuaikan dengan gudang yang dipilih.</li>
                                    <li>BACKUP DATA sebelum memulai import.</li>
                                </ol>
                                <p className="text-center text-[15px] font-bold text-[#dc2626]">PASTIKAN ANDA SUDAH MEMBACKUP DATA SEBELUM IMPORT/UPDATE.</p>
                                <input type="file" accept=".csv,.txt" onChange={(e) => e.target.files?.[0] && importCsv(e.target.files[0])} className="w-full" />
                                <div className="flex justify-between pt-1">
                                    <a href={`data:text/csv;charset=utf-8,${encodeURIComponent('Kode Item;Fisik\r\n')}`} download="contoh-opname.csv" className="win-btn flex h-[28px] items-center rounded-[2px] px-3">Contoh File</a>
                                    <button type="button" onClick={() => setImportOpen(false)} className="win-btn h-[28px] w-[100px] rounded-[2px]">Tutup</button>
                                </div>
                            </div>
                        </div>
                    </div>
                )}
            </RibbonLayout>
        );
    }

    return (
        <RibbonLayout title={`${title} - i P o s 4.0.9.0`} initialRibbon="persediaan" activeWorkspaceTab={title}
            shortcutHints="[Enter] : Tambah Item, [F11] : Simpan, [F12] : Hapus, [CTRL+END] : Keluar">
            <Head title={title} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px] text-[#111827]">
                <div className="flex flex-wrap gap-6 px-2 pb-2 pt-3">
                    <div className="space-y-[7px]">
                        <div className="flex items-center gap-2"><label className="w-[92px] text-right">No Transaksi :</label><input readOnly value={doc ? doc.no_transaksi : nextNumber || ''} className={`${box} w-[160px]`} /></div>
                        <div className="flex items-center gap-2"><label className="w-[92px] text-right">Tanggal :</label><input type="datetime-local" value={h.tanggal} onChange={(e) => set('tanggal', e.target.value)} className={`${box} w-[160px]`} /></div>
                        <div className="flex items-center gap-2"><label className="w-[92px] text-right">Gudang :</label>
                            <select value={h.warehouse_id} disabled={!isNew && lines.length > 0} onChange={(e) => set('warehouse_id', Number(e.target.value))} className={`${box} w-[160px]`}>
                                {warehouses.map((w) => <option key={w.id} value={w.id}>{w.kode}</option>)}
                            </select>
                        </div>
                    </div>
                    <div className="space-y-[7px]">
                        <div className="flex items-center gap-2"><label className="w-[90px] text-right">Keterangan :</label><input value={h.keterangan} onChange={(e) => set('keterangan', e.target.value)} className={`${box} w-[300px]`} /></div>
                        <div className="flex items-center gap-2"><label className="w-[90px] text-right">Akun Selisih :</label>
                            <select value={h.akun_kode} onChange={(e) => set('akun_kode', e.target.value)} className={`${box} w-[300px]`}>
                                <option value="">(Otomatis: lebih {opnameAccounts?.lebih}, kurang {opnameAccounts?.kurang})</option>
                                {Object.entries(accounts).map(([k, n]) => <option key={k} value={k}>{k} - {n}</option>)}
                            </select>
                        </div>
                        {(err || flash.success) && <div className={`font-semibold ${err ? 'text-[#b91c1c]' : 'text-[#166534]'}`}>{String(err || flash.success)}</div>}
                    </div>
                    <div className="ml-auto space-y-[7px] pr-1 text-right">
                        <div>User : <b>{currentUser.name}</b></div>
                        <div>Dept. : <b>{currentUser.dept}</b></div>
                    </div>
                </div>

                <div className="flex items-center gap-2 border-t border-[#c4ceda] px-2 py-1.5">
                    <label>Kode Item :</label>
                    <input ref={kodeRef} value={kode} onChange={(e) => setKode(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && addKode()} className={`${box} w-[160px]`} placeholder="kode / barcode + Enter" />
                    <span className="ml-4">Filter :</span>
                    <input value={filter} onChange={(e) => setFilter(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && ambilItem()} className={`${box} w-[180px]`} placeholder="kata kunci (kosong = semua)" />
                    <button type="button" onClick={ambilItem} disabled={loading} className="win-btn flex h-[24px] items-center gap-1 rounded-[2px] px-2">
                        <img src={BITMAPS.cari} alt="" className="h-4 w-4" /> {loading ? 'Memuat...' : 'Ambil Item Gudang'}
                    </button>
                    <span className="ml-auto text-[#475569]">{counted.length} dari {lines.length} item sudah dihitung</span>
                </div>

                <div className="mx-px flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <table className="w-full border-collapse text-[12px]">
                        <thead className="sticky top-0 z-10">
                            <tr className="win-table-header">
                                {['No', 'Kode Item', 'Nama Item', 'Satuan', 'Stok Sistem', 'Stok Fisik', 'Selisih', 'HPP', 'Nilai Selisih', 'Keterangan', ''].map((c) => <th key={c} className={th}>{c}</th>)}
                            </tr>
                        </thead>
                        <tbody>
                            {lines.map((l, i) => {
                                const s = selisihOf(l);

                                return (
                                    <tr key={l.key} onClick={() => setActive(i)} className={i === active ? 'bg-[#e6eef8]' : ''}>
                                        <td className={`${td} w-[40px] text-center`}>{i + 1}</td>
                                        <td className={`${td} w-[110px]`}>{l.kode}</td>
                                        <td className={td}>{l.nama}{l.is_serial && <span className="ml-1 text-[10px] text-[#2563eb]">[SN]</span>}</td>
                                        <td className={`${td} w-[60px] text-center`}>{l.satuan}</td>
                                        <td className={`${td} w-[100px] text-right`}>{fmt(l.buku)}</td>
                                        <td className={`${td} w-[100px] p-0`}>
                                            <input value={l.fisikText ?? (l.fisik === '' ? '' : String(l.fisik).replace('.', ','))} onFocus={() => setActive(i)}
                                                onChange={(e) => patch(i, { fisikText: e.target.value, fisik: parseNum(e.target.value), serials: [] })}
                                                className="h-full w-full bg-[#fffbe6] px-1 text-right outline-none" />
                                        </td>
                                        <td className={`${td} w-[90px] text-right ${s > 0 ? 'text-[#15803d]' : s < 0 ? 'text-[#b91c1c]' : ''}`}>{l.fisik === '' ? '' : fmt(s)}</td>
                                        <td className={`${td} w-[110px] text-right`}>{fmt(l.harga)}</td>
                                        <td className={`${td} w-[120px] text-right`}>{l.fisik === '' ? '' : fmt(Math.abs(s) * l.harga)}</td>
                                        <td className={`${td} w-[180px] p-0`}><input value={l.keterangan} onChange={(e) => patch(i, { keterangan: e.target.value })} className="h-full w-full bg-transparent px-1 outline-none" /></td>
                                        <td className={`${td} w-[24px] text-center`}>
                                            <button type="button" title="Hapus baris" onClick={(e) => { e.stopPropagation(); setLines((cur) => cur.filter((_, x) => x !== i)); }} className="text-[#b91c1c]">×</button>
                                        </td>
                                    </tr>
                                );
                            })}
                            {!lines.length && (
                                <tr><td colSpan={11} className="py-8 text-center text-[#64748b]">Ketik kode item lalu Enter, atau klik "Ambil Item Gudang" untuk memuat stok sistem.</td></tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex items-center gap-2 px-2 py-1">
                    <button type="button" onClick={() => setSerialOpen(true)} disabled={!activeLine?.is_serial || activeSelisih === 0} className="win-btn h-[26px] rounded-[2px] px-3">Data Serial</button>
                    <div className="ml-auto flex items-center gap-2">
                        <span>Selisih Lebih :</span><b className="inline-block w-36 border border-[#c4d0de] bg-[#f0fdf4] px-1 text-right text-[#166534]">{fmt(totals.lebih)}</b>
                        <span>Selisih Kurang :</span><b className="inline-block w-36 border border-[#c4d0de] bg-[#fef2f2] px-1 text-right text-[#b91c1c]">{fmt(totals.kurang)}</b>
                    </div>
                </div>

                <ActionToolbar actions={[
                    { key: 'tambah', label: 'Tambah', onClick: () => router.visit(`${base}/baru`), disabled: !can.create || isNew },
                    { key: 'simpan', label: busy ? 'Menyimpan...' : 'Simpan', shortcut: 'F11', onClick: save, disabled: busy || !(isNew ? can.create : can.edit) },
                    { key: 'hapus', onClick: () => setConfirmDelete(true), disabled: isNew || !can.delete },
                    { key: 'cetak', onClick: () => window.open(`${base}/${doc.id}/cetak`, '_blank'), disabled: isNew || !can.print },
                    { key: 'kembali', label: 'Daftar Opname', onClick: () => router.visit(base) },
                    { key: 'tutup', align: 'right', onClick: () => closeWorkspaceTab(title) },
                ]} />
            </div>

            <SerialModal
                open={serialOpen}
                itemLabel={activeLine ? `${activeLine.kode} - ${activeLine.nama} (selisih ${fmt(activeSelisih)})` : ''}
                required={Math.abs(activeSelisih)}
                serials={activeLine?.serials || []}
                availableUrl={activeLine && activeSelisih < 0 ? `/persediaan/lookup/serial?item_id=${activeLine.item_id}&gudang=${h.warehouse_id}` : null}
                onClose={() => setSerialOpen(false)}
                onSave={(list) => { patch(active, { serials: list }); setSerialOpen(false); }}
            />
            <DesktopConfirm open={confirmDelete} message={`Apakah data ${doc?.no_transaksi ?? ''} akan dihapus ?`}
                onYes={() => { setConfirmDelete(false); router.delete(`${base}/${doc.id}`, { data: { from: 'form' } }); }}
                onNo={() => setConfirmDelete(false)} />
        </RibbonLayout>
    );
}

export default function OpnameForm(props) {
    return <Form key={props.document?.id ?? 'new'} {...props} />;
}
