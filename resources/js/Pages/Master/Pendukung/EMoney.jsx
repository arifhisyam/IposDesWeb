import React from 'react';
import SupportingCrudPage from '../../../Components/Desktop/SupportingCrudPage';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

export default function EMoney({ rows = [], filters = {} }) {
    return (
        <SupportingCrudPage
            hideSearch
            title="E-Money"
            baseUrl="/master/emoney"
            rows={rows}
            filters={filters}
            modalIcon={BITMAPS.emoney}
            columns={[
                { key: 'kode', label: 'Kode', width: '150px' },
                { key: 'keterangan', label: 'Keterangan' },
                {
                    key: 'biaya_admin',
                    label: 'Biaya Admin',
                    width: '130px',
                    align: 'right',
                    render: (r) => Number(r.biaya_admin || 0).toLocaleString('id-ID'),
                },
            ]}
            fields={[
                { name: 'kode', label: 'Kode', placeholder: 'GO-PAY / OVO / QRIS' },
                { name: 'keterangan', label: 'Keterangan', placeholder: 'Nama penyelenggara' },
                { name: 'biaya_admin', label: 'Biaya Admin', type: 'number', step: '0.01' },
            ]}
            initialValues={{ kode: '', keterangan: '', biaya_admin: 0 }}
        />
    );
}
