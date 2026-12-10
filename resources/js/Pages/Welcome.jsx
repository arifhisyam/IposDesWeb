import React, { useState } from 'react';
import { Head } from '@inertiajs/react';
import RibbonLayout from '../Components/Desktop/RibbonLayout';
import ActionToolbar from '../Components/Desktop/ActionToolbar';
import DataTable from '../Components/Desktop/DataTable';
import DesktopModal from '../Components/Desktop/DesktopModal';
import { BITMAPS } from '../Components/Desktop/AssetMap';

const SAMPLE_ITEMS = [
    { id: 1, kode: 'ITM-0001', nama: 'Beras Pandan Wangi 5kg', satuan: 'SAK', stok: 24, harga_beli: 68000, harga_jual: 74500 },
    { id: 2, kode: 'ITM-0002', nama: 'Minyak Goreng Bimoli 2L', satuan: 'PCH', stok: 56, harga_beli: 33500, harga_jual: 37000 },
    { id: 3, kode: 'ITM-0003', nama: 'Gula Pasir Gulaku 1kg', satuan: 'PCS', stok: 40, harga_beli: 16200, harga_jual: 18000 },
];

export default function Welcome({ assetStats = {} }) {
    const [selectedRow, setSelectedRow] = useState(SAMPLE_ITEMS[0]);
    const [showDemoModal, setShowDemoModal] = useState(false);
    const [statusMessage, setStatusMessage] = useState(
        'Fase 0 selesai: Laravel + React + Inertia + Tailwind CSS & Asset iPos 4.0 siap digunakan.'
    );

    const columns = [
        { key: 'kode', label: 'Kode Item', width: '110px' },
        { key: 'nama', label: 'Nama Item' },
        { key: 'satuan', label: 'Satuan', width: '80px', align: 'center' },
        { key: 'stok', label: 'Stok', width: '75px', align: 'right' },
        {
            key: 'harga_beli',
            label: 'Harga Pokok',
            width: '120px',
            align: 'right',
            render: (row) => row.harga_beli.toLocaleString('id-ID'),
        },
        {
            key: 'harga_jual',
            label: 'Harga Jual',
            width: '120px',
            align: 'right',
            render: (row) => row.harga_jual.toLocaleString('id-ID'),
        },
    ];

    return (
        <RibbonLayout
            activeWorkspaceTab="Setup Fase 0"
            statusText={statusMessage}
            onMenuSelect={(key, item) => setStatusMessage(`Menu dipilih: ${item?.label || key} (akan diimplementasikan di fase berikutnya)`)}
        >
            <Head title="Setup Fase 0" />

            <div className="flex flex-1 flex-col overflow-hidden bg-[#f0f0f0] p-2 gap-2">
                {/* Banner with background asset preview */}
                <div
                    className="relative flex items-center justify-between overflow-hidden rounded-[2px] border border-[#94a3b8] bg-cover bg-center px-5 py-4 text-white shadow-sm"
                    style={{
                        backgroundImage: `url('${BITMAPS.bgMain}')`,
                        backgroundColor: '#0077cc',
                    }}
                >
                    <div>
                        <div className="text-[11px] uppercase tracking-wider text-white/85">
                            Foundation Ready • iPos Web 4.0
                        </div>
                        <h1 className="text-[20px] font-bold tracking-wide drop-shadow">
                            PROGRAM TOKO iPos 4.0 — WEB EDITION
                        </h1>
                        <p className="mt-0.5 text-[11.5px] text-white/95">
                            Bitmaps: {assetStats.bitmaps ?? 820} file • Icons: {assetStats.icons ?? 142} file •
                            Komponen UI Desktop &lt;ActionToolbar /&gt;, &lt;DataTable /&gt;, &lt;DesktopModal /&gt; aktif.
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => setShowDemoModal(true)}
                        className="win-btn flex items-center gap-1.5 rounded-[2px] px-3 py-1.5 text-[11.5px] font-medium text-[#1e293b]"
                    >
                        <img src={BITMAPS.database} alt="" className="h-4 w-4 object-contain" />
                        <span>Uji Komponen Modal</span>
                    </button>
                </div>

                {/* DataTable Preview */}
                <div className="flex flex-1 flex-col overflow-hidden border border-[#b6c4d4] bg-white">
                    <div className="border-b border-[#cbd5e1] bg-[#f8fafc] px-2.5 py-1.5 text-[11.5px] font-medium text-[#1e293b]">
                        Pratinjau Grid &lt;DataTable /&gt; &amp; &lt;ActionToolbar /&gt; (Klik baris untuk memilih)
                    </div>
                    <DataTable
                        columns={columns}
                        rows={SAMPLE_ITEMS}
                        selectedKey={selectedRow?.id}
                        onSelectRow={(row) => {
                            setSelectedRow(row);
                            setStatusMessage(`Item dipilih: ${row.kode} - ${row.nama}`);
                        }}
                        className="border-0"
                    />
                    <ActionToolbar
                        navigation={{
                            indicator: selectedRow ? `${selectedRow.id}/${SAMPLE_ITEMS.length}` : '-',
                            hasPrev: selectedRow?.id > 1,
                            hasNext: selectedRow?.id < SAMPLE_ITEMS.length,
                            onPrev: () => {
                                const prev = SAMPLE_ITEMS.find((i) => i.id === (selectedRow?.id ?? 2) - 1);
                                if (prev) setSelectedRow(prev);
                            },
                            onNext: () => {
                                const next = SAMPLE_ITEMS.find((i) => i.id === (selectedRow?.id ?? 0) + 1);
                                if (next) setSelectedRow(next);
                            },
                        }}
                        actions={[
                            { key: 'baru', onClick: () => setStatusMessage('Tombol Baru diklik') },
                            { key: 'edit', disabled: !selectedRow, onClick: () => setStatusMessage(`Edit: ${selectedRow?.nama}`) },
                            { key: 'hapus', disabled: !selectedRow, onClick: () => setStatusMessage(`Hapus: ${selectedRow?.nama}`) },
                            { key: 'simpan', onClick: () => setStatusMessage('Tombol Simpan diklik') },
                            { key: 'cetak', onClick: () => setStatusMessage('Tombol Cetak diklik') },
                            { key: 'tutup', align: 'right', onClick: () => setStatusMessage('Tombol Tutup diklik') },
                        ]}
                    />
                </div>
            </div>

            <DesktopModal
                open={showDemoModal}
                onClose={() => setShowDemoModal(false)}
                title="Pratinjau DesktopModal (Siap untuk Fase 1: Koneksi DB & Login)"
                icon={BITMAPS.userSmall}
            >
                <div className="p-4 text-[12px] text-[#1e293b]">
                    <div className="flex items-center gap-3">
                        <img src={BITMAPS.userLogin} alt="Login Preview" className="h-16 w-16 object-contain" />
                        <p className="leading-relaxed">
                            Setup Fase 0 berhasil. Seluruh asset di <code>public/assets/</code> dan komponen reusable
                            sudah siap digunakan untuk membangun <strong>Fase 1: Koneksi Database &amp; Form Login</strong>.
                        </p>
                    </div>
                </div>
                <ActionToolbar
                    actions={[
                        {
                            key: 'simpan',
                            label: 'OK',
                            icon: BITMAPS.check,
                            align: 'right',
                            onClick: () => setShowDemoModal(false),
                        },
                    ]}
                />
            </DesktopModal>
        </RibbonLayout>
    );
}
