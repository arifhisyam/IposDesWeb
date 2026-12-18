import React from 'react';
import SupportingCrudPage from '../../../Components/Desktop/SupportingCrudPage';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

export default function Jenis({ rows = [], filters = {} }) {
    return (
        <SupportingCrudPage
            hideSearch
            title="Jenis Item"
            baseUrl="/master/jenis"
            rows={rows}
            filters={filters}
            modalIcon={BITMAPS.merek}
            columns={[
                { key: 'kode', label: 'Kode', width: '160px' },
                { key: 'nama', label: 'Jenis', width: '240px' },
                { key: 'keterangan', label: 'Keterangan' },
            ]}
            fields={[
                { name: 'kode', label: 'Kode', placeholder: 'UMUM' },
                { name: 'nama', label: 'Nama Jenis', placeholder: 'Nama jenis item' },
                { name: 'keterangan', label: 'Keterangan' },
            ]}
            initialValues={{ kode: '', nama: '', keterangan: '' }}
        />
    );
}
