import React, { useRef, useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Pengaturan Mini Printer & Kasir';
const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';

const Row = ({ label, children, error }) => (
    <div className="grid grid-cols-[150px_1fr] items-start gap-2 py-1">
        <label className="pt-0.5 text-right">{label}</label>
        <div>{children}{error && <div className="text-[11px] text-[#b91c1c]">{error}</div>}</div>
    </div>
);

/** Mini Printer & Kasir (Pengaturan/19-20): kertas 58/80 mm, header/footer struk, auto-cut, cash drawer, jumlah copy. */
export default function MiniPrinter({ settings, logo }) {
    const { flash = {} } = usePage().props;
    const [tab, setTab] = useState(0);
    const [preview, setPreview] = useState(logo);
    const fileRef = useRef(null);
    const form = useForm({ ...settings, logo: null, hapus_logo: false });
    const d = form.data;
    const set = (k, v) => form.setData(k, v);
    const e = form.errors;

    const submit = (ev) => {
        ev.preventDefault();
        form.post('/pengaturan/mini-printer', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData((x) => ({ ...x, logo: null, hapus_logo: false })) });
    };
    const pick = (ev) => {
        const f = ev.target.files?.[0];
        if (f) { form.setData((x) => ({ ...x, logo: f, hapus_logo: false })); setPreview(URL.createObjectURL(f)); }
    };
    const clear = () => {
        form.setData((x) => ({ ...x, logo: null, hapus_logo: true }));
        setPreview(null);
        if (fileRef.current) { fileRef.current.value = ''; }
    };
    const widthPx = d.printer_lebar === '58' ? 150 : 220;

    return (
        <RibbonLayout title="Mini Printer & Kasir - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <form onSubmit={submit} className="w-[900px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.cetak} alt="" className="h-4 w-4 object-contain" /><span>Pengaturan Mini Printer &amp; Kasir</span></div>
                    <div className="grid grid-cols-[1fr_320px] gap-4 p-3">
                        <div>
                            {(flash.success || Object.keys(e).length > 0) && (
                                <div className={`mb-2 border px-2 py-1 ${Object.keys(e).length ? 'border-[#fca5a5] bg-[#fef2f2] text-[#991b1b]' : 'border-[#86efac] bg-[#f0fdf4] text-[#166534]'}`}>{Object.keys(e).length ? Object.values(e)[0] : flash.success}</div>
                            )}
                            <div className="flex gap-px">
                                {['Pengaturan 1', 'Pengaturan 2'].map((t, i) => (
                                    <button key={t} type="button" onClick={() => setTab(i)} className={`border border-[#b6c4d4] px-3 py-1 font-semibold ${tab === i ? 'border-b-white bg-white' : 'bg-[#e1e7ee]'}`}>{t}</button>
                                ))}
                            </div>
                            <div className="min-h-[360px] border border-[#b6c4d4] bg-white p-3">
                                {tab === 0 && (
                                    <>
                                        <Row label="Ukuran Kertas :">
                                            <select className={`${box} w-[200px]`} value={d.printer_lebar} onChange={(ev) => set('printer_lebar', ev.target.value)}>
                                                <option value="58">Kertas 58 mm (32 kolom)</option>
                                                <option value="80">Kertas 80 mm (48 kolom)</option>
                                            </select>
                                        </Row>
                                        <Row label="Header Struk :" error={e.printer_header}><input className={`${box} w-full`} value={d.printer_header || ''} onChange={(ev) => set('printer_header', ev.target.value)} placeholder="Baris tambahan di bawah nama toko" /></Row>
                                        <Row label="Footer Struk :" error={e.printer_footer}><input className={`${box} w-full`} value={d.printer_footer || ''} onChange={(ev) => set('printer_footer', ev.target.value)} /></Row>
                                        <Row label="Keterangan Nota :" error={e.printer_catatan}><textarea rows={3} className={`${box} h-auto w-full py-1`} value={d.printer_catatan || ''} onChange={(ev) => set('printer_catatan', ev.target.value)} /></Row>
                                        <Row label="Auto Cutter :"><label className="flex items-center gap-2"><input type="checkbox" checked={!!d.printer_auto_cut} onChange={(ev) => set('printer_auto_cut', ev.target.checked)} /><span className="text-[11px] text-[#475569]">Potong kertas otomatis setelah cetak</span></label></Row>
                                        <Row label="Cash Drawer :">
                                            <div className="flex items-center gap-2">
                                                <input type="checkbox" checked={!!d.printer_cashdrawer} onChange={(ev) => set('printer_cashdrawer', ev.target.checked)} />
                                                <span>Trigger :</span>
                                                <select className={`${box} w-[130px]`} disabled={!d.printer_cashdrawer} value={d.printer_cashdrawer_pin} onChange={(ev) => set('printer_cashdrawer_pin', ev.target.value)}>
                                                    <option value="pin2">ESC/POS Pin 2</option>
                                                    <option value="pin5">ESC/POS Pin 5</option>
                                                </select>
                                            </div>
                                        </Row>
                                        <Row label="Opsi Pel/Sales :">
                                            <select className={`${box} w-[240px]`} value={d.printer_opsi_pelanggan} onChange={(ev) => set('printer_opsi_pelanggan', ev.target.value)}>
                                                <option value="tidak">Tidak tampil pelanggan dan sales</option>
                                                <option value="pelanggan">Tampil pelanggan</option>
                                                <option value="sales">Tampil sales</option>
                                                <option value="keduanya">Tampil pelanggan dan sales</option>
                                            </select>
                                        </Row>
                                    </>
                                )}
                                {tab === 1 && (
                                    <>
                                        <Row label="Baris Kosong :" error={e.printer_baris_kosong}><input type="number" min="0" max="20" className={`${box} w-[80px] text-right`} value={d.printer_baris_kosong} onChange={(ev) => set('printer_baris_kosong', ev.target.value)} /></Row>
                                        <Row label="Jumlah Cetak Nota :" error={e.printer_copies}><input type="number" min="1" max="5" className={`${box} w-[80px] text-right`} value={d.printer_copies} onChange={(ev) => set('printer_copies', ev.target.value)} /></Row>
                                        <Row label="Reset Jumlah Kasir :">
                                            <div className="flex items-center gap-2">
                                                <input type="checkbox" checked={!!d.printer_reset_kasir} onChange={(ev) => set('printer_reset_kasir', ev.target.checked)} />
                                                <span>Default :</span>
                                                <input type="number" min="1" className={`${box} w-[70px] text-right`} value={d.printer_kasir_default} onChange={(ev) => set('printer_kasir_default', ev.target.value)} />
                                            </div>
                                        </Row>
                                        <Row label="Label Pembulatan :"><input className={`${box} w-[240px]`} value={d.printer_label_pembulatan || ''} onChange={(ev) => set('printer_label_pembulatan', ev.target.value)} /></Row>
                                    </>
                                )}
                            </div>
                        </div>
                        <div className="space-y-2">
                            <div className="flex items-start gap-2">
                                <div className="flex h-[110px] w-[150px] items-center justify-center border border-[#9ca3af] bg-white">
                                    {preview ? <img src={preview} alt="Logo" className="max-h-full max-w-full object-contain" /> : <span className="text-[11px] text-[#94a3b8]">Tanpa logo</span>}
                                </div>
                                <div className="flex flex-col gap-2">
                                    <input ref={fileRef} type="file" accept="image/png,image/jpeg,image/bmp" className="hidden" onChange={pick} />
                                    <button type="button" onClick={() => fileRef.current?.click()} className="win-btn h-[26px] rounded-[2px] px-3">Browse...</button>
                                    <button type="button" onClick={clear} className="win-btn h-[26px] rounded-[2px] px-3">Bersihkan</button>
                                </div>
                            </div>
                            {e.logo && <div className="text-[11px] text-[#b91c1c]">{e.logo}</div>}
                            <div className="flex items-center gap-2"><label>Ratio Logo :</label><input type="number" min="50" max="600" className={`${box} w-[80px] text-right`} value={d.printer_logo_ratio} onChange={(ev) => set('printer_logo_ratio', ev.target.value)} /></div>
                            <p className="text-[11px] text-[#475569]">Logo maksimal 200 x 200 piksel, ukuran file maks. 512 KB (PNG/JPG/BMP).</p>
                            <div className="mx-auto bg-white p-2 font-mono text-[10px] leading-snug shadow" style={{ width: `${widthPx}px` }}>
                                {preview && <img src={preview} alt="" className="mx-auto mb-1 max-h-[40px] object-contain" />}
                                <div className="text-center font-bold">NAMA TOKO</div>
                                {d.printer_header && <div className="text-center">{d.printer_header}</div>}
                                <div className="text-center">STRUK PENJUALAN</div>
                                <div className="my-1 border-t border-dashed border-black" />
                                <div className="flex justify-between"><span>Contoh Item</span><span>10.000</span></div>
                                <div className="my-1 border-t border-dashed border-black" />
                                {d.printer_catatan && <div className="text-center text-[9px]">{d.printer_catatan}</div>}
                                {d.printer_footer && <div className="mt-1 text-center font-semibold">{d.printer_footer}</div>}
                                <div className="mt-1 text-center text-[9px] text-[#64748b]">{d.printer_lebar} mm · {d.printer_copies} salinan</div>
                            </div>
                        </div>
                    </div>
                    <div className="flex justify-end gap-2 border-t border-[#c4ceda] p-3">
                        <button type="submit" disabled={form.processing} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.simpan} alt="" className="h-4 w-4" />Simpan</button>
                        <button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button>
                    </div>
                </form>
            </div>
        </RibbonLayout>
    );
}
