import React, { useEffect, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import ActionToolbar from '../../../Components/Desktop/ActionToolbar';
import DataTable from '../../../Components/Desktop/DataTable';
import DesktopModal from '../../../Components/Desktop/DesktopModal';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

const PERIOD_TYPES = [
    { value: 'tanggal', label: 'Berdasarkan Tanggal' },
    { value: 'hari', label: 'Hari Tertentu' },
    { value: 'jam', label: 'Jam Tertentu' },
    { value: 'selamanya', label: 'Selamanya' },
];

const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

export default function DiskonPeriode({ discounts = [], items = [] }) {
    const { auth, flash } = usePage().props;
    const perms = auth?.permissions?.['master.diskon'] || {};
    const isSuper = Boolean(auth?.user?.user_group?.is_super_admin);

    const canCreate = isSuper || Boolean(perms.create);
    const canEdit = isSuper || Boolean(perms.edit);
    const canDelete = isSuper || Boolean(perms.delete);

    const [selectedRow, setSelectedRow] = useState(discounts[0] || null);
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState(null);

    const form = useForm({
        kode: '',
        nama: '',
        tipe_periode: 'tanggal',
        tanggal_mulai: '',
        tanggal_selesai: '',
        hari_aktif: [],
        jam_mulai: '08:00',
        jam_selesai: '17:00',
        pot_1: 0,
        pot_2: 0,
        pot_3: 0,
        pot_4: 0,
        prioritas: 1,
        is_active: true,
        applies_to_all: true,
        item_ids: [],
    });

    useEffect(() => {
        if (discounts.length === 0) setSelectedRow(null);
        else if (!selectedRow || !discounts.some((d) => d.id === selectedRow.id)) setSelectedRow(discounts[0]);
    }, [discounts]);

    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.setData({
            kode: '',
            nama: '',
            tipe_periode: 'tanggal',
            tanggal_mulai: '',
            tanggal_selesai: '',
            hari_aktif: [],
            jam_mulai: '08:00',
            jam_selesai: '17:00',
            pot_1: 0,
            pot_2: 0,
            pot_3: 0,
            pot_4: 0,
            prioritas: 1,
            is_active: true,
            applies_to_all: true,
            item_ids: [],
        });
        setModalOpen(true);
    };

    const openEdit = (row) => {
        setEditing(row);
        form.setData({
            kode: row.kode,
            nama: row.nama || '',
            tipe_periode: row.tipe_periode || 'tanggal',
            tanggal_mulai: row.tanggal_mulai || '',
            tanggal_selesai: row.tanggal_selesai || '',
            hari_aktif: row.hari_aktif || [],
            jam_mulai: row.jam_mulai || '08:00',
            jam_selesai: row.jam_selesai || '17:00',
            pot_1: row.pot_1 ?? 0,
            pot_2: row.pot_2 ?? 0,
            pot_3: row.pot_3 ?? 0,
            pot_4: row.pot_4 ?? 0,
            prioritas: row.prioritas ?? 1,
            is_active: Boolean(row.is_active),
            applies_to_all: Boolean(row.applies_to_all),
            item_ids: (row.items || []).map((i) => i.id),
        });
        setModalOpen(true);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (editing) {
            form.put(`/master/diskon/${editing.id}`, { onSuccess: () => setModalOpen(false) });
        } else {
            form.post('/master/diskon', { onSuccess: () => setModalOpen(false) });
        }
    };

    const handleDelete = () => {
        if (!selectedRow) return;
        if (!window.confirm(`Hapus diskon periode ${selectedRow.kode}?`)) return;
        router.delete(`/master/diskon/${selectedRow.id}`);
    };

    const columns = [
        { key: 'kode', label: 'Kode Potongan', className: 'w-32 font-mono font-medium' },
        {
            key: 'tipe_periode',
            label: 'Tipe Periode',
            className: 'min-w-[200px]',
            render: (r) => {
                const label = PERIOD_TYPES.find((p) => p.value === r.tipe_periode)?.label || r.tipe_periode;
                if (r.tipe_periode === 'tanggal') {
                    return `${label} (${r.tanggal_mulai || '-'} s/d ${r.tanggal_selesai || '-'})`;
                }
                if (r.tipe_periode === 'hari') {
                    return `${label} (${(r.hari_aktif || []).join(', ')})`;
                }
                if (r.tipe_periode === 'jam') {
                    return `${label} (${r.jam_mulai || '-'} - ${r.jam_selesai || '-'})`;
                }
                return label;
            },
        },
        {
            key: 'pot_1',
            label: 'Potongan (%)',
            className: 'w-36 font-mono',
            render: (r) =>
                [r.pot_1, r.pot_2, r.pot_3, r.pot_4]
                    .map((v) => Number(v || 0))
                    .filter((v) => v > 0)
                    .map((v) => `${v}%`)
                    .join(' + ') || '0%',
        },
        {
            key: 'applies_to_all',
            label: 'Cakupan Item',
            className: 'w-32',
            render: (r) => (r.applies_to_all ? 'Semua Item' : `${r.items_count || 0} Item`),
        },
        {
            key: 'is_active',
            label: 'Aktif',
            className: 'w-20 text-center',
            render: (r) => (r.is_active ? 'Ya' : 'Tidak'),
        },
        { key: 'prioritas', label: 'Prioritas', className: 'w-20 text-right tabular-nums' },
    ];

    return (
        <RibbonLayout
            title="Daftar Disk./Potongan - i P o s 4.0.9.0"
            activeWorkspaceTab="Daftar Disk./Potongan"
            initialRibbon="master"
            shortcutHints="[F11] : Simpan, [F12] : Batal, [CTRL+END] : Keluar"
        >
            <Head title="Daftar Diskon Periode" />

            <div className="flex flex-1 flex-col overflow-hidden bg-white">
                {flash?.success && (
                    <div className="border-b border-[#bbf7d0] bg-[#f0fdf4] px-3 py-1 text-[11px] text-[#166534]">
                        {flash.success}
                    </div>
                )}

                <div className="flex-1 overflow-auto p-2">
                    <DataTable
                        columns={columns}
                        rows={discounts}
                        selectedId={selectedRow?.id}
                        onSelect={setSelectedRow}
                        onDoubleClick={(row) => canEdit && openEdit(row)}
                        emptyText="Belum ada data diskon periode."
                    />
                </div>

                <ActionToolbar
                    leftActions={[
                        {
                            key: 'add',
                            label: 'Tambah',
                            icon: BITMAPS.tambah,
                            disabled: !canCreate,
                            onClick: openCreate,
                        },
                        {
                            key: 'edit',
                            label: 'Edit',
                            icon: BITMAPS.edit,
                            disabled: !selectedRow || !canEdit,
                            onClick: () => selectedRow && openEdit(selectedRow),
                        },
                        {
                            key: 'delete',
                            label: 'Hapus',
                            icon: BITMAPS.hapus,
                            disabled: !selectedRow || !canDelete,
                            onClick: handleDelete,
                        },
                    ]}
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

            <DesktopModal
                open={modalOpen}
                title={editing ? `Edit Diskon Periode (${editing.kode})` : 'Tambah Diskon Periode'}
                onClose={() => setModalOpen(false)}
                widthClass="max-w-2xl"
            >
                <form onSubmit={handleSubmit} className="space-y-3 p-3 text-[12px]">
                    <div className="grid grid-cols-1 gap-2.5 md:grid-cols-2">
                        <div>
                            <label className="mb-0.5 block font-medium">Kode Potongan</label>
                            <input
                                type="text"
                                required
                                value={form.data.kode}
                                onChange={(e) => form.setData('kode', e.target.value)}
                                className="win-input h-7 w-full font-mono"
                            />
                        </div>
                        <div>
                            <label className="mb-0.5 block font-medium">Nama Promo</label>
                            <input
                                type="text"
                                value={form.data.nama}
                                onChange={(e) => form.setData('nama', e.target.value)}
                                className="win-input h-7 w-full"
                            />
                        </div>
                        <div>
                            <label className="mb-0.5 block font-medium">Tipe Periode</label>
                            <select
                                value={form.data.tipe_periode}
                                onChange={(e) => form.setData('tipe_periode', e.target.value)}
                                className="win-input h-7 w-full"
                            >
                                {PERIOD_TYPES.map((pt) => (
                                    <option key={pt.value} value={pt.value}>
                                        {pt.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <label className="mb-0.5 block font-medium">Prioritas</label>
                            <input
                                type="number"
                                min="1"
                                value={form.data.prioritas}
                                onChange={(e) => form.setData('prioritas', e.target.value)}
                                className="win-input h-7 w-24 text-right"
                            />
                        </div>
                    </div>

                    {form.data.tipe_periode === 'tanggal' && (
                        <div className="grid grid-cols-2 gap-2.5">
                            <div>
                                <label className="mb-0.5 block font-medium">Tanggal Mulai</label>
                                <input
                                    type="date"
                                    value={form.data.tanggal_mulai}
                                    onChange={(e) => form.setData('tanggal_mulai', e.target.value)}
                                    className="win-input h-7 w-full"
                                />
                            </div>
                            <div>
                                <label className="mb-0.5 block font-medium">Tanggal Selesai</label>
                                <input
                                    type="date"
                                    value={form.data.tanggal_selesai}
                                    onChange={(e) => form.setData('tanggal_selesai', e.target.value)}
                                    className="win-input h-7 w-full"
                                />
                            </div>
                        </div>
                    )}

                    {form.data.tipe_periode === 'hari' && (
                        <div>
                            <label className="mb-1 block font-medium">Hari Aktif</label>
                            <div className="flex flex-wrap gap-3">
                                {DAYS.map((day) => (
                                    <label key={day} className="flex cursor-pointer items-center gap-1">
                                        <input
                                            type="checkbox"
                                            checked={form.data.hari_aktif.includes(day)}
                                            onChange={(e) => {
                                                const next = e.target.checked
                                                    ? [...form.data.hari_aktif, day]
                                                    : form.data.hari_aktif.filter((d) => d !== day);
                                                form.setData('hari_aktif', next);
                                            }}
                                        />
                                        <span>{day}</span>
                                    </label>
                                ))}
                            </div>
                        </div>
                    )}

                    {form.data.tipe_periode === 'jam' && (
                        <div className="grid grid-cols-2 gap-2.5">
                            <div>
                                <label className="mb-0.5 block font-medium">Jam Mulai</label>
                                <input
                                    type="time"
                                    value={form.data.jam_mulai}
                                    onChange={(e) => form.setData('jam_mulai', e.target.value)}
                                    className="win-input h-7 w-full"
                                />
                            </div>
                            <div>
                                <label className="mb-0.5 block font-medium">Jam Selesai</label>
                                <input
                                    type="time"
                                    value={form.data.jam_selesai}
                                    onChange={(e) => form.setData('jam_selesai', e.target.value)}
                                    className="win-input h-7 w-full"
                                />
                            </div>
                        </div>
                    )}

                    <div className="grid grid-cols-4 gap-2">
                        {['pot_1', 'pot_2', 'pot_3', 'pot_4'].map((pk, idx) => (
                            <div key={pk}>
                                <label className="mb-0.5 block font-medium">Pot. {idx + 1} (%)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    max="100"
                                    value={form.data[pk]}
                                    onChange={(e) => form.setData(pk, e.target.value)}
                                    className="win-input h-7 w-full text-right"
                                />
                            </div>
                        ))}
                    </div>

                    <div className="flex items-center gap-6">
                        <label className="flex cursor-pointer items-center gap-1.5">
                            <input
                                type="checkbox"
                                checked={form.data.is_active}
                                onChange={(e) => form.setData('is_active', e.target.checked)}
                            />
                            <span>Aktif</span>
                        </label>
                        <label className="flex cursor-pointer items-center gap-1.5">
                            <input
                                type="checkbox"
                                checked={form.data.applies_to_all}
                                onChange={(e) => form.setData('applies_to_all', e.target.checked)}
                            />
                            <span>Berlaku untuk Semua Item</span>
                        </label>
                    </div>

                    {!form.data.applies_to_all && (
                        <div>
                            <label className="mb-1 block font-medium">Pilih Item Tertentu</label>
                            <div className="max-h-36 overflow-y-auto border border-[#cbd5e1] p-1.5">
                                {items.map((it) => (
                                    <label key={it.id} className="flex cursor-pointer items-center gap-2 py-0.5 text-[11px]">
                                        <input
                                            type="checkbox"
                                            checked={form.data.item_ids.includes(it.id)}
                                            onChange={(e) => {
                                                const next = e.target.checked
                                                    ? [...form.data.item_ids, it.id]
                                                    : form.data.item_ids.filter((id) => id !== it.id);
                                                form.setData('item_ids', next);
                                            }}
                                        />
                                        <span className="font-mono">{it.kode}</span>
                                        <span>{it.nama}</span>
                                    </label>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className="flex justify-end gap-2 border-t border-[#e2e8f0] pt-2">
                        <button type="button" onClick={() => setModalOpen(false)} className="win-btn px-3 py-1">
                            Batal
                        </button>
                        <button type="submit" disabled={form.processing} className="win-btn px-3 py-1 font-semibold">
                            Simpan
                        </button>
                    </div>
                </form>
            </DesktopModal>
        </RibbonLayout>
    );
}
