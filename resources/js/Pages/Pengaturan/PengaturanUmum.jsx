import React, { useRef, useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Pengaturan Umum';
const box = 'h-[22px] border border-[#8e9bab] bg-white px-1 text-[12px] text-[#111827] focus:border-[#3b82f6] focus:outline-none';
const TABS = ['Umum 1', 'Umum 2', 'Penjualan', 'Opsi Login Database', 'Background', 'System'];
const PRESETS = { biru: '#2f6db5', silver: '#a8b3c1', gelap: '#1f2937', hijau: '#2f855a' };

const Row = ({ label, children, error }) => (
    <div className="grid grid-cols-[260px_1fr] items-center gap-2 py-1">
        <label className="text-right leading-tight">{label}</label>
        <div>{children}{error && <div className="text-[11px] text-[#b91c1c]">{error}</div>}</div>
    </div>
);

/** Pengaturan Umum (Pengaturan/04-09): Umum 1 & 2, Penjualan, Opsi Login Database, Background, System. */
export default function PengaturanUmum({ settings, locations, connections }) {
    const { flash = {} } = usePage().props;
    const [tab, setTab] = useState(0);
    const fileRef = useRef(null);
    const [preview, setPreview] = useState(settings.background_url);
    const { background_url: _u, ...initial } = settings;
    const form = useForm({ settings: initial, background: null });
    const s = form.data.settings;
    const set = (k, v) => form.setData('settings', { ...form.data.settings, [k]: v });
    const err = (k) => form.errors[`settings.${k}`];

    const check = (k) => <input type="checkbox" checked={Boolean(s[k])} onChange={(e) => set(k, e.target.checked)} />;
    const num = (k, w = 90) => <input type="number" className={`${box} text-right`} style={{ width: w }} value={s[k] ?? ''} onChange={(e) => set(k, e.target.value)} />;
    const text = (k, w = 200) => <input className={box} style={{ width: w }} value={s[k] ?? ''} onChange={(e) => set(k, e.target.value)} />;
    const select = (k, options, w = 200) => (
        <select className={box} style={{ width: w }} value={s[k] ?? ''} onChange={(e) => set(k, e.target.value)}>
            {options.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
        </select>
    );
    const radios = (k, options) => (
        <div className="flex flex-col gap-0.5">
            {options.map(([v, l]) => (
                <label key={v} className="flex items-center gap-1.5"><input type="radio" name={k} checked={s[k] === v} onChange={() => set(k, v)} />{l}</label>
            ))}
        </div>
    );
    const harga = [['satu', 'Satu Harga'], ['multi', 'Multi Harga']];

    const submit = (e) => {
        e.preventDefault();
        form.post('/pengaturan/umum', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData('background', null) });
    };
    const pickBackground = (e) => {
        const file = e.target.files?.[0];
        if (file) { form.setData('background', file); setPreview(URL.createObjectURL(file)); set('background_mode', 'upload'); }
    };

    return (
        <RibbonLayout title="Pengaturan Umum - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <form onSubmit={submit} className="w-[860px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.pengaturan} alt="" className="h-4 w-4 object-contain" /><span>Pengaturan Umum</span></div>
                    <div className="p-3">
                        {(flash.success || Object.keys(form.errors).length > 0) && (
                            <div className={`mb-2 border px-2 py-1 ${flash.success && !Object.keys(form.errors).length ? 'border-[#86efac] bg-[#f0fdf4] text-[#166534]' : 'border-[#fca5a5] bg-[#fef2f2] text-[#991b1b]'}`}>
                                {Object.keys(form.errors).length ? Object.values(form.errors)[0] : flash.success}
                            </div>
                        )}
                        <div className="flex gap-px">
                            {TABS.map((t, i) => (
                                <button key={t} type="button" onClick={() => setTab(i)} className={`border border-[#b6c4d4] px-3 py-1 ${tab === i ? 'border-b-white bg-white' : 'bg-[#e1e7ee]'}`}>{t}</button>
                            ))}
                        </div>
                        <div className="min-h-[430px] border border-[#b6c4d4] bg-white p-4">
                            {tab === 0 && (
                                <div className="grid grid-cols-2 gap-x-6">
                                    <div>
                                        <Row label="Aktifkan Mode Kas Laci :">{check('kas_laci_aktif')}</Row>
                                        <Row label="Jumlah Hari Jatuh Tempo :" error={err('jatuh_tempo_hari')}>{num('jatuh_tempo_hari', 70)}</Row>
                                        <Row label="Jumlah Digit Angka :" error={err('digit_angka')}>{num('digit_angka', 70)}</Row>
                                        <Row label="Maximum Baris pada Pencarian :" error={err('maks_baris_pencarian')}>{num('maks_baris_pencarian', 70)}</Row>
                                        <Row label="Aktifkan Disain Report :">{check('disain_report_aktif')}</Row>
                                        <Row label="Tampil Gambar pada Transaksi :">{check('gambar_transaksi')}</Row>
                                        <Row label="Tampil Reminder Hutang Piutang :">{check('reminder_hutang_piutang')}</Row>
                                        <Row label="Konfirmasi Harga Jual lebih kecil dari harga pokok :">{check('konfirmasi_harga_jual_rendah')}</Row>
                                        <Row label="Pelanggan Umum/non member :">{text('pelanggan_umum', 160)}</Row>
                                        <Row label="Opsi Cara Pilih Pelanggan :">{select('cara_pilih_pelanggan', [['nama', 'Pilih dengan Nama'], ['kode', 'Pilih dengan Kode']], 160)}</Row>
                                        <Row label="Login Kantor :">{select('login_kantor', locations.map((l) => [l, l]), 100)}</Row>
                                    </div>
                                    <div>
                                        <Row label="Tampil konfirmasi ganti pelanggan pada penjualan :">{radios('konfirmasi_ganti_pelanggan', [['ya', 'Ya tampil'], ['tidak', 'Tidak tampil']])}</Row>
                                        <Row label="Pengecekan Stok pada Penjualan :">{radios('cek_stok_penjualan', [['tidak_cek', 'Tidak cek stok'], ['stok_minimum', 'Cek Stok Minimum'], ['jika_habis', 'Cek Jika Stok Habis'], ['habis_tidak_bisa_jual', 'Stok Habis tidak bisa Jual']])}</Row>
                                        <Row label="Model Opname Stok :">{radios('model_opname', [['semua', 'Tampil semua barang'], ['satu_per_satu', 'Scan satu per satu'], ['scan_simpan', 'Scan opname dan simpan']])}</Row>
                                        <Row label="Model Tambah Item :">{select('model_tambah_item', [['mode1', 'Mode 1'], ['mode2', 'Mode 2'], ['mode3', 'Mode 3']], 120)}</Row>
                                        <Row label="Mode Tampil Data :">{select('mode_tampil_data', [['masih_dijual', 'Tampil yang masih dijual'], ['semua', 'Tampil semua']], 190)}</Row>
                                        <Row label="Mode Tampil Baris Item :">{select('mode_baris_item', [['satuan', 'Tampil Sesuai Satuan'], ['semua', 'Tampil Semua Satuan']], 190)}</Row>
                                    </div>
                                </div>
                            )}
                            {tab === 1 && (
                                <div className="grid grid-cols-2 gap-x-6">
                                    <div>
                                        <Row label="Aktifkan Kolom Merek pada Semua Transaksi :">{check('kolom_merek')}</Row>
                                        <Row label="Aktifkan Kolom Info pada Semua Transaksi :">{check('kolom_info')}</Row>
                                        <Row label="Aktifkan Pilih Customer langsung tampil Sales :">{check('pilih_customer_sales')}</Row>
                                        <div className="py-1 text-center text-[11.5px]">Tombol Edit bisa melihat data apabila hak akses edit dimatikan</div>
                                        <Row label="(Grup Master Data) :">{check('edit_lihat_master')}</Row>
                                        <Row label="(Grup Pembelian) :">{check('edit_lihat_pembelian')}</Row>
                                        <Row label="(Grup Penjualan) :">{check('edit_lihat_penjualan')}</Row>
                                        <Row label="(Grup Akuntansi) :">{check('edit_lihat_akuntansi')}</Row>
                                    </div>
                                    <div>
                                        <Row label="Cetak Retur Menggunakan :">{radios('cetak_retur', [['umum', 'Printer Umum'], ['mini', 'Mini Printer (Sesuai setting mini printer)']])}</Row>
                                        <Row label="Pajak Pada Menu Pembelian :">
                                            <div className="flex items-center gap-2">{check('pajak_pembelian_aktif')}<span>Jenis Pajak :</span>{text('pajak_pembelian_jenis', 110)}</div>
                                            <div className="mt-1 flex items-center gap-2"><span className="w-[88px] text-right">Nominal (%) :</span>{num('pajak_pembelian_persen', 80)}</div>
                                        </Row>
                                        <Row label="Pajak Pada Menu Penjualan :">
                                            <div className="flex items-center gap-2">{check('pajak_penjualan_aktif')}<span>Jenis Pajak :</span>{text('pajak_penjualan_jenis', 110)}</div>
                                            <div className="mt-1 flex items-center gap-2"><span className="w-[88px] text-right">Nominal (%) :</span>{num('pajak_penjualan_persen', 80)}</div>
                                        </Row>
                                        <Row label="Data Perusahaan diambil dari :">{radios('data_perusahaan_dari', [['perusahaan', 'Data Perusahaan'], ['gudang', 'Gudang/Departemen']])}</Row>
                                    </div>
                                </div>
                            )}
                            {tab === 2 && (
                                <div>
                                    <Row label="Penentuan Harga Jual dari Pengaturan :">{check('harga_dari_pengaturan')}</Row>
                                    <Row label="Harga Jual pada Pesanan Penjualan :">{select('harga_pesanan_penjualan', harga, 170)}</Row>
                                    <Row label="Harga Jual pada Penjualan :">{select('harga_penjualan', harga, 170)}</Row>
                                    <Row label="Harga Jual pada Kasir :">{select('harga_kasir', harga, 170)}</Row>
                                    <Row label="Aktifkan Pembulatan :"><label className="flex items-center gap-2">{check('pembulatan_aktif')}Untuk Total Akhir pada Kasir dan Penjualan</label></Row>
                                    <Row label="Cek Pecahan Terkecil :">{select('pecahan_terkecil', [['100', '100'], ['500', '500'], ['1000', '1000'], ['custom', 'Custom']], 170)}</Row>
                                    <Row label="Isi Pecahan Terkecil (custom) :" error={err('pecahan_custom')}><div className="flex items-center gap-2">{num('pecahan_custom', 120)}<span>pecahan yang masih berlaku</span></div></Row>
                                </div>
                            )}
                            {tab === 3 && (
                                <div>
                                    <Row label="Langsung Terhubung ke Database saat buka program :">{check('langsung_terhubung')}</Row>
                                    <Row label="Server :">{text('login_server', 240)}</Row>
                                    <Row label="Database :">
                                        <select className={box} style={{ width: 240 }} value={s.login_database ?? ''} onChange={(e) => set('login_database', e.target.value)}>
                                            <option value="" />
                                            {connections.map((c) => <option key={c.id} value={c.name}>{c.display_name}</option>)}
                                        </select>
                                    </Row>
                                </div>
                            )}
                            {tab === 4 && (
                                <div className="space-y-3">
                                    <Row label="Mode Background :">{radios('background_mode', [['default', 'Bawaan'], ['preset', 'Pilih warna'], ['upload', 'Gambar unggahan']])}</Row>
                                    {s.background_mode === 'preset' && (
                                        <Row label="Pilihan warna :">
                                            <div className="flex gap-2">{Object.entries(PRESETS).map(([k, c]) => (
                                                <button key={k} type="button" title={k} onClick={() => set('background_preset', k)} style={{ background: c }}
                                                    className={`h-[34px] w-[54px] border-2 ${s.background_preset === k ? 'border-[#f59e0b]' : 'border-[#94a3b8]'}`} />
                                            ))}</div>
                                        </Row>
                                    )}
                                    <Row label="Gambar Workspace :" error={form.errors.background}>
                                        <div className="flex items-start gap-3">
                                            <div className="flex h-[110px] w-[180px] items-center justify-center border border-[#9ca3af] bg-[#f8fafc]">
                                                {preview ? <img src={preview} alt="" className="max-h-full max-w-full object-contain" /> : <span className="text-[11px] text-[#94a3b8]">Belum ada gambar</span>}
                                            </div>
                                            <div className="flex flex-col gap-2">
                                                <input ref={fileRef} type="file" accept="image/png,image/jpeg,image/webp" className="hidden" onChange={pickBackground} />
                                                <button type="button" onClick={() => fileRef.current?.click()} className="win-btn h-[26px] rounded-[2px] px-3">Browse...</button>
                                                <span className="text-[10.5px] text-[#64748b]">PNG/JPG/WEBP, maks. 3 MB</span>
                                            </div>
                                        </div>
                                    </Row>
                                </div>
                            )}
                            {tab === 5 && (
                                <div className="grid grid-cols-[260px_1fr] gap-4">
                                    <label className="pt-1 text-right">Excel Driver untuk Import Data dari Excel :</label>
                                    <div className="grid grid-cols-2 gap-4">
                                        {radios('excel_driver', [['jet', 'Jet.OLEDB.4.0'], ['ace', 'ACE.OLEDB.12.0']])}
                                        <div className="text-[11.5px] leading-relaxed">
                                            <div>Jet.OLEDB.4.0 : Office 2000 s/d 2003</div>
                                            <div>ACE.OLEDB.12.0 : Office 2007 keatas</div>
                                            <div>ACE.OLEDB.12.0 : Harus Memakai Microsoft Database Engine</div>
                                        </div>
                                    </div>
                                </div>
                            )}
                        </div>
                        <div className="mt-2 flex justify-end gap-2">
                            <button type="submit" disabled={form.processing} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.simpan} alt="" className="h-4 w-4" />{form.processing ? 'Menyimpan...' : 'Simpan'}</button>
                            <button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button>
                        </div>
                    </div>
                </form>
            </div>
        </RibbonLayout>
    );
}
