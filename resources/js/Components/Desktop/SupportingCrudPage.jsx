import React, { useEffect, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from './RibbonLayout';
import DataTable from './DataTable';
import ActionToolbar from './ActionToolbar';
import DesktopModal from './DesktopModal';
import { BITMAPS } from './AssetMap';

/**
 * Reusable CRUD list + modal form for Master Data Pendukung screens.
 */
export default function SupportingCrudPage({
    title,
    tabTitle = title,
    baseUrl,
    rows = [],
    columns = [],
    fields = [],
    initialValues = {},
    filters = {},
    searchPlaceholder = 'Cari kode atau nama...',
    modalIcon = BITMAPS.daftarItem,
    modalWidthClass = 'w-[440px]',
    modalColumns = 1,
    saldoAwalUrl = null,
    hideSearch = false,
}) {
    const { flash } = usePage().props;
    const [selectedRow, setSelectedRow] = useState(rows[0] || null);
    const [search, setSearch] = useState(filters.search || '');
    const [modalOpen, setModalOpen] = useState(false);
    const [editingId, setEditingId] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [statusMessage, setStatusMessage] = useState(flash?.success || '');

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm(initialValues);

    useEffect(() => {
        if (flash?.success) {
            setStatusMessage(flash.success);
        }
    }, [flash?.success]);

    useEffect(() => {
        if (rows.length === 0) {
            setSelectedRow(null);
            return;
        }
        const match = selectedRow ? rows.find((r) => r.id === selectedRow.id) : null;
        setSelectedRow(match || rows[0]);
    }, [rows]);

    const openCreate = () => {
        clearErrors();
        setEditingId(null);
        setData({ ...initialValues });
        setModalOpen(true);
    };

    const openEdit = (row = selectedRow) => {
        if (!row) return;
        clearErrors();
        setEditingId(row.id);
        const nextData = { ...initialValues };
        for (const field of fields) {
            nextData[field.name] = row[field.name] ?? initialValues[field.name] ?? '';
        }
        setData(nextData);
        setModalOpen(true);
    };

    useEffect(() => {
        const onKeyDown = (e) => {
            if (modalOpen || deleteTarget) return;
            if (e.key === 'F9') {
                e.preventDefault();
                openCreate();
            } else if (e.key === 'F11' && selectedRow) {
                e.preventDefault();
                openEdit(selectedRow);
            } else if (e.key === 'F12' && selectedRow) {
                e.preventDefault();
                setDeleteTarget(selectedRow);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [modalOpen, deleteTarget, selectedRow]);

    const handleSearchSubmit = (e) => {
        e.preventDefault();
        router.get(baseUrl, { search, sort: filters.sort, dir: filters.dir }, { preserveState: true, replace: true });
    };

    const handleSort = (colKey) => {
        const nextDir = filters.sort === colKey && filters.dir === 'asc' ? 'desc' : 'asc';
        router.get(baseUrl, { search, sort: colKey, dir: nextDir }, { preserveState: true, replace: true });
    };

    const handleSave = (e) => {
        e.preventDefault();
        if (editingId) {
            put(`${baseUrl}/${editingId}`, {
                onSuccess: () => {
                    setModalOpen(false);
                    reset();
                },
            });
        } else {
            post(baseUrl, {
                onSuccess: () => {
                    setModalOpen(false);
                    reset();
                },
            });
        }
    };

    const handleConfirmDelete = () => {
        if (!deleteTarget) return;
        router.delete(`${baseUrl}/${deleteTarget.id}`, {
            onSuccess: () => setDeleteTarget(null),
        });
    };

    const selectedIdx = selectedRow ? rows.findIndex((r) => r.id === selectedRow.id) : -1;

    return (
        <RibbonLayout
            activeWorkspaceTab={tabTitle}
            shortcutHints="[F9] : Baru, [F11] : Edit, [F12] : Hapus, [CTRL+END] : Keluar"
            statusText={statusMessage}
        >
            <Head title={title} />

            <div className="flex flex-1 flex-col overflow-hidden bg-[#f0f0f0]">
                {/* Filter / Search Bar */}
                {!hideSearch && <form
                    onSubmit={handleSearchSubmit}
                    className="flex flex-wrap items-center gap-2 border-b border-[#c4ceda] bg-[#f4f7fb] px-2.5 py-1.5"
                >
                    <label htmlFor="kata-kunci" className="text-[11.5px] font-medium text-[#1e293b]">
                        Kata Kunci :
                    </label>
                    <input
                        id="kata-kunci"
                        type="text"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder={searchPlaceholder}
                        className="win-input h-[24px] flex-1 min-w-[200px] px-2 text-[12px]"
                    />
                    <button
                        type="submit"
                        title="Cari"
                        className="win-btn flex h-[24px] items-center gap-1 rounded-[2px] px-2.5 text-[11.5px]"
                    >
                        <img src={BITMAPS.cari} alt="" className="h-3.5 w-3.5 object-contain" />
                        <span>Cari</span>
                    </button>
                    <label className="ml-2 text-[11.5px] font-medium text-[#1e293b]">Urut berdasar :</label>
                    <select
                        value={filters.sort || columns[0]?.key}
                        onChange={(e) => router.get(baseUrl, { search, sort: e.target.value, dir: filters.dir || 'asc' }, { preserveState: true, replace: true })}
                        className="win-input h-[24px] w-[130px] px-1 text-[12px]"
                    >
                        {columns.filter((c) => c.sortable !== false).map((c) => <option key={c.key} value={c.key}>{c.label}</option>)}
                    </select>
                    {['asc', 'desc'].map((d) => (
                        <button key={d} type="button" title={d === 'asc' ? 'Urut naik' : 'Urut turun'}
                            onClick={() => router.get(baseUrl, { search, sort: filters.sort || columns[0]?.key, dir: d }, { preserveState: true, replace: true })}
                            className={`win-btn h-[24px] w-[26px] rounded-[2px] ${(filters.dir || 'asc') === d ? 'bg-[#cfe3fb]' : ''}`}>{d === 'asc' ? '▲' : '▼'}</button>
                    ))}
                    <span className="ml-auto text-[11.5px] font-bold">{rows.length ? `Total data yang ditemukan : ${rows.length}` : 'Tidak ada data yang ditemukan.'}</span>
                    {filters.search && (
                        <button
                            type="button"
                            onClick={() => {
                                setSearch('');
                                router.get(baseUrl, {}, { preserveState: true, replace: true });
                            }}
                            className="win-btn flex h-[24px] items-center gap-1 rounded-[2px] px-2 text-[11.5px]"
                        >
                            <img src={BITMAPS.refresh} alt="" className="h-3.5 w-3.5 object-contain" />
                            <span>Reset</span>
                        </button>
                    )}
                </form>}

                {flash?.success && (
                    <div className="border-b border-[#bbf7d0] bg-[#f0fdf4] px-3 py-1 text-[11.5px] text-[#166534]">
                        {flash.success}
                    </div>
                )}

                <DataTable
                    columns={columns}
                    rows={rows}
                    selectedKey={selectedRow?.id ?? null}
                    onSelectRow={setSelectedRow}
                    onDoubleClickRow={openEdit}
                    sortBy={filters.sort}
                    sortDir={filters.dir || 'asc'}
                    onSort={handleSort}
                    className="border-x-0 border-t-0"
                />

                <ActionToolbar
                    navigation={{
                        indicator: rows.length > 0 && selectedIdx >= 0 ? `${selectedIdx + 1}/${rows.length}` : '-',
                        hasPrev: selectedIdx > 0,
                        hasNext: selectedIdx >= 0 && selectedIdx < rows.length - 1,
                        onPrev: () => selectedIdx > 0 && setSelectedRow(rows[selectedIdx - 1]),
                        onNext: () => selectedIdx < rows.length - 1 && setSelectedRow(rows[selectedIdx + 1]),
                    }}
                    actions={[
                        { key: 'baru', onClick: openCreate },
                        { key: 'edit', disabled: !selectedRow, onClick: () => openEdit(selectedRow) },
                        { key: 'hapus', disabled: !selectedRow, onClick: () => setDeleteTarget(selectedRow) },
                        ...(saldoAwalUrl ? [{ key: 'saldo-awal', label: 'Saldo Awal', icon: BITMAPS.saldoAwal, onClick: () => router.visit(saldoAwalUrl) }] : []),
                        { key: 'tutup', align: 'right', onClick: () => closeWorkspaceTab(tabTitle) },
                    ]}
                />
            </div>

            {/* Modal Tambah / Edit */}
            <DesktopModal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editingId ? `Edit ${title}` : `Tambah ${title}`}
                icon={modalIcon}
                widthClass={modalWidthClass}
            >
                <form onSubmit={handleSave} className="space-y-3 p-4 text-[12px]">
                    <div className={modalColumns === 2 ? 'grid grid-cols-1 gap-x-4 gap-y-2 sm:grid-cols-2' : 'space-y-2.5'}>
                        {fields.map((field) => (
                            <div key={field.name} className="grid grid-cols-3 items-center gap-2">
                                <label htmlFor={`field-${field.name}`} className="text-right text-[11.5px] text-[#1e293b]">
                                    {field.label} :
                                </label>
                                <div className="col-span-2">
                                    {field.type === 'select' ? (
                                        <select
                                            id={`field-${field.name}`}
                                            value={data[field.name] ?? ''}
                                            onChange={(e) => setData(field.name, e.target.value)}
                                            className="win-input h-[24px] w-full px-1.5 text-[12px]"
                                        >
                                            {(field.options || []).map((opt) => (
                                                <option key={opt.value} value={opt.value}>
                                                    {opt.label}
                                                </option>
                                            ))}
                                        </select>
                                    ) : field.type === 'checkbox' ? (
                                        <label className="inline-flex items-center gap-2">
                                            <input
                                                id={`field-${field.name}`}
                                                type="checkbox"
                                                checked={Boolean(data[field.name])}
                                                onChange={(e) => setData(field.name, e.target.checked)}
                                            />
                                            <span>{field.checkboxLabel || 'Aktif'}</span>
                                        </label>
                                    ) : (
                                        <input
                                            id={`field-${field.name}`}
                                            type={field.type || 'text'}
                                            step={field.step}
                                            value={data[field.name] ?? ''}
                                            onChange={(e) => setData(field.name, e.target.value)}
                                            placeholder={field.placeholder || ''}
                                            className="win-input h-[24px] w-full px-2 text-[12px]"
                                        />
                                    )}
                                    {errors[field.name] && (
                                        <p className="mt-0.5 text-[11px] text-[#b91c1c]">{errors[field.name]}</p>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>

                    <div className="flex justify-end gap-2 border-t border-[#cbd5e1] pt-3">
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
                            onClick={() => setModalOpen(false)}
                            className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"
                        >
                            <img src={BITMAPS.batal} alt="" className="h-4 w-4 object-contain" />
                            <span>Batal</span>
                        </button>
                    </div>
                </form>
            </DesktopModal>

            {/* Modal Konfirmasi Hapus */}
            <DesktopModal
                open={Boolean(deleteTarget)}
                onClose={() => setDeleteTarget(null)}
                title={`Konfirmasi Hapus ${title}`}
                icon={BITMAPS.hapus}
                widthClass="w-[360px]"
            >
                <div className="space-y-4 p-4 text-[12px]">
                    <p>
                        Apakah Anda yakin ingin menghapus data{' '}
                        <strong>{deleteTarget?.kode || deleteTarget?.nama || ''}</strong>?
                    </p>
                    <div className="flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={handleConfirmDelete}
                            className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3 text-[#991b1b]"
                        >
                            <img src={BITMAPS.hapus} alt="" className="h-4 w-4 object-contain" />
                            <span>Hapus</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => setDeleteTarget(null)}
                            className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"
                        >
                            <img src={BITMAPS.batal} alt="" className="h-4 w-4 object-contain" />
                            <span>Batal</span>
                        </button>
                    </div>
                </div>
            </DesktopModal>
        </RibbonLayout>
    );
}
