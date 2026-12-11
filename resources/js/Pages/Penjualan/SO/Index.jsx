import React from 'react';
import ListShell from '../../Pembelian/Shared/ListShell';
import { BITMAPS } from '@/Components/Desktop/AssetMap';
import { num, rp, tgl } from '../../Pembelian/Shared/money';

const STATUS = { Open: 'Dipesan', Sebagian: 'Sebagian Dikirim', Selesai: 'Selesai', Batal: 'Batal' };

export default function SalesOrderIndex({ rows, filters, warehouses }) {
    return (
        <ListShell title="Daftar Pesanan" tab="Daftar Pesanan" ribbon="penjualan" base="/penjualan/so" rows={rows} filters={filters} warehouses={warehouses}
            sortOptions={[{ value: 'tanggal', label: 'Tanggal' }, { value: 'no_transaksi', label: 'No Transaksi' }, { value: 'total', label: 'Total' }]}
            canEdit={() => true} canDelete={(r) => r.status === 'Open'}
            extraActions={(sel, IconBtn) => (
                <IconBtn icon={BITMAPS.cetak} label="Penawaran" title="Cetak sebagai Penawaran Harga (Quotation)" disabled={!sel}
                    onClick={() => sel && window.open(`/penjualan/so/${sel.id}/cetak?jenis=penawaran`, '_blank')} />
            )}
            columns={[
                { key: 'no_transaksi', label: 'No Transaksi' },
                { key: 'tanggal', label: 'Tanggal', render: (r) => tgl(r.tanggal) },
                { key: 'tgl_kirim', label: 'Tgl Kirim', render: (r) => tgl(r.tgl_kirim) },
                { key: 'kd', label: 'Kd Pelanggan', render: (r) => r.customer?.kode },
                { key: 'nama', label: 'Nama', render: (r) => r.customer?.nama },
                { key: 'pesan', label: 'Jumlah Pesan', right: true, render: (r) => num(r.total_pesan) },
                { key: 'kirim', label: 'Jumlah Terima', right: true, render: (r) => num(r.total_kirim) },
                { key: 'mata_uang', label: 'Mata Uang' },
                { key: 'keterangan', label: 'Keterangan' },
                { key: 'dp', label: 'DP', right: true, render: (r) => (Number(r.dp) > 0 ? rp(r.dp) : '') },
                { key: 'total', label: 'Total', right: true, render: (r) => rp(r.total) },
                { key: 'status', label: 'Status', render: (r) => STATUS[r.status] || r.status },
                { key: 'u1', label: 'User Buat', render: (r) => r.creator?.username || '-' },
                { key: 'u2', label: 'User Ubah', render: (r) => r.updater?.username || '-' },
            ]}
        />
    );
}
