import React from 'react';
import ListShell from '../Shared/ListShell';
import { rp, tgl } from '../Shared/money';

export default function Index({ rows, filters, warehouses }) {
    return (
        <ListShell title="Daftar Retur Pembelian" tab="Daftar Retur Pembelian" base="/pembelian/retur" rows={rows} filters={filters} warehouses={warehouses}
            sortOptions={[{ value: 'tanggal', label: 'Tanggal' }, { value: 'no_transaksi', label: 'No Transaksi' }, { value: 'total', label: 'Total' }]}
            columns={[
                { key: 'no_transaksi', label: 'No Transaksi' },
                { key: 'tanggal', label: 'Tanggal', render: (r) => tgl(r.tanggal) },
                { key: 'kode', label: 'Kd Supp.', render: (r) => r.supplier?.kode },
                { key: 'nama', label: 'Nama', render: (r) => r.supplier?.nama },
                { key: 'mata_uang', label: 'Mata Uang' },
                { key: 'keterangan', label: 'Keterangan' },
                { key: 'total', label: 'Total', right: true, render: (r) => rp(r.total) },
            ]}
        />
    );
}
