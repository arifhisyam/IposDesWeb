import React from 'react';
import { router } from '@inertiajs/react';
import ListShell from '../../Pembelian/Shared/ListShell';
import { rp } from '../../Pembelian/Shared/money';

export default function KasirIndex({ rows, filters, warehouses }) {
    const cols = [
        { key: 'no_transaksi', label: 'No Transaksi' },
        { key: 'tanggal', label: 'Tanggal' },
        { key: 'kd', label: 'Kd Pelanggan', render: (r) => r.customer?.kode },
        { key: 'nama', label: 'Nama', render: (r) => r.customer?.nama },
        { key: 'sales', label: 'Sales', render: (r) => r.salesperson?.nama || '-' },
        { key: 'cara_bayar', label: 'Cara Bayar' },
        { key: 'status_bayar', label: 'Status' },
        { key: 'total', label: 'Total', className: 'text-right font-medium', render: (r) => rp(r.total) },
        { key: 'komputer', label: 'Komputer' },
        { key: 'u1', label: 'User Buat', render: (r) => r.creator?.username || '-' },
    ];

    return (
        <ListShell
            title="Daftar Kasir (POS)"
            basePath="/penjualan/kasir"
            ribbonTab="penjualan"
            rows={rows}
            columns={cols}
            filters={filters}
            warehouses={warehouses}
            sortOptions={['tanggal', 'no_transaksi', 'total']}
            permKey="penjualan.kasir"
            extraButtons={
                <button
                    type="button"
                    onClick={() => router.visit('/penjualan/kasir/terminal')}
                    className="rounded-[2px] border border-[#2563eb] bg-[#eff6ff] px-2.5 py-1 text-[11.5px] font-semibold text-[#1e40af] hover:bg-[#dbeafe]"
                >
                    + Buka Kasir POS
                </button>
            }
        />
    );
}
