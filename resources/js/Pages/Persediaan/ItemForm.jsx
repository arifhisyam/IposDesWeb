import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab, useUnsavedGuard } from '@/Components/Desktop/RibbonLayout';
import InvDetailGrid, { baseQty, fmt, hydrateLines, lineTotal, newLine, withTrailingBlank } from '@/Components/Desktop/InvDetailGrid';
import SerialModal from '@/Components/Desktop/SerialModal';
import DesktopConfirm from '@/Components/Desktop/DesktopConfirm';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const FORM_SHORTCUTS = '[Enter] : Berikut, [PG DN/PG UP] : Detail/Header, [END] : Selesai, [F11] : Simpan, [F12] : Hapus';
const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';
const roBox = 'h-[22px] w-[78px] border border-[#c3ccd6] bg-[#f4f4f4] px-1 text-[12px] text-[#8a94a0]';

const pad = (n) => String(n).padStart(2, '0');
const nowLocal = () => {
    const d = new Date();

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const lineFromDoc = (l) => ({
    ...newLine(),
    item_id: l.item_id,
    kode: l.kode,
    kode_asal: l.kode,
    nama: l.nama,
    is_serial: !!l.is_serial,
    warehouse_id: l.warehouse_id || '',
    unit_id: l.unit_id,
    qty: l.qty,
    harga: l.harga,
    serials: l.serials || [],
});

const snapshotOf = (h, lines) =>
    JSON.stringify({
        h,
        l: lines.filter((x) => x.item_id).map((x) => [x.item_id, Number(x.warehouse_id) || 0, Number(x.unit_id), Number(x.qty), Number(x.harga), x.serials]),
    });

function FooterBtn({ icon, label, onClick, disabled, width = 104, btnRef, title }) {
    return (
        <button
            ref={btnRef}
            type="button"
            title={title || label}
            disabled={disabled}
            onClick={onClick}
            style={{ width }}
            className="win-btn flex h-[28px] items-center justify-center gap-2 rounded-[2px] text-[12px] text-[#1f2937]"
        >
            {icon && <img src={icon} alt="" className="h-4 w-4 shrink-0 object-contain" />}
            <span>{label}</span>
        </button>
    );
}

function Form({ tipe, title, warehouseLabel, base, document: doc, nextNumber, warehouses, brands, accounts, defaultAccount, defaultWarehouseId, currentUser, can }) {
    const { errors = {}, flash = {} } = usePage().props;
    const firstError = Object.values(errors)[0];
    const isNew = !doc;
    const isTransfer = tipe === 'TRANSFER';
    const isSaldoAwal = tipe === 'SALDO_AWAL';
    const withAccount = tipe === 'MASUK' || tipe === 'KELUAR';

    const blankHeader = () => ({
        tanggal: nowLocal(),
        warehouse_id: defaultWarehouseId || warehouses[0]?.id || '',
        warehouse_to_id: warehouses.find((w) => w.id !== (defaultWarehouseId || warehouses[0]?.id))?.id || '',
        akun_kode: defaultAccount || '',
        keterangan: '',
    });

    const initialHeader = doc
        ? { tanggal: doc.tanggal, warehouse_id: doc.warehouse_id || defaultWarehouseId || warehouses[0]?.id || '', warehouse_to_id: doc.warehouse_to_id || '', akun_kode: doc.akun_kode || defaultAccount || '', keterangan: doc.keterangan || '' }
        : blankHeader();
    const initialLines = doc ? [...doc.lines.map(lineFromDoc)] : [];

    const [h, setH] = useState(initialHeader);
    const [lines, setLines] = useState(() => withTrailingBlank(initialLines, isSaldoAwal ? initialHeader.warehouse_id : ''));
    const [active, setActive] = useState(0);
    const [baseline, setBaseline] = useState(() => snapshotOf(initialHeader, initialLines));
    const [serialOpen, setSerialOpen] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [busy, setBusy] = useState(false);
    const [clock, setClock] = useState(() => new Date());
    const saveRef = useRef(null);
    const headerRef = useRef(null);

    useEffect(() => {
        const t = setInterval(() => setClock(new Date()), 1000);

        return () => clearInterval(t);
    }, []);

    // Muat satuan & harga pokok untuk baris hasil edit.
    useEffect(() => {
        if (doc) {
            hydrateLines(lines.filter((l) => l.item_id), h.warehouse_id).then((done) => {
                setLines((cur) => cur.map((l) => done.find((d) => d.key === l.key) || l));
            });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const setField = (k, v) => setH((p) => ({ ...p, [k]: v }));
    const dirty = useMemo(() => snapshotOf(h, lines) !== baseline, [h, lines, baseline]);
    const realLines = lines.filter((l) => l.item_id);
    const activeLine = lines[active];
    const subQty = realLines.reduce((s, l) => s + (Number(l.qty) || 0), 0);
    const subTotal = realLines.reduce((s, l) => s + lineTotal(l), 0);
    const clockText = clock.toTimeString().slice(0, 8).replace(/:/g, '.');

    const canSave = dirty && !busy && (isNew ? can.create : can.edit);

    const save = () => {
        if (!canSave) {
            return;
        }
        if (!h.warehouse_id) {
            window.alert('Gudang belum dipilih.');

            return;
        }
        if (isTransfer && (!h.warehouse_to_id || Number(h.warehouse_to_id) === Number(h.warehouse_id))) {
            window.alert('Gudang tujuan harus dipilih dan berbeda dengan gudang asal.');

            return;
        }
        if (!realLines.length) {
            window.alert('Detail item masih kosong.');

            return;
        }
        for (const l of realLines) {
            if (!(Number(l.qty) > 0)) {
                window.alert(`Jumlah item ${l.kode} harus lebih dari 0.`);

                return;
            }
            if (l.is_serial && l.serials.length !== Math.round(baseQty(l))) {
                window.alert(`Item ${l.kode}: isi Data Serial sebanyak ${Math.round(baseQty(l))}.`);

                return;
            }
        }

        const payload = {
            ...h,
            warehouse_to_id: isTransfer ? h.warehouse_to_id : null,
            akun_kode: withAccount ? h.akun_kode : null,
            lines: realLines.map((l) => ({
                item_id: l.item_id,
                warehouse_id: isSaldoAwal ? (l.warehouse_id || h.warehouse_id) : null,
                unit_id: l.unit_id || null,
                qty: Number(l.qty),
                harga: l.harga === '' ? null : Number(l.harga),
                serials: l.is_serial ? l.serials : [],
            })),
        };
        const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
        if (isNew) {
            router.post(base, payload, opts);
        } else {
            router.put(`${base}/${doc.id}`, payload, opts);
        }
    };

    const addNew = () => {
        if (!can.create) {
            return;
        }
        if (isNew) {
            const header = blankHeader();
            setH(header);
            setLines(withTrailingBlank([], isSaldoAwal ? header.warehouse_id : ''));
            setActive(0);
            setBaseline(snapshotOf(header, []));
        } else {
            router.visit(`${base}/baru`);
        }
    };

    const removeDetail = () => {
        if (!activeLine?.item_id) {
            return;
        }
        const next = lines.filter((_, i) => i !== active);
        setLines(withTrailingBlank(next));
        setActive(Math.max(0, active - 1));
    };

    const doDelete = () => {
        setConfirmDelete(false);
        router.delete(`${base}/${doc.id}`, { data: { from: 'form' }, preserveScroll: true });
    };

    useEffect(() => {
        const onKey = (e) => {
            if (e.key === 'F11') { e.preventDefault(); save(); }
            else if (e.key === 'F12') { e.preventDefault(); if (doc && can.delete) setConfirmDelete(true); }
            else if (e.key === 'PageDown' || e.key === 'PageUp') {
                e.preventDefault();
                if (document.activeElement === headerRef.current) {
                    document.querySelector('[data-grid-first]')?.focus();
                } else {
                    headerRef.current?.focus();
                }
            } else if (e.ctrlKey && e.key === 'End') { e.preventDefault(); closeWorkspaceTab(title); }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    const serialUrl =
        (tipe === 'KELUAR' || isTransfer) && activeLine?.item_id
            ? `/persediaan/lookup/serial?item_id=${activeLine.item_id}&gudang=${h.warehouse_id}`
            : null;

    useUnsavedGuard(title, dirty && !busy, save);

    return (
        <RibbonLayout
            title={`${title} - i P o s 4.0.9.0`}
            initialRibbon="persediaan"
            activeWorkspaceTab={title}
            shortcutHints={FORM_SHORTCUTS}
        >
            <Head title={title} />
            <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-[#f0f0f0] text-[12px] text-[#111827]">
                {/* Header */}
                <div className="flex gap-6 px-2 pb-2 pt-3">
                    <div className="w-[272px] space-y-[7px]">
                        <div className="flex items-center gap-2">
                            <label className="w-[92px] text-right">No Transaksi :</label>
                            <input ref={headerRef} readOnly value={doc ? doc.no_transaksi : nextNumber || ''} className={`${box} w-[160px]`} />
                        </div>
                        <div className="flex items-center gap-2">
                            <label className="w-[92px] text-right">Tanggal :</label>
                            <input type="datetime-local" value={h.tanggal} onChange={(e) => setField('tanggal', e.target.value)} className={`${box} w-[160px]`} />
                        </div>
                        <div className="flex items-center gap-2">
                            <label className="w-[92px] text-right">{warehouseLabel} :</label>
                            <select value={h.warehouse_id} onChange={(e) => setField('warehouse_id', Number(e.target.value))} className={`${box} w-[160px]`}>
                                {warehouses.map((w) => (
                                    <option key={w.id} value={w.id}>{w.kode}</option>
                                ))}
                            </select>
                        </div>
                    </div>
                    <div className="w-[360px] space-y-[7px]">
                        <div className="flex items-center gap-2">
                            <label className="w-[80px] text-right">Keterangan :</label>
                            <input value={h.keterangan} onChange={(e) => setField('keterangan', e.target.value)} className={`${box} w-[236px]`} />
                        </div>
                        {withAccount && (
                            <div className="flex items-center gap-2">
                                <label className="w-[80px] text-right">Kode Akun :</label>
                                <select value={h.akun_kode} onChange={(e) => setField('akun_kode', e.target.value)} className={`${box} w-[236px]`}>
                                    {!accounts[h.akun_kode] && <option value={h.akun_kode}>{h.akun_kode || '- pilih -'}</option>}
                                    {Object.entries(accounts).map(([kode, nama]) => (
                                        <option key={kode} value={kode}>{kode} - {nama}</option>
                                    ))}
                                </select>
                            </div>
                        )}
                        {isTransfer && (
                            <div className="flex items-center gap-2">
                                <label className="w-[80px] text-right">Ke :</label>
                                <select value={h.warehouse_to_id} onChange={(e) => setField('warehouse_to_id', Number(e.target.value))} className={`${box} w-[160px]`}>
                                    <option value="">- pilih -</option>
                                    {warehouses.filter((w) => w.id !== Number(h.warehouse_id)).map((w) => (
                                        <option key={w.id} value={w.id}>{w.kode}</option>
                                    ))}
                                </select>
                            </div>
                        )}
                        {isSaldoAwal && (
                            <div className="text-[11px] text-[#475569]">Isi stok awal &amp; HPP awal per item per gudang. Harga = HPP per satuan; jurnal lawan: Ekuitas Saldo Awal.</div>
                        )}
                        {(firstError || flash.success) && <div className={`text-[12px] font-semibold ${firstError ? 'text-[#b91c1c]' : 'text-[#166534]'}`}>{String(firstError || flash.success)}</div>}
                    </div>
                    <div className="ml-auto space-y-[7px] pr-1">
                        <div className="flex items-center justify-end gap-2"><label>Jam :</label><input readOnly value={clockText} className={roBox} /></div>
                        <div className="flex items-center justify-end gap-2"><label>User :</label><input readOnly value={currentUser.name || ''} className={roBox} /></div>
                        <div className="flex items-center justify-end gap-2"><label>Dept. :</label><input readOnly value={currentUser.dept || ''} className={roBox} /></div>
                    </div>
                </div>

                {/* Grid */}
                <div className="mx-px flex-1 overflow-auto border border-[#9fb3c8] bg-white">
                    <InvDetailGrid
                        lines={lines}
                        onChange={setLines}
                        active={active}
                        onActive={setActive}
                        warehouseId={h.warehouse_id}
                        showWarehouse={isSaldoAwal}
                        warehouses={warehouses}
                        brands={brands}
                        defaultWarehouseId={defaultWarehouseId}
                        onFinish={() => saveRef.current?.focus()}
                    />
                </div>

                {/* Tombol bawah */}
                <div className="space-y-2 px-2 py-2">
                    <div className="flex items-center gap-1.5">
                        <button type="button" onClick={removeDetail} disabled={!activeLine?.item_id} className="win-btn h-[28px] w-[100px] rounded-[2px] text-[12px]">Hapus Detail</button>
                        <button type="button" onClick={() => setSerialOpen(true)} disabled={!activeLine?.is_serial} className="win-btn h-[28px] w-[100px] rounded-[2px] text-[12px]">Data Serial</button>
                        {isSaldoAwal && isNew && (
                            <button type="button" onClick={() => router.get('/pengaturan/import/saldo_item')} className="win-btn h-[28px] w-[100px] rounded-[2px] text-[12px]">Import Excel</button>
                        )}
                        <div className="ml-auto flex items-center gap-1.5">
                            <span>Sub Total :</span>
                            <input readOnly value={fmt(subQty)} className={`${box} w-[93px] text-right`} />
                            <input readOnly value={fmt(subTotal)} className={`${box} w-[152px] text-right`} />
                        </div>
                    </div>
                    <div className="flex items-center gap-1.5">
                        <FooterBtn icon={BITMAPS.formTambah} label="Tambah" onClick={addNew} disabled={!can.create} />
                        <FooterBtn icon={BITMAPS.simpan} label="Simpan" onClick={save} disabled={!canSave} btnRef={saveRef} title="Simpan (F11)" />
                        <FooterBtn icon={BITMAPS.formHapus} label="Hapus" onClick={() => setConfirmDelete(true)} disabled={isNew || !can.delete} title="Hapus (F12)" />
                        <FooterBtn icon={BITMAPS.formCetak} label="Cetak" onClick={() => window.open(`${base}/${doc.id}/cetak`, '_blank')} disabled={isNew || !can.print} />
                        <div className="ml-auto">
                            <FooterBtn icon={BITMAPS.tutup} label="Tutup" onClick={() => closeWorkspaceTab(title)} title="Tutup (Ctrl+End)" />
                        </div>
                    </div>
                </div>
            </div>

            <SerialModal
                open={serialOpen}
                itemLabel={activeLine?.item_id ? `${activeLine.kode} - ${activeLine.nama}` : ''}
                required={activeLine ? baseQty(activeLine) : 0}
                serials={activeLine?.serials || []}
                availableUrl={serialUrl}
                onClose={() => setSerialOpen(false)}
                onSave={(list) => {
                    setLines((cur) => cur.map((l, i) => (i === active ? { ...l, serials: list } : l)));
                    setSerialOpen(false);
                }}
            />

            <DesktopConfirm
                open={confirmDelete}
                message={isSaldoAwal
                    ? `Menghapus Saldo Awal ${doc?.no_transaksi ?? ''} akan menghapus stok awal dan HPP awal item pada dokumen ini. Apakah data akan dihapus ?`
                    : `Apakah data ${doc?.no_transaksi ?? ''} akan dihapus ?`}
                onYes={doDelete}
                onNo={() => setConfirmDelete(false)}
            />
        </RibbonLayout>
    );
}

/** `key` memaksa form dibuat ulang saat berpindah dokumen (mis. setelah Simpan -> halaman Edit). */
export default function ItemForm(props) {
    return <Form key={props.document?.id ?? 'new'} {...props} />;
}
