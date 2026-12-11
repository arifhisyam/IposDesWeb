import React, { useEffect, useState } from 'react';
import DesktopModal from './DesktopModal';
import { BITMAPS } from './AssetMap';
import { ItemFormPanel } from '../../Pages/Master/Item/Form';

/**
 * Dialog "Data Item Baru" yang ditumpuk di atas halaman/dialog lain
 * (mis. dari Daftar Item -> Tambah), tanpa pindah halaman.
 * onSaved(item) dipanggil setelah item berhasil disimpan.
 */
export default function ItemBaruDialog({ open, onClose, onSaved }) {
    const [props, setProps] = useState(null);
    const [error, setError] = useState('');
    const [formKey, setFormKey] = useState(0);

    const load = async () => {
        setProps(null);
        setError('');
        try {
            const res = await fetch('/master/item/baru', {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const body = await res.json().catch(() => ({}));
            if (!res.ok) {
                setError(body.message || `Tidak dapat membuka Data Item Baru (HTTP ${res.status}).`);
                return;
            }
            setProps(body);
            setFormKey((k) => k + 1);
        } catch {
            setError('Gagal menghubungi server.');
        }
    };

    useEffect(() => {
        if (open) {
            load();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    return (
        <DesktopModal open={open} onClose={onClose} title="Data Item Baru" icon={BITMAPS.formTambah} widthClass="w-[980px]">
            <div className="flex h-[580px] flex-col bg-white">
                {!props && !error && (
                    <div className="flex flex-1 items-center justify-center text-[12px] text-[#475569]">Memuat...</div>
                )}
                {error && (
                    <div className="flex flex-1 flex-col items-center justify-center gap-3 text-[12px] text-[#991b1b]">
                        <span>{error}</span>
                        <button type="button" onClick={onClose} className="win-btn h-[26px] rounded-[2px] px-4">
                            Tutup
                        </button>
                    </div>
                )}
                {props && (
                    <ItemFormPanel
                        key={formKey}
                        {...props}
                        variant="modal"
                        onClose={onClose}
                        onReset={load}
                        onSaved={(item) => onSaved?.(item)}
                    />
                )}
            </div>
        </DesktopModal>
    );
}
