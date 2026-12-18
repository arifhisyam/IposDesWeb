import React, { useState } from 'react';
import { Head } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';


/** Export Item ke Excel/CSV (Pengaturan/26-27). Unduhan lewat navigasi biasa, bukan request Inertia. */
export default function ExportItem({ formats, prices, jenis = 'item' }) {
    const TAB = jenis === 'supplier' ? 'Export Supplier' : jenis === 'pelanggan' ? 'Export Pelanggan' : 'Export Item';
    const [format, setFormat] = useState(Object.keys(formats)[0] || '');
    const [harga, setHarga] = useState(Object.keys(prices)[0] || '');
    const unduh = () => { window.location.href = jenis !== 'item' ? `/pengaturan/export/mitra/${jenis}/unduh` : `/pengaturan/export/item/unduh?format=${encodeURIComponent(format)}&harga=${encodeURIComponent(harga)}`; };

    return (
        <RibbonLayout title={`${TAB} - i P o s 4.0.9.0`} initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <div className="w-[520px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.excel} alt="" className="h-4 w-4 object-contain" /><span>{TAB}</span></div>
                    <div className="space-y-3 p-3">
                        {jenis === 'item' && <fieldset className="border border-[#b6c4d4] p-3">
                            <legend className="px-1">Format Kolom</legend>
                            {Object.entries(formats).map(([k, l]) => <label key={k} className="flex items-center gap-2 py-0.5"><input type="radio" name="format" checked={format === k} onChange={() => setFormat(k)} />{l}</label>)}
                        </fieldset>}
                        {jenis === 'item' && <fieldset className="border border-[#b6c4d4] p-3">
                            <legend className="px-1">Harga Jual</legend>
                            {Object.entries(prices).map(([k, l]) => <label key={k} className="flex items-center gap-2 py-0.5"><input type="radio" name="harga" checked={harga === k} onChange={() => setHarga(k)} />{l}</label>)}
                        </fieldset>}
                        <p className="text-[11px] text-[#475569]">File berformat CSV (pemisah titik koma, UTF-8) dan dapat dibuka langsung di Excel.</p>
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={unduh} className="win-btn flex h-[28px] items-center gap-2 rounded-[2px] px-4"><img src={BITMAPS.excel} alt="" className="h-4 w-4" />Export</button>
                            <button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button>
                        </div>
                    </div>
                </div>
            </div>
        </RibbonLayout>
    );
}
