import React from 'react';
import ListShell from '../Shared/ListShell';
import { rp, tgl } from '../Shared/money';

const STATUS = { Open: 'Dipesan', Sebagian: 'Sebagian Diterima', Selesai: 'Selesai', Batal: 'Batal' };
const statusLabel = (r) => STATUS[r.status] || r.status;

export default function Index({ rows, filters, warehouses }) {
    return (
        <ListShell title="Daftar Pesanan" tab="Daftar Pesanan" base="/pembelian/po" rows={rows} filters={filters} warehouses={warehouses}
            sortOptions={[{ value: 'tanggal', label: 'Tanggal' }, { value: 'no_transaksi', label: 'No Transaksi' }, { value: 'total', label: 'Total' }, { value: 'status', label: 'Status' }]}
            canEdit={(r) => r.status === 'Open'} canDelete={(r) => r.status === 'Open'}
            columns={[
                { key: 'no_transaksi', label: 'No Transaksi' },
                { key: 'tanggal', label: 'Tanggal', render: (r) => tgl(r.tanggal) },
                { key: 'tgl_kirim', label: 'Tgl Kirim', render: (r) => tgl(r.tgl_kirim) },
                { key: 'kode', label: 'Kd Supp.', render: (r) => r.supplier?.kode },
                { key: 'nama', label: 'Nama', render: (r) => r.supplier?.nama },
                { key: 'jumlah_pesan', label: 'Jumlah Pesan', right: true, render: (r) => rp(r.jumlah_pesan) },
                { key: 'jumlah_terima', label: 'Jumlah Terima', right: true, render: (r) => rp(r.jumlah_terima) },
                { key: 'mata_uang', label: 'Mata Uang' },
                { key: 'keterangan', label: 'Keterangan' },
                { key: 'total', label: 'Total', right: true, render: (r) => rp(r.total) },
                { key: 'status', label: 'Status', render: statusLabel },
            ]}
            hint={null}
        />
    );
}
