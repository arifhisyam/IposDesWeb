import React from 'react';
import ListShell from '../../Pembelian/Shared/ListShell';
import { rp } from '../../Pembelian/Shared/money';

export default function SaleReturnIndex({ rows, filters, warehouses }) {
    const cols = [
        { key: 'no_transaksi', label: 'No Transaksi' },
        { key: 'tanggal', label: 'Tanggal' },
        { key: 'kd', label: 'Kd Pelanggan', render: (r) => r.customer?.kode },
        { key: 'nama', label: 'Nama', render: (r) => r.customer?.nama },
        { key: 'keterangan', label: 'Keterangan' },
        { key: 'total', label: 'Total', right: true, render: (r) => rp(r.total) },
        { key: 'u1', label: 'User Buat', render: (r) => r.creator?.username || '-' },
    ];

    return <ListShell title="Daftar Retur Penjualan" tab="Daftar Retur Penjualan" ribbon="penjualan" base="/penjualan/retur" rows={rows} columns={cols} filters={filters} warehouses={warehouses}
        sortOptions={[{ value: 'tanggal', label: 'Tanggal' }, { value: 'no_transaksi', label: 'No Transaksi' }, { value: 'total', label: 'Total' }]} />;
}
