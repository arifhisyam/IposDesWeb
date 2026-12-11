import React from 'react';
import { Head } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

const TAB = 'Pengaturan Periode Akuntansi';
const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const fmt = (iso) => iso.split('-').reverse().join('/');
const ro = 'h-[22px] border border-[#c4ceda] bg-[#eef1f5] px-2 leading-[20px] text-[#6b7280]';

/** Pengaturan Periode Akuntansi (Pengaturan/10): baca-saja. Periode berubah lewat Proses Bulanan/Tahunan. */
export default function PeriodeAkuntansi({ period }) {
    return (
        <RibbonLayout title="Pengaturan Periode Akuntansi - i P o s 4.0.9.0" initialRibbon="pengaturan" activeWorkspaceTab={TAB} shortcutHints="[CTRL+END] : Keluar">
            <Head title={TAB} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <div className="w-[560px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.pengaturan} alt="" className="h-4 w-4 object-contain" /><span>Pengaturan Periode Akuntansi</span></div>
                    <div className="space-y-3 p-3">
                        <fieldset className="border border-[#b6c4d4] p-3">
                            <legend className="px-1">Setting Akuntansi</legend>
                            <div className="grid grid-cols-[210px_1fr] items-center gap-2">
                                <label className="text-right">Saldo Awal Periode Akuntansi sedang berjalan :</label><div className={`${ro} w-[160px]`}>Januari</div>
                                <label className="text-right">Tahun Periode Akuntansi Sedang berjalan :</label><div className={`${ro} w-[80px]`}>{period.tahun}</div>
                                <label className="text-right">Bulan Akhir Periode :</label><div className={`${ro} w-[160px]`}>{MONTHS[period.bulan_akhir - 1]}</div>
                                <span /><span>{fmt(period.dari)} s/d {fmt(period.sampai)}</span>
                            </div>
                        </fieldset>
                        <fieldset className="border border-[#b6c4d4] p-3">
                            <legend className="px-1">Setting Periode mulai menggunakan program</legend>
                            <div className="grid grid-cols-[210px_1fr] items-center gap-2">
                                <label className="text-right">Bulan &amp; Tahun Mulai akuntansi :</label>
                                <div className="flex gap-2"><div className={`${ro} w-[160px]`}>{MONTHS[period.mulai_bulan - 1]}</div><div className={`${ro} w-[80px]`}>{period.mulai_tahun}</div></div>
                            </div>
                            <p className="mt-3 font-semibold text-[#dc2626]">Apabila anda telah memasukan/menginput Saldo Awal, Baik Hutang Piutang dan Persediaan disarankan untuk tidak mengubah setting Periode mulai menggunakan program, pengubahan setting akan mengakibatkan kesalahan perhitungan data.</p>
                        </fieldset>
                        <p className="text-[11px] text-[#475569]">Periode dikunci lewat menu Proses Bulanan dan ditutup lewat Proses Tahunan; pengaturan ini tidak dapat diubah langsung.</p>
                        <div className="flex justify-end"><button type="button" onClick={() => closeWorkspaceTab(TAB)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button></div>
                    </div>
                </div>
            </div>
        </RibbonLayout>
    );
}
