import React from 'react';
import { router } from '@inertiajs/react';
import ListShell from '../../Pembelian/Shared/ListShell';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';
import { rp, tgl } from '../../Pembelian/Shared/money';

const salesNames = (r) => (r.sales_team?.length
    ? r.sales_team.map((t) => t.salesperson?.nama).filter(Boolean).join(', ')
    : r.salesperson?.nama) || '-';

export default function KasirIndex({ rows, filters, warehouses }) {
    return (
        <ListShell
            title="Daftar Kasir" tab="Daftar Kasir" ribbon="penjualan" base="/penjualan/kasir" rows={rows} filters={filters} warehouses={warehouses}
            sortOptions={[{ value: 'tanggal', label: 'Tanggal' }, { value: 'no_transaksi', label: 'No Transaksi' }, { value: 'total', label: 'Total' }]}
            extraFilters={(f, setApply) => (
                <label className="flex items-center gap-1"><input type="checkbox" checked={Boolean(Number(f.pending_only))} onChange={(e) => setApply('pending_only', e.target.checked ? 1 : 0)} /> Hanya Tampil Pending</label>
            )}
            onAdd={() => router.visit('/penjualan/kasir/terminal')}
            canEdit={() => false}
            printable={false}
            hint={<span className="text-[11px] text-[#475569]">Tambah membuka layar Kasir POS. Transaksi kasir tidak diedit; hapus lalu input ulang bila salah.</span>}
            extraActions={(sel, IconBtn) => (
                <>
                    <IconBtn icon={BITMAPS.cetak} label="Laporan" title="Laporan Penjualan" onClick={() => router.visit('/laporan/penjualan')} />
                    <IconBtn icon={BITMAPS.cetak} label="Struk" title="Cetak ulang struk kasir" disabled={!sel}
                        onClick={() => sel && window.open(`/penjualan/kasir/${sel.id}/struk`, '_blank')} />
                    <IconBtn icon={BITMAPS.cari} label="Layar Pelanggan" title="Buka Customer Display (layar kedua)"
                        onClick={() => window.open('/pos/customer-display', 'pos-customer-display', 'popup=yes,width=1024,height=768')} />
                </>
            )}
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
                { key: 'komputer', label: 'Komputer' },
                { key: 'u1', label: 'User Buat', render: (r) => r.creator?.username || '-' },
                { key: 'u2', label: 'User Ubah', render: (r) => r.updater?.username || '-' },
            ]}
        />
    );
}
