import React from 'react';
import ListShell from '../Shared/ListShell';
import { rp, tgl } from '../Shared/money';
import { bgLabel } from './StatusBg';

const cara = { TUNAI: 'Tunai', TRANSFER: 'Transfer', EMONEY: 'E-Money', BG_CEK: 'BG/Cek' };

export default function Index({ rows, filters }) {
    return (
        <ListShell title="Daftar Pembayaran Hutang" tab="Daftar Pembayaran Hutang" base="/pembelian/hutang" rows={rows} filters={filters}
            sortOptions={[{ value: 'tanggal', label: 'Tanggal' }, { value: 'no_transaksi', label: 'No Transaksi' }, { value: 'total', label: 'Total' }]}
            canEdit={(r) => !r.source_purchase_id} canDelete={(r) => !r.source_purchase_id}
            columns={[
                { key: 'no_transaksi', label: 'No Transaksi' },
                { key: 'tanggal', label: 'Tanggal', render: (r) => tgl(r.tanggal) },
                { key: 'cara_bayar', label: 'Cara Bayar', render: (r) => cara[r.cara_bayar] },
                { key: 'kode', label: 'Kd Supp.', render: (r) => r.supplier?.kode },
                { key: 'nama', label: 'Nama', render: (r) => r.supplier?.nama },
                { key: 'mata_uang', label: 'Mata Uang' },
                { key: 'keterangan', label: 'Keterangan' },
                { key: 'total', label: 'Total', right: true, render: (r) => rp(r.total) },
                { key: 'status', label: 'Status', render: (r) => (r.cara_bayar === 'BG_CEK' ? bgLabel(r) : 'Lunas') },
            ]}
        />
    );
}
