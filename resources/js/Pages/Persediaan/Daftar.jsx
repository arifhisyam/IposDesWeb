import React from 'react';
import { Head } from '@inertiajs/react';
import { InvListPage } from '@/Components/Desktop/InventoryShell';

const BASE_COLUMNS = [
    { key: 'no_transaksi', label: 'No Transaksi', width: 150 },
    { key: 'tanggal', label: 'Tanggal', width: 150 },
];
const TRANSFER_COLUMNS = [
    { key: 'dari', label: 'Dari', width: 100 },
    { key: 'tujuan', label: 'Tujuan', width: 100 },
];
const TAIL_COLUMNS = [
    { key: 'keterangan', label: 'Keterangan', width: 188 },
    { key: 'user_buat', label: 'User Buat', width: 100 },
    { key: 'user_ubah', label: 'User Ubah', width: 100 },
];

/** Daftar Item Masuk / Item Keluar / Item Transfer (satu komponen, dibedakan oleh `tipe`). */
export default function Daftar({ tipe, title, base, rows, filters, warehouses, can }) {
    const columns = [
        ...BASE_COLUMNS,
        ...(tipe === 'TRANSFER' ? TRANSFER_COLUMNS : []),
        ...TAIL_COLUMNS,
    ];

    return (
        <>
            <Head title={title} />
            <InvListPage
                title={title}
                tab={title}
                base={base}
                rows={rows}
                filters={filters}
                warehouses={warehouses}
                columns={columns}
                can={can}
            />
        </>
    );
}
