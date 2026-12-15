import React, { useMemo, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import ActionToolbar from '../../../Components/Desktop/ActionToolbar';
import DesktopModal from '../../../Components/Desktop/DesktopModal';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

const PRINT_OPTIONS = [
    { value: 'one_item', label: 'Cetak 1 Item untuk tempel dibarang' },
    { value: 'all_rack', label: 'Cetak Semua Item untuk ditaruh pada rak' },
    { value: 'multi_item', label: 'Cetak Beberapa Item tempel dibarang' },
    { value: 'multi_rack', label: 'Tempel Beberapa Item ditaruh pada rak' },
];

/**
 * Simple deterministic Code-128-style SVG bar pattern for crisp browser printing.
 */
function BarcodeSvg({ value = '0000' }) {
    const str = String(value || '0000');
    const bars = [];
    let x = 4;
    // Start guard
    bars.push({ x, w: 2 }); x += 4;
    bars.push({ x, w: 1 }); x += 3;

    for (let i = 0; i < str.length; i++) {
        const code = str.charCodeAt(i);
        for (let b = 0; b < 4; b++) {
            const w = ((code >> b) & 1) ? 2.2 : 1.1;
            const gap = ((code >> (b + 2)) & 1) ? 2.0 : 1.1;
            bars.push({ x, w });
            x += w + gap;
        }
    }
    // End guard
    bars.push({ x, w: 2 }); x += 3;
    bars.push({ x, w: 1 }); x += 4;

    return (
        <svg viewBox={`0 0 ${Math.max(80, x)} 34`} className="h-8 w-full max-w-[160px]" preserveAspectRatio="none">
            {bars.map((bar, idx) => (
                <rect key={idx} x={bar.x} y={2} width={bar.w} height={30} fill="#0f172a" />
            ))}
        </svg>
    );
}

export default function BarcodePage({ items = [], templates = [] }) {
    const { flash } = usePage().props;
    // ?items=1,2,3&qty=5 -> langsung pilih item tsb (dipakai tombol Cetak Barcode di form Pembelian)
    const preset = useMemo(() => {
        const q = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : new URLSearchParams();
        const ids = (q.get('items') || '').split(',').map(Number).filter((id) => items.some((i) => i.id === id));
        return { ids, qty: Number(q.get('qty')) || null };
    }, [items]);
    const [printMode, setPrintMode] = useState(preset.ids.length > 1 ? 'multi_item' : 'one_item');
    const [selectedTemplateId, setSelectedTemplateId] = useState(templates[0]?.id || null);
    const [selectedItemId, setSelectedItemId] = useState(preset.ids[0] || items[0]?.id || '');
    const [selectedMultiIds, setSelectedMultiIds] = useState(preset.ids);
    const [sourceColumn, setSourceColumn] = useState('kode'); // kode | barcode
    const [qty, setQty] = useState(preset.qty || 10);
    const [previewOpen, setPreviewOpen] = useState(false);
    const [templateModalOpen, setTemplateModalOpen] = useState(false);

    const tplForm = useForm({
        nama: '',
        width_mm: 50,
        height_mm: 25,
        columns: 2,
        show_price: true,
        show_name: true,
    });

    const selectedTemplate = useMemo(
        () => templates.find((t) => t.id === selectedTemplateId) || templates[0] || { columns: 2, show_price: true, show_name: true },
        [templates, selectedTemplateId]
    );

    const labelsToPrint = useMemo(() => {
        const count = Math.max(1, Math.min(200, Number(qty || 1)));
        const list = [];

        if (printMode === 'one_item') {
            const item = items.find((i) => String(i.id) === String(selectedItemId));
            if (item) {
                for (let n = 0; n < count; n++) list.push(item);
            }
        } else if (printMode === 'all_rack') {
            items.forEach((item) => list.push(item));
        } else {
            const chosen = items.filter((i) => selectedMultiIds.includes(i.id));
            chosen.forEach((item) => {
                for (let n = 0; n < (printMode === 'multi_rack' ? 1 : count); n++) {
                    list.push(item);
                }
            });
        }
        return list;
    }, [printMode, items, selectedItemId, selectedMultiIds, qty]);

    const handleSaveTemplate = (e) => {
        e.preventDefault();
        tplForm.post('/master/barcode/templates', {
            onSuccess: () => {
                setTemplateModalOpen(false);
                tplForm.reset();
            },
        });
    };

    const handleDeleteTemplate = () => {
        if (!selectedTemplate?.id) return;
        if (!window.confirm(`Hapus template ${selectedTemplate.nama}?`)) return;
        router.delete(`/master/barcode/templates/${selectedTemplate.id}`);
    };

    return (
        <RibbonLayout
            title="Barcode - i P o s 4.0.9.0"
            activeWorkspaceTab="Barcode"
            initialRibbon="master"
            shortcutHints="[F11] : Preview + Cetak, [CTRL+END] : Keluar"
        >
            <Head title="Cetak Barcode" />

            <div className="flex flex-1 flex-col overflow-hidden bg-white">
                {flash?.success && (
                    <div className="border-b border-[#bbf7d0] bg-[#f0fdf4] px-3 py-1 text-[11px] text-[#166534]">
                        {flash.success}
                    </div>
                )}

                <div className="flex flex-1 flex-col gap-6 overflow-y-auto p-4 text-[12px] md:flex-row">
                    {/* Left Column: Print Options + Templates matching 10 - Barcode.png */}
                    <div className="w-full shrink-0 space-y-3 md:w-72">
                        <div className="font-semibold text-[#1e293b]">Opsi Pilihan Cetak :</div>
                        <div className="space-y-1.5">
                            {PRINT_OPTIONS.map((opt) => (
                                <label key={opt.value} className="flex cursor-pointer items-center gap-1.5">
                                    <input
                                        type="radio"
                                        name="print_mode"
                                        checked={printMode === opt.value}
                                        onChange={() => setPrintMode(opt.value)}
                                    />
                                    <span>{opt.label}</span>
                                </label>
                            ))}
                        </div>

                        <div className="border border-[#94a3b8] bg-white">
                            <div className="max-h-52 overflow-y-auto">
                                {templates.map((tpl) => {
                                    const active = tpl.id === selectedTemplate?.id;
                                    return (
                                        <button
                                            key={tpl.id}
                                            type="button"
                                            onClick={() => setSelectedTemplateId(tpl.id)}
                                            className={`flex w-full items-center gap-2 px-2 py-1 text-left text-[11.5px] ${
                                                active ? 'bg-[#dbeafe] font-medium text-[#0f172a]' : 'hover:bg-[#f8fafc]'
                                            }`}
                                        >
                                            <img src={BITMAPS.barcode} alt="" className="h-3.5 w-3.5" />
                                            <span>{tpl.nama}</span>
                                            <span className="ml-auto text-[10px] text-[#64748b]">
                                                {tpl.columns} kol
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => setTemplateModalOpen(true)}
                                className="win-btn flex items-center gap-1 px-2.5 py-1 text-[11px]"
                            >
                                <img src={BITMAPS.tambah} alt="" className="h-3.5 w-3.5" />
                                <span>Baru</span>
                            </button>
                            <button
                                type="button"
                                onClick={handleDeleteTemplate}
                                disabled={!selectedTemplate?.id}
                                className="win-btn flex items-center gap-1 px-2.5 py-1 text-[11px]"
                            >
                                <img src={BITMAPS.hapus} alt="" className="h-3.5 w-3.5" />
                                <span>Hapus</span>
                            </button>
                        </div>
                    </div>

                    {/* Right Column: Item Selection + Actions */}
                    <div className="flex-1 space-y-3">
                        {(printMode === 'one_item') && (
                            <div className="flex items-center gap-2">
                                <label className="w-36 text-right font-medium text-[#334155]">Kode Item :</label>
                                <select
                                    value={selectedItemId}
                                    onChange={(e) => setSelectedItemId(e.target.value)}
                                    className="win-input h-7 w-72"
                                >
                                    <option value="">-- Pilih Item --</option>
                                    {items.map((it) => (
                                        <option key={it.id} value={it.id}>
                                            {it.kode} - {it.nama}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}

                        {(printMode === 'multi_item' || printMode === 'multi_rack') && (
                            <div className="flex items-start gap-2">
                                <span className="w-36 pt-1 text-right font-medium text-[#334155]">Pilih Item :</span>
                                <div className="max-h-40 flex-1 overflow-y-auto border border-[#cbd5e1] p-1.5">
                                    {items.map((it) => (
                                        <label key={it.id} className="flex cursor-pointer items-center gap-2 py-0.5 text-[11px]">
                                            <input
                                                type="checkbox"
                                                checked={selectedMultiIds.includes(it.id)}
                                                onChange={(e) =>
                                                    setSelectedMultiIds((prev) =>
                                                        e.target.checked
                                                            ? [...prev, it.id]
                                                            : prev.filter((id) => id !== it.id)
                                                    )
                                                }
                                            />
                                            <span className="font-mono">{it.kode}</span>
                                            <span>{it.nama}</span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                        )}

                        <div className="flex items-center gap-2">
                            <label className="w-36 text-right font-medium text-[#334155]">Kolom yang diambil :</label>
                            <select
                                value={sourceColumn}
                                onChange={(e) => setSourceColumn(e.target.value)}
                                className="win-input h-7 w-44"
                            >
                                <option value="kode">KodeItem</option>
                                <option value="barcode">Barcode</option>
                            </select>
                        </div>

                        <div className="flex items-center gap-2">
                            <label className="w-36 text-right font-medium text-[#334155]">Jumlah Barcode :</label>
                            <input
                                type="number"
                                min="1"
                                max="200"
                                value={qty}
                                onChange={(e) => setQty(e.target.value)}
                                className="win-input h-7 w-24 text-right"
                            />
                        </div>

                        <div className="flex items-center gap-3 pl-36 pt-2">
                            <button
                                type="button"
                                onClick={() => setPreviewOpen(true)}
                                disabled={labelsToPrint.length === 0}
                                className="win-btn flex items-center gap-2 px-4 py-1.5 font-semibold"
                            >
                                <img src={BITMAPS.cetak} alt="" className="h-4 w-4" />
                                <span>Preview + Cetak ({labelsToPrint.length} label)</span>
                            </button>
                        </div>

                        <div className="ml-36 max-w-xl space-y-1 pt-2 text-[11px] text-[#334155]">
                            <p className="font-semibold">
                                Penting : Dalam pembuatan label barcode anda harus melakukan uji coba berkali-kali sehingga barcode dapat dibaca mudah oleh scanner.
                            </p>
                            <p>Saran :</p>
                            <ol className="list-decimal space-y-0.5 pl-4">
                                <li>Kode barcode tidak lebih dari 10 digit untuk label kecil.</li>
                                <li>Gunakan tipe barcode 128 agar ukuran bar tetap presisi dan mudah terbaca scanner.</li>
                                <li>Sesuaikan kolom template label kertas sebelum mencetak.</li>
                            </ol>
                        </div>
                    </div>
                </div>

                <ActionToolbar
                    rightActions={[
                        {
                            key: 'close',
                            label: 'Tutup',
                            icon: BITMAPS.kembali,
                            onClick: () => router.visit('/'),
                        },
                    ]}
                />
            </div>

            {/* Print Preview Modal */}
            <DesktopModal
                open={previewOpen}
                title={`Preview Barcode (${selectedTemplate?.nama || 'Default'})`}
                onClose={() => setPreviewOpen(false)}
                widthClass="max-w-4xl"
            >
                <div className="space-y-3 p-3">
                    <div className="flex items-center justify-between border-b border-[#cbd5e1] pb-2 print:hidden">
                        <span className="text-[11.5px] text-[#475569]">
                            Menampilkan {labelsToPrint.length} label ({selectedTemplate?.columns || 2} kolom)
                        </span>
                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="win-btn flex items-center gap-1.5 px-3 py-1 font-semibold"
                        >
                            <img src={BITMAPS.cetak} alt="" className="h-3.5 w-3.5" />
                            <span>Cetak Sekarang</span>
                        </button>
                    </div>

                    <div
                        className="grid gap-2 bg-white p-2"
                        style={{
                            gridTemplateColumns: `repeat(${Math.max(1, Number(selectedTemplate?.columns || 2))}, minmax(0, 1fr))`,
                        }}
                    >
                        {labelsToPrint.map((item, idx) => {
                            const codeVal = sourceColumn === 'barcode' && item.barcode ? item.barcode : item.kode;
                            return (
                                <div
                                    key={idx}
                                    className="flex flex-col items-center justify-center rounded border border-dashed border-[#94a3b8] p-2 text-center"
                                >
                                    {selectedTemplate?.show_name !== false && (
                                        <div className="line-clamp-1 text-[10px] font-semibold text-[#0f172a]">
                                            {item.nama}
                                        </div>
                                    )}
                                    <BarcodeSvg value={codeVal} />
                                    <div className="font-mono text-[10px] tracking-wider text-[#1e293b]">
                                        {codeVal}
                                    </div>
                                    {selectedTemplate?.show_price !== false && (
                                        <div className="text-[10.5px] font-bold text-[#0f172a]">
                                            Rp {Number(item.harga_jual_default || 0).toLocaleString('id-ID')}
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </div>
            </DesktopModal>

            {/* New Barcode Template Modal */}
            <DesktopModal
                open={templateModalOpen}
                title="Tambah Template Barcode"
                onClose={() => setTemplateModalOpen(false)}
                widthClass="max-w-md"
            >
                <form onSubmit={handleSaveTemplate} className="space-y-2.5 p-3 text-[12px]">
                    <div className="flex items-center gap-2">
                        <label className="w-28 font-medium">Nama Template</label>
                        <input
                            type="text"
                            required
                            value={tplForm.data.nama}
                            onChange={(e) => tplForm.setData('nama', e.target.value)}
                            className="win-input h-7 flex-1"
                        />
                    </div>
                    <div className="flex items-center gap-2">
                        <label className="w-28 font-medium">Lebar (mm)</label>
                        <input
                            type="number"
                            value={tplForm.data.width_mm}
                            onChange={(e) => tplForm.setData('width_mm', e.target.value)}
                            className="win-input h-7 w-24 text-right"
                        />
                        <label className="ml-2 font-medium">Tinggi (mm)</label>
                        <input
                            type="number"
                            value={tplForm.data.height_mm}
                            onChange={(e) => tplForm.setData('height_mm', e.target.value)}
                            className="win-input h-7 w-24 text-right"
                        />
                    </div>
                    <div className="flex items-center gap-2">
                        <label className="w-28 font-medium">Jumlah Kolom</label>
                        <input
                            type="number"
                            min="1"
                            max="6"
                            value={tplForm.data.columns}
                            onChange={(e) => tplForm.setData('columns', e.target.value)}
                            className="win-input h-7 w-24 text-right"
                        />
                    </div>
                    <div className="flex justify-end gap-2 pt-2">
                        <button type="button" onClick={() => setTemplateModalOpen(false)} className="win-btn px-3 py-1">
                            Batal
                        </button>
                        <button type="submit" disabled={tplForm.processing} className="win-btn px-3 py-1 font-semibold">
                            Simpan
                        </button>
                    </div>
                </form>
            </DesktopModal>
        </RibbonLayout>
    );
}
