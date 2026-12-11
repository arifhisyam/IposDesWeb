import React from 'react';
import ListShell from '../Shared/ListShell';
import { rp, tgl } from '../Shared/money';

export default function Index({ rows, filters, warehouses }) {
    return (
        <ListShell title="Daftar Pembelian" tab="Daftar Pembelian" base="/pembelian/beli" rows={rows} filters={filters} warehouses={warehouses}
            sortOptions={[{ value: 'tanggal', label: 'Tanggal' }, { value: 'no_transaksi', label: 'No Transaksi' }, { value: 'total', label: 'Total' }, { value: 'sisa_hutang', label: 'Sisa Hutang' }]}
            columns={[
                { key: 'no_transaksi', label: 'No Transaksi' },
                { key: 'tanggal', label: 'Tanggal', render: (r) => tgl(r.tanggal) },
                { key: 'kode', label: 'Kd Supp.', render: (r) => r.supplier?.kode },
                { key: 'nama', label: 'Nama', render: (r) => r.supplier?.nama },
                { key: 'mata_uang', label: 'Mata Uang' },
                { key: 'keterangan', label: 'Keterangan' },
                { key: 'total', label: 'Total', right: true, render: (r) => rp(r.total) },
                { key: 'sisa_hutang', label: 'Sisa Hutang', right: true, render: (r) => rp(r.sisa_hutang) },
                { key: 'jatuh_tempo', label: 'Jatuh Tempo', render: (r) => (r.sisa_hutang > 0 ? tgl(r.jatuh_tempo) : '') },
            ]}
        />
    );
}
