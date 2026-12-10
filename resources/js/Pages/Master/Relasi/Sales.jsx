import React from 'react';
import SupportingCrudPage from '../../../Components/Desktop/SupportingCrudPage';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

export default function Sales({ rows = [], nextCodePreview = '', regions = [], banks = [], filters = {} }) {
    return (
        <SupportingCrudPage
            title="Daftar Sales"
            baseUrl="/master/sales"
            rows={rows}
            filters={filters}
            modalIcon={BITMAPS.sales}
            modalWidthClass="w-[740px]"
            modalColumns={2}
            columns={[
                { key: 'kode', label: 'Kode', width: '110px' },
                { key: 'nama', label: 'Nama', width: '180px' },
                {
                    key: 'region_id',
                    label: 'Wilayah',
                    width: '120px',
                    sortable: false,
                    render: (r) => r.region?.nama || '-',
                },
                { key: 'telepon', label: 'Telepon', width: '120px' },
                {
                    key: 'komisi_persen',
                    label: 'Komisi (%)',
                    width: '95px',
                    align: 'right',
                    render: (r) => Number(r.komisi_persen || 0).toFixed(2),
                },
                {
                    key: 'komisi_nominal',
                    label: 'Komisi Nominal',
                    width: '120px',
                    align: 'right',
                    render: (r) => Number(r.komisi_nominal || 0).toLocaleString('id-ID'),
                },
                { key: 'alamat', label: 'Alamat', width: '180px' },
                { key: 'keterangan', label: 'Keterangan' },
            ]}
            fields={[
                { name: 'kode', label: 'Kode', placeholder: `Kosong = Auto (${nextCodePreview})` },
                { name: 'mata_uang', label: 'Mata Uang', placeholder: 'IDR' },
                { name: 'nama', label: 'Nama' },
                {
                    name: 'region_id',
                    label: 'Wilayah',
                    type: 'select',
                    options: [
                        { value: '', label: '-- Pilih Wilayah --' },
                        ...regions.map((r) => ({ value: r.id, label: `${r.kode} - ${r.nama}` })),
                    ],
                },
                { name: 'komisi_persen', label: 'Komisi (%)', type: 'number', step: '0.01' },
                { name: 'komisi_nominal', label: 'Komisi Nominal', type: 'number', step: '0.01' },
                { name: 'alamat', label: 'Alamat' },
                { name: 'kota', label: 'Kota' },
                { name: 'provinsi', label: 'Provinsi' },
                { name: 'telepon', label: 'Telepon' },
                { name: 'kontak', label: 'Kontak' },
                { name: 'email', label: 'Email', type: 'email' },
                {
                    name: 'bank',
                    label: 'Bank',
                    type: 'select',
                    options: [
                        { value: '', label: '-- Pilih Bank --' },
                        ...banks.map((b) => ({ value: b, label: b })),
                    ],
                },
                { name: 'no_rek', label: 'No. Rekening' },
                { name: 'pemilik_rek', label: 'Pemilik Rek' },
                { name: 'keterangan', label: 'Keterangan' },
                { name: 'is_active', label: 'Status', type: 'checkbox', checkboxLabel: 'Aktif' },
            ]}
            initialValues={{
                kode: '',
                mata_uang: 'IDR',
                nama: '',
                region_id: '',
                komisi_persen: 0,
                komisi_nominal: 0,
                alamat: '',
                kota: '',
                provinsi: '',
                telepon: '',
                kontak: '',
                email: '',
                bank: '',
                no_rek: '',
                pemilik_rek: '',
                keterangan: '',
                is_active: true,
            }}
        />
    );
}
