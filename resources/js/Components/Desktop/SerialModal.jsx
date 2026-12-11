import React, { useEffect, useState } from 'react';
import DesktopModal from './DesktopModal';
import { BITMAPS } from './AssetMap';

const parse = (text) =>
    Array.from(new Set(text.split(/\r?\n/).map((s) => s.trim()).filter((s) => s !== '')));

/**
 * Input Data Serial per baris item. Jumlah serial harus sama dengan jumlah (satuan dasar).
 * availableUrl (opsional) menampilkan serial yang tersedia di stok untuk dipilih (Item Keluar / Transfer).
 */
export default function SerialModal({ open, itemLabel = '', required = 0, serials = [], availableUrl = null, onSave, onClose }) {
    const [text, setText] = useState('');
    const [avail, setAvail] = useState([]);

    useEffect(() => {
        if (!open) {
            return;
        }
        setText((serials || []).join('\n'));
        if (availableUrl) {
            fetch(availableUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((r) => r.json())
                .then((d) => setAvail(Array.isArray(d) ? d : []))
                .catch(() => setAvail([]));
        } else {
            setAvail([]);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const list = parse(text);
    const need = Math.round(Number(required) || 0);
    const ok = list.length === need && need > 0;
    const remaining = avail.filter((s) => !list.includes(s));

    return (
        <DesktopModal open={open} onClose={onClose} title="Data Serial" icon={BITMAPS.appIcon} widthClass="w-[560px]">
            <div className="space-y-2 bg-[#f0f0f0] p-3 text-[12px]">
                <div className="font-bold text-[#111827]">{itemLabel}</div>
                <div className="flex gap-3">
                    {availableUrl && (
                        <div className="w-[200px]">
                            <div className="mb-1">Serial tersedia :</div>
                            <div className="h-[220px] overflow-auto border border-[#9fb3c8] bg-white">
                                {remaining.length === 0 && <div className="p-2 text-[#64748b]">Tidak ada.</div>}
                                {remaining.map((s) => (
                                    <button
                                        key={s}
                                        type="button"
                                        onClick={() => setText((t) => (t.trim() ? `${t.trim()}\n${s}` : s))}
                                        className="block w-full px-2 py-[2px] text-left hover:bg-[#cce4ff]"
                                    >
                                        {s}
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}
                    <div className="flex-1">
                        <div className="mb-1">Nomor serial (satu per baris) :</div>
                        <textarea
                            value={text}
                            onChange={(e) => setText(e.target.value)}
                            className="h-[220px] w-full resize-none border border-[#8e9bab] bg-white p-1 text-[12px] focus:border-[#3b82f6] focus:outline-none"
                            autoFocus
                        />
                    </div>
                </div>
                <div className={ok ? 'text-[#166534]' : 'text-[#b91c1c]'}>
                    Jumlah serial : {list.length} / dibutuhkan : {need}
                </div>
                <div className="flex justify-end gap-2 pt-1">
                    <button type="button" disabled={!ok} onClick={() => onSave(list)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]">
                        <img src={BITMAPS.simpan} alt="" className="h-4 w-4 object-contain" />
                        <span>Simpan</span>
                    </button>
                    <button type="button" onClick={onClose} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]">
                        <img src={BITMAPS.tutup} alt="" className="h-4 w-4 object-contain" />
                        <span>Tutup</span>
                    </button>
                </div>
            </div>
        </DesktopModal>
    );
}
