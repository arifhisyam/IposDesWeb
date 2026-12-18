import React from 'react';
import SupportingCrudPage from '../../../Components/Desktop/SupportingCrudPage';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

export default function Gudang({ rows = [], filters = {} }) {
    return (
        <SupportingCrudPage
            hideSearch
            title="Dept / Gudang"
            tabTitle="Dept/Gudang"
            baseUrl="/master/gudang"
            rows={rows}
            filters={filters}
            modalIcon={BITMAPS.home}
            columns={[
                { key: 'kode', label: 'Kode', width: '110px' },
                { key: 'fungsi', label: 'Fungsi', width: '130px' },
                { key: 'keterangan', label: 'Keterangan', width: '200px' },
                { key: 'alamat', label: 'Alamat' },
                { key: 'telepon', label: 'Telepon', width: '140px' },
                { key: 'fax', label: 'Fax', width: '120px' },
            ]}
            fields={[
                { name: 'kode', label: 'Kode', placeholder: 'UTM / GD' },
                {
                    name: 'fungsi',
                    label: 'Fungsi',
                    type: 'select',
                    options: [
                        { value: 'Utama', label: 'Utama' },
                        { value: 'Gudang', label: 'Gudang' },
                        { value: 'Toko', label: 'Toko / Cabang' },
                    ],
                },
                { name: 'keterangan', label: 'Keterangan' },
                { name: 'alamat', label: 'Alamat' },
                { name: 'telepon', label: 'Telepon' },
                { name: 'fax', label: 'Fax' },
                { name: 'is_active', label: 'Status', type: 'checkbox', checkboxLabel: 'Aktif' },
            ]}
            initialValues={{
                kode: '',
                fungsi: 'Gudang',
                keterangan: '',
                alamat: '',
                telepon: '',
                fax: '',
                is_active: true,
            }}
        />
    );
}
