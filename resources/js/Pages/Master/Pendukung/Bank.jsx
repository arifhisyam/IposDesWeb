import React from 'react';
import SupportingCrudPage from '../../../Components/Desktop/SupportingCrudPage';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

export default function Bank({ rows = [], filters = {} }) {
    return (
        <SupportingCrudPage
            hideSearch
            title="Bank"
            baseUrl="/master/bank"
            rows={rows}
            filters={filters}
            modalIcon={BITMAPS.emoney}
            columns={[
                { key: 'kode', label: 'Kode', width: '120px' },
                { key: 'nama_bank', label: 'Nama Bank', width: '220px' },
                { key: 'no_rekening', label: 'No. Rekening', width: '160px' },
                { key: 'atas_nama', label: 'Atas Nama' },
                {
                    key: 'biaya_admin',
                    label: 'Biaya Admin',
                    width: '120px',
                    align: 'right',
                    render: (r) => Number(r.biaya_admin || 0).toLocaleString('id-ID'),
                },
            ]}
            fields={[
                { name: 'kode', label: 'Kode', placeholder: 'BCA / Mandiri' },
                { name: 'nama_bank', label: 'Nama Bank', placeholder: 'Bank Central Asia' },
                { name: 'no_rekening', label: 'No. Rekening' },
                { name: 'atas_nama', label: 'Atas Nama' },
                { name: 'biaya_admin', label: 'Biaya Admin', type: 'number', step: '0.01' },
            ]}
            initialValues={{ kode: '', nama_bank: '', no_rekening: '', atas_nama: '', biaya_admin: 0 }}
        />
    );
}
