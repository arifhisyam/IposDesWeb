import React from 'react';
import ListShell from '../../Pembelian/Shared/ListShell';
import { rp, tgl } from '../../Pembelian/Shared/money';

const salesNames = (r) => (r.sales_team?.length
    ? r.sales_team.map((t) => t.salesperson?.nama).filter(Boolean).join(', ')
    : r.salesperson?.nama) || '-';

export default function SaleIndex({ rows, filters, warehouses }) {
    return (
        <ListShell title="Daftar Penjualan" tab="Daftar Penjualan" ribbon="penjualan" base="/penjualan/jual" rows={rows} filters={filters} warehouses={warehouses}
            sortOptions={[{ value: 'tanggal', label: 'Tanggal' }, { value: 'no_transaksi', label: 'No Transaksi' }, { value: 'total', label: 'Total' }]}
            columns={[
                { key: 'no_transaksi', label: 'No Transaksi' },
                { key: 'tanggal', label: 'Tanggal', render: (r) => tgl(r.tanggal) },
                { key: 'kd', label: 'Kd Pelanggan', render: (r) => r.customer?.kode },
                { key: 'nama', label: 'Nama', render: (r) => r.customer?.nama },
                { key: 'sales', label: 'Sales', render: salesNames },
                { key: 'mata_uang', label: 'Mata Uang' },
                { key: 'no_faktur_pajak', label: 'No Faktur Pajak' },
                { key: 'keterangan', label: 'Keterangan' },
                { key: 'total', label: 'Total', right: true, render: (r) => rp(r.total) },
                { key: 'sisa_piutang', label: 'Sisa Piutang', right: true, render: (r) => rp(r.sisa_piutang) },
                { key: 'komputer', label: 'Komputer' },
                { key: 'u1', label: 'User Buat', render: (r) => r.creator?.username || '-' },
                { key: 'u2', label: 'User Ubah', render: (r) => r.updater?.username || '-' },
            ]}
        />
    );
}
