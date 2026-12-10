import React from 'react';
import { BITMAPS } from './AssetMap';

const DEFAULT_ACTION_META = {
    baru: { label: 'Baru', icon: BITMAPS.baru, shortcut: 'F9' },
    tambah: { label: 'Tambah', icon: BITMAPS.tambah },
    edit: { label: 'Edit', icon: BITMAPS.edit, shortcut: 'F11' },
    hapus: { label: 'Hapus', icon: BITMAPS.hapus, shortcut: 'F12' },
    simpan: { label: 'Simpan', icon: BITMAPS.simpan, shortcut: 'Ctrl+S' },
    batal: { label: 'Batal', icon: BITMAPS.batal, shortcut: 'Esc' },
    cetak: { label: 'Cetak', icon: BITMAPS.cetak, shortcut: 'Ctrl+P' },
    cari: { label: 'Cari', icon: BITMAPS.cari, shortcut: 'F5' },
    pilih: { label: 'Pilih', icon: BITMAPS.pilih },
    proses: { label: 'Proses', icon: BITMAPS.proses },
    kembali: { label: 'Kembali', icon: BITMAPS.kembali },
    tutup: { label: 'Tutup', icon: BITMAPS.tutup, shortcut: 'Ctrl+End' },
};

/**
 * Reusable bottom/top action toolbar matching iPos 4.0 desktop buttons.
 *
 * @param {Object} props
 * @param {Array<{ key: string, label?: string, icon?: string, onClick?: () => void, disabled?: boolean, title?: string, align?: 'left'|'right' }>} props.actions
 * @param {{ onPrev?: () => void, onNext?: () => void, hasPrev?: boolean, hasNext?: boolean, indicator?: string }} [props.navigation]
 * @param {React.ReactNode} [props.children]
 */
export default function ActionToolbar({ actions = [], navigation = null, children = null, className = '' }) {
    const leftActions = actions.filter((action) => action.align !== 'right');
    const rightActions = actions.filter((action) => action.align === 'right');

    const renderButton = (action) => {
        const meta = DEFAULT_ACTION_META[action.key] || {};
        const label = action.label ?? meta.label ?? action.key;
        const icon = action.icon ?? meta.icon;
        const shortcut = action.shortcut ?? meta.shortcut;
        const tooltip = action.title ?? (shortcut ? `${label} (${shortcut})` : label);

        return (
            <button
                key={action.key}
                type={action.type || 'button'}
                onClick={action.onClick}
                disabled={action.disabled}
                title={tooltip}
                className="win-btn flex h-[26px] items-center gap-1.5 rounded-[2px] px-2.5 text-[11.5px] font-normal text-[#1f2937]"
            >
                {icon && <img src={icon} alt={label} className="h-4 w-4 shrink-0 object-contain" />}
                <span>{label}</span>
            </button>
        );
    };

    return (
        <div
            className={`flex flex-wrap items-center justify-between gap-2 border-t border-[#c4ceda] bg-[#f0f0f0] px-2 py-1.5 ${className}`}
        >
            <div className="flex flex-wrap items-center gap-1.5">
                {navigation && (
                    <div className="mr-1 flex items-center gap-1">
                        <button
                            type="button"
                            onClick={navigation.onPrev}
                            disabled={navigation.hasPrev === false}
                            title="Data Sebelumnya"
                            className="win-btn flex h-[26px] w-[26px] items-center justify-center rounded-[2px]"
                        >
                            <img src={BITMAPS.navPrev} alt="Prev" className="h-3.5 w-3.5 object-contain" />
                        </button>
                        {navigation.indicator !== undefined && (
                            <span className="min-w-[28px] text-center text-[11px] text-[#475569]">
                                {navigation.indicator}
                            </span>
                        )}
                        <button
                            type="button"
                            onClick={navigation.onNext}
                            disabled={navigation.hasNext === false}
                            title="Data Berikutnya"
                            className="win-btn flex h-[26px] w-[26px] items-center justify-center rounded-[2px]"
                        >
                            <img src={BITMAPS.navNext} alt="Next" className="h-3.5 w-3.5 object-contain" />
                        </button>
                    </div>
                )}

                {leftActions.map(renderButton)}
                {children}
            </div>

            <div className="flex items-center gap-1.5">{rightActions.map(renderButton)}</div>
        </div>
    );
}
