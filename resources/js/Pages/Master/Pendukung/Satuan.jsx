import React from 'react';
import SupportingCrudPage from '../../../Components/Desktop/SupportingCrudPage';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

export default function Satuan({ rows = [], filters = {} }) {
    return (
        <SupportingCrudPage
            hideSearch
            title="Satuan Item"
            baseUrl="/master/satuan"
            rows={rows}
            filters={filters}
            modalIcon={BITMAPS.daftarItem}
            columns={[
                { key: 'kode', label: 'Satuan', width: '180px' },
                { key: 'keterangan', label: 'Keterangan' },
            ]}
            fields={[
                { name: 'kode', label: 'Satuan', placeholder: 'PCS / DUS / PAK' },
                { name: 'keterangan', label: 'Keterangan', placeholder: 'Keterangan satuan' },
            ]}
            initialValues={{ kode: '', keterangan: '' }}
        />
    );
}
