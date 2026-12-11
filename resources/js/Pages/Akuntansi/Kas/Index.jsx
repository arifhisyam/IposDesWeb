import React from 'react';
import { Head } from '@inertiajs/react';
import { InvListPage } from '@/Components/Desktop/InventoryShell';

/**
 * Daftar Kas Masuk / Kas Keluar / Kas Transfer (Akutansi/10-12): Kata Kunci, Urut berdasar,
 * "Tampilkan Data selama N hari terakhir", grid dan tombol Tambah / Edit / Hapus / Tutup.
 */
export default function Index({ title, akunLabel, base, rows, filters, can }) {
    const columns = [
        { key: 'no_transaksi', label: 'No Transaksi', width: 150 },
        { key: 'tanggal', label: 'Tanggal', width: 150 },
        { key: 'akun', label: akunLabel, width: 188 },
        { key: 'keterangan', label: 'Keterangan', width: 250 },
        { key: 'mata_uang', label: 'Mata Uang', width: 88 },
        { key: 'jumlah', label: 'Jumlah', width: 124, align: 'right' },
        { key: 'user_buat', label: 'User Buat', width: 100 },
        { key: 'user_ubah', label: 'User Ubah', width: 100 },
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
                columns={columns}
                can={can}
                ribbon="akuntansi"
                showWarehouse={false}
            />
        </>
    );
}
