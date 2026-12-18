import React, { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';
import DesktopModal from '../../../Components/Desktop/DesktopModal';
import DesktopConfirm from '../../../Components/Desktop/DesktopConfirm';

export default function PointPelanggan({ setting = {} }) {
    const { flash } = usePage().props;
    const { data, setData, put, processing, errors } = useForm({
        mode: setting.mode || 'none',
        nominal_per_point: setting.nominal_per_point ?? 10000,
        periode_dari: setting.periode_dari || '',
        periode_sampai: setting.periode_sampai || '',
        non_member_kode: setting.non_member_kode || 'UMUM',
        non_member_dapat_point: Boolean(setting.non_member_dapat_point),
        tukar_dari: setting.tukar_dari || '',
        tukar_sampai: setting.tukar_sampai || '',
        keterangan_hadiah: setting.keterangan_hadiah || '',
        nilai_tukar_per_point: setting.nilai_tukar_per_point ?? 100,
        masa_berlaku_hari: setting.masa_berlaku_hari ?? 15,
        keterangan_potongan: setting.keterangan_potongan || '',
    });

    const [previewText, setPreviewText] = useState(null);
    const [confirmClose, setConfirmClose] = useState(false);
    const isGift = data.mode === 'gift';
    const isDiscount = data.mode === 'discount';
    const isNone = data.mode === 'none';

    const fmtTgl = (v) => (v ? v.split('-').reverse().join('/') : '');
    const buildPreview = () => {
        const nom = (n) => Number(n || 0).toLocaleString('id-ID', { minimumFractionDigits: 2 });
        if (data.mode === 'gift') {
            return String(data.keterangan_hadiah || '')
                .replaceAll('[PNT]', 'PNT-0001').replaceAll('[MPD]', fmtTgl(data.periode_dari)).replaceAll('[MPS]', fmtTgl(data.periode_sampai))
                .replaceAll('[TTD]', fmtTgl(data.tukar_dari)).replaceAll('[TTS]', fmtTgl(data.tukar_sampai)).replaceAll('[TOP]', '0');
        }
        if (data.mode === 'discount') {
            const sampai = new Date(Date.now() + Number(data.masa_berlaku_hari || 0) * 86400000).toISOString().slice(0, 10);
            return String(data.keterangan_potongan || '')
                .replaceAll('[PNT]', nom(data.nilai_tukar_per_point)).replaceAll('[TBP]', fmtTgl(sampai))
                .replaceAll('[MPD]', fmtTgl(data.periode_dari)).replaceAll('[MPS]', fmtTgl(data.periode_sampai)).replaceAll('[TOP]', '0');
        }
        return '';
    };
    // Seperti iPos: Preview menyimpan pengaturan lebih dulu, lalu menampilkan contoh teks cetak.
    const handlePreview = () => put('/master/point-pelanggan', { preserveScroll: true, onSuccess: () => setPreviewText(buildPreview()) });

    // Seperti iPos: Tutup Point menyimpan pengaturan, lalu menanyakan konfirmasi sebelum mengambil semua point.
    const handleTutupPoint = () => put('/master/point-pelanggan', { preserveScroll: true, onSuccess: () => setConfirmClose(true) });
    const doTutupPoint = () => {
        setConfirmClose(false);
        router.post('/master/point-pelanggan/tutup', {}, { preserveScroll: true });
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        put('/master/point-pelanggan');
    };

    return (
        <RibbonLayout
            activeWorkspaceTab="Point Pelanggan"
            statusText={flash?.success || 'Pengaturan Point Pelanggan (Tukar Hadiah / Potongan Belanja)'}
        >
            <Head title="Point Pelanggan" />

            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-5">
                <div className="w-[560px] max-w-full overflow-hidden rounded-[3px] border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center justify-between px-2">
                        <div className="flex items-center gap-1.5">
                            <img src={BITMAPS.pointPelanggan} alt="" className="h-4 w-4 object-contain" />
                            <span className="text-[12px] text-[#1e293b]">Poin Pelanggan</span>
                        </div>
                    </div>

                    <form onSubmit={handleSubmit} className="space-y-3 p-4 text-[12px]">
                        {flash?.success && (
                            <div className="rounded-[2px] border border-[#86efac] bg-[#f0fdf4] px-2.5 py-1.5 text-[11.5px] text-[#166534]">
                                {flash.success}
                            </div>
                        )}

                        {/* Mode Radio */}
                        <div className="flex flex-wrap items-center gap-5 border-b border-[#cbd5e1] pb-2.5 font-semibold">
                            <label className="inline-flex items-center gap-1.5 cursor-pointer">
                                <input
                                    type="radio"
                                    name="mode"
                                    checked={isNone}
                                    onChange={() => setData('mode', 'none')}
                                />
                                <span>Tidak Memakai Point</span>
                            </label>
                            <label className="inline-flex items-center gap-1.5 cursor-pointer">
                                <input
                                    type="radio"
                                    name="mode"
                                    checked={isGift}
                                    onChange={() => setData('mode', 'gift')}
                                />
                                <span>Point Tukar Hadiah</span>
                            </label>
                            <label className="inline-flex items-center gap-1.5 cursor-pointer">
                                <input
                                    type="radio"
                                    name="mode"
                                    checked={isDiscount}
                                    onChange={() => setData('mode', 'discount')}
                                />
                                <span>Point Menjadi Potongan</span>
                            </label>
                        </div>

                        {/* Aturan Perolehan */}
                        <div className="space-y-2">
                            <div className="grid grid-cols-3 items-center gap-2">
                                <label className="text-right">1 Point Setiap Kelipatan Faktur :</label>
                                <div className="col-span-2">
                                    <input
                                        type="number"
                                        step="0.01"
                                        disabled={isNone}
                                        value={data.nominal_per_point}
                                        onChange={(e) => setData('nominal_per_point', e.target.value)}
                                        className="win-input h-[24px] w-[140px] px-2 text-right disabled:bg-[#e5e7eb]"
                                    />
                                    {errors.nominal_per_point && (
                                        <p className="text-[11px] text-[#b91c1c]">{errors.nominal_per_point}</p>
                                    )}
                                </div>
                            </div>

                            <div className="grid grid-cols-3 items-center gap-2">
                                <label className="text-right">Masa periode Point Dari :</label>
                                <div className="col-span-2 flex items-center gap-2">
                                    <input
                                        type="date"
                                        disabled={isNone}
                                        value={data.periode_dari}
                                        onChange={(e) => setData('periode_dari', e.target.value)}
                                        className="win-input h-[24px] px-1.5 disabled:bg-[#e5e7eb]"
                                    />
                                    <span>s/d</span>
                                    <input
                                        type="date"
                                        disabled={isNone}
                                        value={data.periode_sampai}
                                        onChange={(e) => setData('periode_sampai', e.target.value)}
                                        className="win-input h-[24px] px-1.5 disabled:bg-[#e5e7eb]"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-3 items-center gap-2">
                                <label className="text-right">Pelanggan Umum / non member :</label>
                                <div className="col-span-2 flex items-center gap-3">
                                    <input
                                        type="text"
                                        disabled={isNone}
                                        value={data.non_member_kode}
                                        onChange={(e) => setData('non_member_kode', e.target.value)}
                                        className="win-input h-[24px] w-[110px] px-2 disabled:bg-[#e5e7eb]"
                                    />
                                    <label className="inline-flex items-center gap-1.5">
                                        <input
                                            type="checkbox"
                                            disabled={isNone}
                                            checked={data.non_member_dapat_point}
                                            onChange={(e) => setData('non_member_dapat_point', e.target.checked)}
                                        />
                                        <span>Non Member dapat Point</span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        {/* Section Tukar Hadiah */}
                        <div className="space-y-2 border-t border-[#cbd5e1] pt-2.5">
                            <div className="grid grid-cols-3 items-center gap-2">
                                <label className="text-right">Masa tukar Point Dari :</label>
                                <div className="col-span-2 flex items-center gap-2">
                                    <input
                                        type="date"
                                        disabled={!isGift}
                                        value={data.tukar_dari}
                                        onChange={(e) => setData('tukar_dari', e.target.value)}
                                        className="win-input h-[24px] px-1.5 disabled:bg-[#e5e7eb]"
                                    />
                                    <span>s/d</span>
                                    <input
                                        type="date"
                                        disabled={!isGift}
                                        value={data.tukar_sampai}
                                        onChange={(e) => setData('tukar_sampai', e.target.value)}
                                        className="win-input h-[24px] px-1.5 disabled:bg-[#e5e7eb]"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-3 items-start gap-2">
                                <label className="pt-1 text-right">Keterangan Cetak (Hadiah) :</label>
                                <textarea
                                    rows={3}
                                    disabled={!isGift}
                                    value={data.keterangan_hadiah}
                                    onChange={(e) => setData('keterangan_hadiah', e.target.value)}
                                    className="win-input col-span-2 p-1.5 text-[11.5px] disabled:bg-[#e5e7eb]"
                                />
                            </div>
                        </div>

                        {/* Section Point Menjadi Potongan */}
                        <div className="space-y-2 border-t border-[#cbd5e1] pt-2.5">
                            <div className="grid grid-cols-3 items-center gap-2">
                                <label className="text-right">Nilai Tukar nominal per 1 point :</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    disabled={!isDiscount}
                                    value={data.nilai_tukar_per_point}
                                    onChange={(e) => setData('nilai_tukar_per_point', e.target.value)}
                                    className="win-input col-span-2 h-[24px] w-[140px] px-2 text-right disabled:bg-[#e5e7eb]"
                                />
                            </div>

                            <div className="grid grid-cols-3 items-center gap-2">
                                <label className="text-right">Masa berlaku Poin setiap transaksi :</label>
                                <div className="col-span-2 flex items-center gap-2">
                                    <input
                                        type="number"
                                        min={1}
                                        disabled={!isDiscount}
                                        value={data.masa_berlaku_hari}
                                        onChange={(e) => setData('masa_berlaku_hari', e.target.value)}
                                        className="win-input h-[24px] w-[70px] px-2 text-right disabled:bg-[#e5e7eb]"
                                    />
                                    <span>Hari</span>
                                </div>
                            </div>

                            <div className="grid grid-cols-3 items-start gap-2">
                                <label className="pt-1 text-right">Keterangan Cetak (Potongan) :</label>
                                <textarea
                                    rows={2}
                                    disabled={!isDiscount}
                                    value={data.keterangan_potongan}
                                    onChange={(e) => setData('keterangan_potongan', e.target.value)}
                                    className="win-input col-span-2 p-1.5 text-[11.5px] disabled:bg-[#e5e7eb]"
                                />
                            </div>
                        </div>

                        <div className="rounded-[2px] border border-[#fca5a5] bg-[#fff5f5] p-2 text-[11px] text-[#991b1b]">
                            Penting : Jangan mengubah Setting point ini apabila proses masa periode pengumpulan point sudah
                            berjalan.
                        </div>

                        <div className="flex justify-end gap-2 pt-1">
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
                                onClick={handlePreview}
                                className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"
                            >
                                <span>Preview</span>
                            </button>
                            <button
                                type="button"
                                onClick={handleTutupPoint}
                                className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"
                            >
                                <span>Tutup Point</span>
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
            <DesktopConfirm
                open={confirmClose}
                message="Proses Tutup Point akan otomatis mengambil semua point pelanggan, apakah akan dilanjutkan ?"
                onYes={doTutupPoint}
                onNo={() => setConfirmClose(false)}
            />
            <DesktopModal open={previewText !== null} onClose={() => setPreviewText(null)} title="Preview Point" widthClass="w-[420px]">
                <div className="space-y-3 p-4 text-[12px]">
                    <div className="min-h-[60px] whitespace-pre-wrap">{previewText || '(Tidak ada keterangan untuk mode point ini)'}</div>
                    <div className="flex justify-end">
                        <button type="button" autoFocus onClick={() => setPreviewText(null)} className="win-btn h-[26px] rounded-[2px] px-4">OK</button>
                    </div>
                </div>
            </DesktopModal>
        </RibbonLayout>
    );
}
