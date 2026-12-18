import React from 'react';
import SupportingCrudPage from '../../../Components/Desktop/SupportingCrudPage';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

export default function Wilayah({ rows = [], parentOptions = [], filters = {} }) {
    return (
        <SupportingCrudPage
            hideSearch
            title="Daftar Wilayah"
            baseUrl="/master/wilayah"
            rows={rows}
            filters={filters}
            modalIcon={BITMAPS.wilayah}
            columns={[
                { key: 'kode', label: 'Kode', width: '150px' },
                { key: 'nama', label: 'Wilayah' },
                {
                    key: 'parent_id',
                    label: 'Induk Wilayah',
                    width: '220px',
                    sortable: false,
                    render: (row) => (row.parent ? `${row.parent.kode} - ${row.parent.nama}` : '-'),
                },
            ]}
            fields={[
                { name: 'kode', label: 'Kode', placeholder: 'JKT / BDG' },
                { name: 'nama', label: 'Nama Wilayah', placeholder: 'Jakarta / Bandung' },
                {
                    name: 'parent_id',
                    label: 'Induk Wilayah',
                    type: 'select',
                    options: [
                        { value: '', label: '-- Tidak Ada (Wilayah Utama) --' },
                        ...parentOptions.map((opt) => ({ value: opt.id, label: `${opt.kode} - ${opt.nama}` })),
                    ],
                },
            ]}
            initialValues={{ kode: '', nama: '', parent_id: '' }}
        />
    );
}
