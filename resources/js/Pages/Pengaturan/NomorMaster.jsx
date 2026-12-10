import React from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import RibbonLayout from '../../Components/Desktop/RibbonLayout';
import { BITMAPS } from '../../Components/Desktop/AssetMap';

export default function NomorMaster({ settings = [] }) {
    const { flash } = usePage().props;
    const { data, setData, put, processing, errors } = useForm({
        settings: settings.map((s) => ({
            entity: s.entity,
            label: s.label,
            prefix: s.prefix,
            separator: s.separator || '',
            digit_count: s.digit_count,
            last_number: s.last_number,
        })),
    });

    const updateField = (index, field, value) => {
        const next = [...data.settings];
        next[index] = { ...next[index], [field]: value };
        setData('settings', next);
    };

    const formatPreview = (item) => {
        const nextNum = Number(item.last_number || 0) + 1;
        const padded = String(nextNum).padStart(Math.max(1, Number(item.digit_count || 4)), '0');
        return `${(item.prefix || '').toUpperCase()}${item.separator || ''}${padded}`;
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        put('/pengaturan/nomor-master');
    };

    return (
        <RibbonLayout
            initialRibbon="pengaturan"
            activeWorkspaceTab="Pengaturan Nomor Master"
            statusText={flash?.success || 'Pengaturan format penomoran otomatis data master'}
        >
            <Head title="Pengaturan Nomor Master" />

            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-6">
                <div className="w-[640px] max-w-full overflow-hidden rounded-[3px] border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center justify-between px-2">
                        <div className="flex items-center gap-1.5">
                            <img src={BITMAPS.pengaturan} alt="" className="h-4 w-4 object-contain" />
                            <span className="text-[12px] text-[#1e293b]">Pengaturan Nomor Master</span>
                        </div>
                    </div>

                    <form onSubmit={handleSubmit} className="space-y-3 p-4 text-[12px]">
                        {(flash?.success || errors.settings) && (
                            <div
                                className={`rounded-[2px] border px-2.5 py-1.5 text-[11.5px] ${
                                    errors.settings
                                        ? 'border-[#fca5a5] bg-[#fef2f2] text-[#991b1b]'
                                        : 'border-[#86efac] bg-[#f0fdf4] text-[#166534]'
                                }`}
                            >
                                {errors.settings || flash.success}
                            </div>
                        )}

                        <div className="space-y-2.5">
                            {data.settings.map((item, idx) => (
                                <div key={item.entity} className="flex flex-wrap items-center gap-2">
                                    <label className="w-[150px] text-right font-medium text-[#1e293b]">
                                        {item.label} :
                                    </label>
                                    <input
                                        type="text"
                                        value={item.prefix}
                                        onChange={(e) => updateField(idx, 'prefix', e.target.value.toUpperCase())}
                                        className="win-input h-[24px] w-[70px] px-2 text-center uppercase"
                                    />
                                    <select
                                        value={item.separator}
                                        onChange={(e) => updateField(idx, 'separator', e.target.value)}
                                        className="win-input h-[24px] w-[55px] px-1 text-center"
                                    >
                                        <option value="">(tanpa)</option>
                                        <option value="-">-</option>
                                        <option value="/">/</option>
                                    </select>
                                    <span className="rounded-[2px] border border-[#cbd5e1] bg-[#e2e8f0] px-2 py-0.5 text-[11px]">
                                        [CNT]
                                    </span>
                                    <label className="ml-1 text-[11.5px]">Digit Cnt :</label>
                                    <input
                                        type="number"
                                        min={1}
                                        max={10}
                                        value={item.digit_count}
                                        onChange={(e) => updateField(idx, 'digit_count', e.target.value)}
                                        className="win-input h-[24px] w-[54px] px-1.5 text-center"
                                    />
                                    <label className="ml-1 text-[11.5px]">No Terakhir :</label>
                                    <input
                                        type="number"
                                        min={0}
                                        value={item.last_number}
                                        onChange={(e) => updateField(idx, 'last_number', e.target.value)}
                                        className="win-input h-[24px] w-[74px] px-1.5 text-right"
                                    />
                                    <span className="text-[11px] text-[#475569]">
                                        Contoh: <strong>{formatPreview(item)}</strong>
                                    </span>
                                </div>
                            ))}
                        </div>

                        <div className="rounded-[2px] border border-[#cbd5e1] bg-[#f8fafc] p-2.5 text-[11px] leading-relaxed text-[#334155]">
                            <div>Kode Otomatis : [CNT] = Count.</div>
                            <div>Kode Sendiri : Bisa diketik sendiri pada form master.</div>
                            <div>Format tidak boleh ada yang sama antara Supplier, Pelanggan dan Sales.</div>
                        </div>

                        <div className="flex justify-end gap-2 pt-2">
                            <button
                                type="submit"
                                disabled={processing}
                                className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"
                            >
                                <img src={BITMAPS.simpan} alt="" className="h-4 w-4 object-contain" />
                                <span>{processing ? 'Menyimpan...' : 'Simpan'}</span>
                            </button>
                            <button
                                type="button"
                                onClick={() => router.visit('/')}
                                className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"
                            >
                                <img src={BITMAPS.tutup} alt="" className="h-4 w-4 object-contain" />
                                <span>Tutup</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </RibbonLayout>
    );
}
