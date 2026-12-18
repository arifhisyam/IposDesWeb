import React from 'react';
import SupportingCrudPage from '../../../Components/Desktop/SupportingCrudPage';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

export default function GrupPelanggan({ rows = [], filters = {} }) {
    return (
        <SupportingCrudPage
            hideSearch
            title="Grup Pelanggan"
            baseUrl="/master/grup-pelanggan"
            rows={rows}
            filters={filters}
            modalIcon={BITMAPS.grupPelanggan}
            columns={[
                { key: 'kode', label: 'Kode', width: '140px' },
                { key: 'nama', label: 'Grup', width: '200px' },
                {
                    key: 'potongan_persen',
                    label: 'Potongan (%)',
                    width: '120px',
                    align: 'right',
                    render: (r) => Number(r.potongan_persen || 0).toFixed(2),
                },
                { key: 'level_harga', label: 'Level Harga', width: '110px', align: 'center' },
                { key: 'keterangan', label: 'Keterangan' },
            ]}
            fields={[
                { name: 'kode', label: 'Kode', placeholder: 'General / Bronze / Silver / Gold' },
                { name: 'nama', label: 'Nama Grup' },
                { name: 'potongan_persen', label: 'Potongan (%)', type: 'number', step: '0.01' },
                { name: 'level_harga', label: 'Level Harga', type: 'number', step: '1' },
                { name: 'keterangan', label: 'Keterangan' },
            ]}
            initialValues={{ kode: '', nama: '', potongan_persen: 0, level_harga: 1, keterangan: '' }}
        />
    );
}
