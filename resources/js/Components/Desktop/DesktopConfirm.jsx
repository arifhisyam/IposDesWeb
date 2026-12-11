import React, { useEffect } from 'react';

/**
 * Dialog konfirmasi bergaya Windows (Yes / No), seperti "Program Toko iPos 4.0.9.0".
 * Enter = Yes, Esc = No.
 */
export default function DesktopConfirm({ open, message, onYes, onNo, title = 'Program Toko iPos 4.0.9.0' }) {
    useEffect(() => {
        if (!open) {
            return undefined;
        }
        const onKey = (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                onNo?.();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                e.stopPropagation();
                onYes?.();
            }
        };
        window.addEventListener('keydown', onKey, true);
        return () => window.removeEventListener('keydown', onKey, true);
    }, [open, onYes, onNo]);

    if (!open) {
        return null;
    }

    return (
        <div className="fixed inset-0 z-[70] flex items-center justify-center bg-black/20 p-4">
            <div
                role="alertdialog"
                aria-modal="true"
                aria-label={title}
                className="w-[423px] max-w-full border border-[#8a8f98] bg-white shadow-[0_8px_28px_rgba(0,0,0,0.35)]"
            >
                <div className="flex h-[32px] items-center justify-between px-3 text-[13px] text-[#111827]">
                    <span>{title}</span>
                    <button type="button" onClick={onNo} className="text-[18px] leading-none text-[#6b7280] hover:text-[#111827]" title="Tutup">
                        ×
                    </button>
                </div>
                <div className="flex items-center gap-4 px-6 pb-7 pt-5">
                    <div className="flex h-[32px] w-[32px] shrink-0 items-center justify-center rounded-full bg-[#2a7fd4] text-[20px] font-bold text-white">
                        ?
                    </div>
                    <div className="text-[13px] text-[#111827]">{message}</div>
                </div>
                <div className="flex justify-end gap-2 bg-[#f0f0f0] px-5 py-4">
                    <button
                        type="button"
                        autoFocus
                        onClick={onYes}
                        className="h-[28px] w-[88px] rounded-[3px] border-2 border-[#2a7fd4] bg-[#e5f1fb] text-[13px] text-[#111827] hover:bg-[#cfe4f7]"
                    >
                        Yes
                    </button>
                    <button
                        type="button"
                        onClick={onNo}
                        className="h-[28px] w-[88px] rounded-[3px] border border-[#adadad] bg-[#e1e1e1] text-[13px] text-[#111827] hover:bg-[#d4d4d4]"
                    >
                        No
                    </button>
                </div>
            </div>
        </div>
    );
}
