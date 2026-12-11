import React, { useEffect, useRef, useState } from 'react';
import ItemLookupDialog from './ItemLookupDialog';

export const fmt = (n) =>
    Number(n || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** "1.234,5" atau "1234.5" -> angka; kosong -> ''. */
export const parseNum = (t) => {
    const s = String(t ?? '').trim();
    if (!s) {
        return '';
    }
    const norm = s.includes(',') ? s.replace(/\./g, '').replace(',', '.') : s;
    const n = Number(norm);

    return Number.isFinite(n) ? n : '';
};

export const newLine = (warehouseId = '') => ({
    key: Math.random().toString(36).slice(2),
    item_id: null,
    kode: '',
    kode_asal: '',
    nama: '',
    is_serial: false,
    units: [],
    unit_id: '',
    konversi: 1,
    harga_pokok: 0,
    qty: '',
    harga: '',
    warehouse_id: warehouseId,
    stok: null,
    serials: [],
});

export const withTrailingBlank = (lines, warehouseId = '') => {
    const last = lines[lines.length - 1];

    return !last || last.item_id ? [...lines, newLine(warehouseId)] : lines;
};

export const lineTotal = (l) => Math.round((Number(l.qty) || 0) * (Number(l.harga) || 0) * 100) / 100;
export const baseQty = (l) => (Number(l.qty) || 0) * (Number(l.konversi) || 1);

const fetchJson = (url) =>
    fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json());

/** Isi daftar satuan / harga pokok baris hasil edit (data dokumen hanya membawa item_id & unit_id). */
export async function hydrateLines(lines, warehouseId = '') {
    return Promise.all(
        lines.map(async (l) => {
            if (!l.item_id) {
                return l;
            }
            try {
                const wh = l.warehouse_id || warehouseId;
                const res = await fetchJson(`/persediaan/lookup/item?q=${encodeURIComponent(l.kode)}${wh ? `&gudang=${wh}` : ''}`);
                const m = res.find((x) => x.id === l.item_id);
                if (!m) {
                    return l;
                }
                const u = m.units.find((x) => Number(x.unit_id) === Number(l.unit_id));

                return { ...l, units: m.units, harga_pokok: m.harga_pokok, konversi: u?.konversi ?? 1, stok: m.stok };
            } catch {
                return l;
            }
        }),
    );
}

/** Sel angka: tampil terformat "1.000,00", saat fokus bisa diketik bebas. */
function NumCell({ value, onChange, onEnter, inputRef, disabled }) {
    const [focus, setFocus] = useState(false);
    const [text, setText] = useState('');
    const empty = value === '' || value === null || value === undefined;

    return (
        <input
            ref={inputRef}
            disabled={disabled}
            className="h-full w-full bg-transparent px-1 text-right outline-none"
            value={focus ? text : empty ? '' : fmt(value)}
            onFocus={(e) => {
                setText(empty ? '' : String(value).replace('.', ','));
                setFocus(true);
                const el = e.target;
                setTimeout(() => el.select(), 0);
            }}
            onChange={(e) => {
                setText(e.target.value);
                onChange(parseNum(e.target.value));
            }}
            onBlur={() => setFocus(false)}
            onKeyDown={(e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    onEnter?.();
                }
            }}
        />
    );
}

const th = 'border-b border-r border-[#cbd5e1] px-2 py-[3px] text-center font-normal text-[#1e293b]';
const td = 'border-b border-r border-[#e4e9ef] p-0 h-[26px]';

/**
 * Grid detail item (No, Kode Item, Keterangan, [Gudang], Jumlah, Satuan, Harga, Total).
 * Enter pada Kode Item mencari item; bila tidak unik / kosong terbuka dialog "Daftar Item".
 */
export default function InvDetailGrid({
    lines,
    onChange,
    active,
    onActive,
    warehouseId = '',
    showWarehouse = false,
    warehouses = [],
    brands = [],
    defaultWarehouseId = '',
    readOnly = false,
    onFinish,
}) {
    const linesRef = useRef(lines);
    linesRef.current = lines;
    const refs = useRef({});
    const [lookup, setLookup] = useState({ open: false, index: 0, query: '' });

    const patch = (i, p) =>
        onChange(withTrailingBlank(linesRef.current.map((l, x) => (x === i ? { ...l, ...p } : l)), warehouseId));

    const focusCell = (name, i, delay = 30) => setTimeout(() => refs.current[`${name}${i}`]?.focus(), delay);

    const rowWarehouse = (i) => (showWarehouse ? linesRef.current[i]?.warehouse_id : warehouseId);

    const pick = (i, it) => {
        setLookup((s) => ({ ...s, open: false }));
        patch(i, {
            item_id: it.id,
            kode: it.kode,
            kode_asal: it.kode,
            nama: it.nama,
            is_serial: !!it.is_serial,
            units: it.units,
            unit_id: it.base_unit_id,
            konversi: 1,
            harga_pokok: it.harga_pokok,
            qty: 1,
            harga: it.harga_pokok,
            stok: it.stok,
            serials: [],
        });
        onActive(i);
        focusCell('q', i, 60);
    };

    const resolveKode = async (i) => {
        const l = linesRef.current[i];
        const text = (l.kode || '').trim();

        if (l.item_id && text === l.kode_asal) {
            focusCell('q', i, 0);

            return;
        }
        if (!text) {
            if (l.item_id) {
                patch(i, { ...newLine(l.warehouse_id), key: l.key });
            } else {
                setLookup({ open: true, index: i, query: '' });
            }

            return;
        }

        const wh = rowWarehouse(i);
        let res = [];
        try {
            res = await fetchJson(`/persediaan/lookup/item?q=${encodeURIComponent(text)}${wh ? `&gudang=${wh}` : ''}`);
        } catch {
            res = [];
        }
        const low = text.toLowerCase();
        const exact = res.find((r) => r.kode.toLowerCase() === low || (r.barcode && r.barcode.toLowerCase() === low));
        if (exact || res.length === 1) {
            pick(i, exact || res[0]);

            return;
        }
        setLookup({ open: true, index: i, query: text });
    };

    const changeUnit = (i, unitId) => {
        const l = linesRef.current[i];
        const u = l.units.find((x) => String(x.unit_id) === String(unitId));
        const k = Number(u?.konversi) || 1;
        patch(i, { unit_id: Number(unitId), konversi: k, harga: Math.round(l.harga_pokok * k * 100) / 100, serials: [] });
    };

    const goNextRow = (i) => {
        onActive(i + 1);
        focusCell('k', i + 1, 40);
    };

    const onKodeKey = (e, i) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            resolveKode(i);
        } else if (e.key === 'ArrowDown') {
            e.preventDefault();
            focusCell('k', i + 1, 0);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            focusCell('k', i - 1, 0);
        } else if (e.key === 'End') {
            e.preventDefault();
            onFinish?.();
        }
    };

    useEffect(() => {
        if (!readOnly && lines.length === 1 && !lines[0].item_id) {
            focusCell('k', 0, 100);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <>
            <table className="w-full table-fixed border-collapse text-[12px]">
                <colgroup>
                    <col style={{ width: 22 }} />
                    <col style={{ width: 74 }} />
                    <col style={{ width: 258 }} />
                    <col />
                    {showWarehouse && <col style={{ width: 195 }} />}
                    <col style={{ width: 197 }} />
                    <col style={{ width: 167 }} />
                    <col style={{ width: 284 }} />
                    <col style={{ width: 346 }} />
                </colgroup>
                <thead className="sticky top-0 z-10">
                    <tr className="win-table-header">
                        <th className={th} />
                        <th className={th}>No</th>
                        <th className={th}>Kode Item</th>
                        <th className={th}>Keterangan</th>
                        {showWarehouse && <th className={th}>Gudang</th>}
                        <th className={th}>Jumlah</th>
                        <th className={th}>Satuan</th>
                        <th className={th}>Harga</th>
                        <th className={th}>Total</th>
                    </tr>
                </thead>
                <tbody>
                    {lines.map((l, i) => {
                        const isActive = i === active;
                        const isNew = !l.item_id;
                        return (
                            <tr key={l.key} onClick={() => onActive(i)} className={isActive ? 'bg-[#e6e6e6]' : 'bg-white'}>
                                <td className={`${td} text-center text-[9px] text-[#475569]`}>
                                    {isNew ? <span className="text-[11px] text-[#7aa7d8]">*</span> : isActive ? '▸' : ''}
                                </td>
                                <td className={`${td} px-1`}>{isNew ? '' : i + 1}</td>
                                <td className={td}>
                                    <input
                                        ref={(el) => { refs.current[`k${i}`] = el; }}
                                        data-grid-first={i === 0 ? 'true' : undefined}
                                        disabled={readOnly}
                                        value={l.kode}
                                        onFocus={() => onActive(i)}
                                        onChange={(e) => patch(i, { kode: e.target.value })}
                                        onKeyDown={(e) => onKodeKey(e, i)}
                                        className="h-full w-full bg-transparent px-1 outline-none"
                                    />
                                </td>
                                <td className={`${td} truncate px-1`}>{l.nama}</td>
                                {showWarehouse && (
                                    <td className={td}>
                                        <select
                                            disabled={readOnly || isNew}
                                            value={l.warehouse_id || ''}
                                            onChange={(e) => patch(i, { warehouse_id: Number(e.target.value) })}
                                            className="h-full w-full bg-transparent px-1 outline-none"
                                        >
                                            {warehouses.map((w) => (
                                                <option key={w.id} value={w.id}>{w.kode}</option>
                                            ))}
                                        </select>
                                    </td>
                                )}
                                <td className={td}>
                                    {!isNew && (
                                        <NumCell
                                            disabled={readOnly}
                                            inputRef={(el) => { refs.current[`q${i}`] = el; }}
                                            value={l.qty}
                                            onChange={(v) => patch(i, { qty: v })}
                                            onEnter={() => focusCell('h', i, 0)}
                                        />
                                    )}
                                </td>
                                <td className={td}>
                                    {!isNew && (
                                        <select
                                            disabled={readOnly}
                                            value={l.unit_id || ''}
                                            onChange={(e) => changeUnit(i, e.target.value)}
                                            className="h-full w-full bg-transparent px-1 outline-none"
                                        >
                                            {(l.units.length ? l.units : [{ unit_id: l.unit_id, nama: '' }]).map((u) => (
                                                <option key={u.unit_id} value={u.unit_id}>{u.nama}</option>
                                            ))}
                                        </select>
                                    )}
                                </td>
                                <td className={td}>
                                    {!isNew && (
                                        <NumCell
                                            disabled={readOnly}
                                            inputRef={(el) => { refs.current[`h${i}`] = el; }}
                                            value={l.harga}
                                            onChange={(v) => patch(i, { harga: v })}
                                            onEnter={() => goNextRow(i)}
                                        />
                                    )}
                                </td>
                                <td className={`${td} px-1 text-right`}>{isNew ? '' : fmt(lineTotal(l))}</td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>

            <ItemLookupDialog
                open={lookup.open}
                initialQuery={lookup.query}
                warehouses={warehouses}
                brands={brands}
                defaultWarehouseId={rowWarehouse(lookup.index) || defaultWarehouseId}
                onClose={() => {
                    setLookup((s) => ({ ...s, open: false }));
                    focusCell('k', lookup.index, 40);
                }}
                onPick={(it) => pick(lookup.index, it)}
            />
        </>
    );
}
