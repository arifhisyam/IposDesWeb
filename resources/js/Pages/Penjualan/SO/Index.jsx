import React from 'react';
import ListShell from '../../Pembelian/Shared/ListShell';
import { num, rp } from '../../Pembelian/Shared/money';

export default function SalesOrderIndex({ rows, filters, warehouses }) {
    const cols = [
        { key: 'no_transaksi', label: 'No Transaksi' },
        { key: 'tanggal', label: 'Tanggal' },
        { key: 'tgl_kirim', label: 'Tgl Kirim' },
        { key: 'kd', label: 'Kd Pelanggan', render: (r) => r.customer?.kode },
        { key: 'nama', label: 'Nama', render: (r) => r.customer?.nama },
        { key: 'pesan', label: 'Jumlah Pesan', className: 'text-right', render: (r) => num(r.total_pesan) },
        { key: 'kirim', label: 'Jumlah Kirim', className: 'text-right', render: (r) => num(r.total_kirim) },
        { key: 'status', label: 'Status' },
        { key: 'total', label: 'Total', className: 'text-right', render: (r) => rp(r.total) },
        { key: 'u1', label: 'User Buat', render: (r) => r.creator?.username || '-' },
    ];

    return <ListShell title="Daftar Pesanan Penjualan" basePath="/penjualan/so" ribbonTab="penjualan" rows={rows} columns={cols} filters={filters} warehouses={warehouses} sortOptions={['tanggal', 'no_transaksi', 'total']} permKey="penjualan.so" />;
}
