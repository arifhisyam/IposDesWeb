import React from 'react';
import ListShell from '../../Pembelian/Shared/ListShell';
import { rp } from '../../Pembelian/Shared/money';

export default function PiutangIndex({ rows, filters }) {
    const cols = [
        { key: 'no_transaksi', label: 'No Transaksi' },
        { key: 'tanggal', label: 'Tanggal' },
        { key: 'cara_bayar', label: 'Cara Bayar' },
        { key: 'kd', label: 'Kd Pelanggan', render: (r) => r.customer?.kode },
        { key: 'nama', label: 'Nama', render: (r) => r.customer?.nama },
        { key: 'mata_uang', label: 'Mata Uang', render: (r) => r.mata_uang || 'IDR' },
        { key: 'keterangan', label: 'Keterangan' },
        { key: 'total', label: 'Total', className: 'text-right font-medium', render: (r) => rp(r.total) },
        { key: 'u1', label: 'User Buat', render: (r) => r.creator?.username || '-' },
        { key: 'u2', label: 'User Ubah', render: (r) => r.updater?.username || '-' },
    ];

    return <ListShell title="Daftar Pembayaran Piutang" tab="Daftar Pembayaran Piutang" ribbon="penjualan" base="/penjualan/piutang" rows={rows} columns={cols} filters={filters} warehouses={[]} sortOptions={[{ value: 'tanggal', label: 'Tanggal' }, { value: 'no_transaksi', label: 'No Transaksi' }, { value: 'total', label: 'Total' }]} permKey="penjualan.bayar_piutang" />;
}
