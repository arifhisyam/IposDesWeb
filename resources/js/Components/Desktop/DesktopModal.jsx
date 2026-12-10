import React from 'react';
import { BITMAPS } from './AssetMap';

/**
 * Classic Windows modal dialog matching iPos 4.0 popups.
 */
export default function DesktopModal({
    open,
    onClose,
    title = 'Dialog',
    icon = BITMAPS.appIcon,
    widthClass = 'w-[420px]',
    children,
}) {
    if (!open) {
        return null;
    }

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/25 p-4">
            <div
                className={`${widthClass} max-w-full overflow-hidden rounded-[3px] border border-[#6b7280] bg-[#f0f0f0] shadow-[0_8px_28px_rgba(0,0,0,0.35)]`}
                role="dialog"
                aria-modal="true"
                aria-label={title}
            >
                <div className="win-titlebar flex h-7 items-center justify-between px-2">
                    <div className="flex items-center gap-1.5 truncate">
                        {icon && <img src={icon} alt="" className="h-4 w-4 shrink-0 object-contain" />}
                        <span className="truncate text-[12px] font-normal text-[#1e293b]">{title}</span>
                    </div>
                    {onClose && (
                        <button
                            type="button"
                            onClick={onClose}
                            title="Tutup"
                            className="flex h-5 w-6 items-center justify-center rounded-[2px] text-[13px] font-semibold text-[#475569] hover:bg-[#e11d48] hover:text-white"
                        >
                            ×
                        </button>
                    )}
                </div>
                <div>{children}</div>
            </div>
        </div>
    );
}
