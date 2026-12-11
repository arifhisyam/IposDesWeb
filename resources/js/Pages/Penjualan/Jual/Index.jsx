import React from 'react';
import ListShell from '../../Pembelian/Shared/ListShell';
import { rp } from '../../Pembelian/Shared/money';

export default function SaleIndex({ rows, filters, warehouses }) {
    const cols = [
        { key: 'no_transaksi', label: 'No Transaksi' },
        { key: 'tanggal', label: 'Tanggal' },
        { key: 'kd', label: 'Kd Pelanggan', render: (r) => r.customer?.kode },
        { key: 'nama', label: 'Nama', render: (r) => r.customer?.nama },
        { key: 'sales', label: 'Sales', render: (r) => r.salesperson?.nama || '-' },
        { key: 'no_faktur_pajak', label: 'No Faktur Pajak' },
        { key: 'cara_bayar', label: 'Cara Bayar' },
        { key: 'status_bayar', label: 'Status' },
        { key: 'total', label: 'Total', className: 'text-right font-medium', render: (r) => rp(r.total) },
        { key: 'sisa_piutang', label: 'Sisa Piutang', className: 'text-right', render: (r) => rp(r.sisa_piutang) },
        { key: 'komputer', label: 'Komputer' },
        { key: 'u1', label: 'User Buat', render: (r) => r.creator?.username || '-' },
    ];

    return <ListShell title="Daftar Penjualan" basePath="/penjualan/jual" ribbonTab="penjualan" rows={rows} columns={cols} filters={filters} warehouses={warehouses} sortOptions={['tanggal', 'no_transaksi', 'total']} permKey="penjualan.transaksi" />;
}
