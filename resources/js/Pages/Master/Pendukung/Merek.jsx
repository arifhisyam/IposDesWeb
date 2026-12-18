import React from 'react';
import SupportingCrudPage from '../../../Components/Desktop/SupportingCrudPage';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

export default function Merek({ rows = [], filters = {} }) {
    return (
        <SupportingCrudPage
            hideSearch
            title="Merek"
            baseUrl="/master/merek"
            rows={rows}
            filters={filters}
            modalIcon={BITMAPS.merek}
            columns={[
                { key: 'kode', label: 'Kode', width: '160px' },
                { key: 'nama', label: 'Merek', width: '240px' },
                { key: 'keterangan', label: 'Keterangan' },
            ]}
            fields={[
                { name: 'kode', label: 'Kode', placeholder: 'UMUM' },
                { name: 'nama', label: 'Nama Merek', placeholder: 'Nama merek' },
                { name: 'keterangan', label: 'Keterangan' },
            ]}
            initialValues={{ kode: '', nama: '', keterangan: '' }}
        />
    );
}
