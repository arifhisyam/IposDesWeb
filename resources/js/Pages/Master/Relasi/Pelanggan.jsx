import React from 'react';
import SupportingCrudPage from '../../../Components/Desktop/SupportingCrudPage';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

export default function Pelanggan({
    rows = [],
    nextCodePreview = '',
    customerGroups = [],
    regions = [],
    banks = [],
    filters = {},
}) {
    const mainRegions = regions.filter((r) => !r.parent_id);
    const subRegions = regions.filter((r) => Boolean(r.parent_id));

    return (
        <SupportingCrudPage
            title="Daftar Pelanggan"
            baseUrl="/master/pelanggan"
            saldoAwalUrl="/akuntansi/saldo-awal-piutang"
            rows={rows}
            filters={filters}
            modalIcon={BITMAPS.pelanggan}
            modalWidthClass="w-[740px]"
            modalColumns={2}
            columns={[
                { key: 'kode', label: 'Kode', width: '110px' },
                { key: 'mata_uang', label: 'Mata Uang', width: '75px', align: 'center' },
                { key: 'nama', label: 'Nama', width: '170px' },
                {
                    key: 'customer_group_id',
                    label: 'Grup Pel',
                    width: '100px',
                    sortable: false,
                    render: (r) => r.customer_group?.nama || '-',
                },
                { key: 'alamat', label: 'Alamat', width: '180px' },
                { key: 'kota', label: 'Kota', width: '100px' },
                {
                    key: 'region_id',
                    label: 'Wilayah',
                    width: '110px',
                    sortable: false,
                    render: (r) => r.region?.nama || '-',
                },
                { key: 'provinsi', label: 'Provinsi', width: '90px' },
                { key: 'negara', label: 'Negara', width: '80px' },
                { key: 'kode_pos', label: 'Kode Pos', width: '70px' },
                { key: 'telepon', label: 'Telepon', width: '110px' },
                { key: 'fax', label: 'Fax', width: '90px' },
                { key: 'kontak', label: 'Kontak', width: '110px' },
                { key: 'email', label: 'Email', width: '120px' },
                {
                    key: 'total_poin',
                    label: 'Poin',
                    width: '80px',
                    align: 'right',
                    render: (r) => Number(r.total_poin || 0).toLocaleString('id-ID'),
                },
                { key: 'keterangan', label: 'Keterangan' },
            ]}
            fields={[
                { name: 'kode', label: 'Kode', placeholder: `Kosong = Auto (${nextCodePreview})` },
                { name: 'mata_uang', label: 'Mata Uang', placeholder: 'IDR' },
                { name: 'nama', label: 'Nama' },
                {
                    name: 'customer_group_id',
                    label: 'Grup Pelanggan',
                    type: 'select',
                    options: customerGroups.map((g) => ({ value: g.id, label: g.nama })),
                },
                {
                    name: 'region_id',
                    label: 'Wilayah',
                    type: 'select',
                    options: [
                        { value: '', label: '-- Pilih Wilayah --' },
                        ...mainRegions.map((r) => ({ value: r.id, label: `${r.kode} - ${r.nama}` })),
                    ],
                },
                {
                    name: 'sub_region_id',
                    label: 'Sub Wilayah',
                    type: 'select',
                    options: [
                        { value: '', label: '-- Pilih Sub Wilayah --' },
                        ...subRegions.map((r) => ({ value: r.id, label: `${r.kode} - ${r.nama}` })),
                    ],
                },
                { name: 'alamat', label: 'Alamat' },
                { name: 'kota', label: 'Kota' },
                { name: 'provinsi', label: 'Provinsi' },
                { name: 'negara', label: 'Negara' },
                { name: 'kode_pos', label: 'Kode Pos' },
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
                { name: 'limit_piutang', label: 'Limit Piutang', type: 'number', step: '0.01' },
                { name: 'jatuh_tempo_hari', label: 'Jatuh Tempo (Hr)', type: 'number' },
                { name: 'npwp', label: 'NPWP' },
                { name: 'nik', label: 'NIK' },
                { name: 'paspor', label: 'Paspor' },
                { name: 'dokumen_pembeli', label: 'Dokumen Pembeli', type: 'select', options: ['TIN', 'National ID', 'Passport', 'Other ID'].map((v) => ({ value: v, label: v })) },
                { name: 'nitku', label: 'NITKU' },
                { name: 'keterangan', label: 'Keterangan' },
                { name: 'is_active', label: 'Status', type: 'checkbox', checkboxLabel: 'Aktif' },
            ]}
            initialValues={{
                kode: '',
                mata_uang: 'IDR',
                nama: '',
                customer_group_id: customerGroups[0]?.id || '',
                region_id: '',
                sub_region_id: '',
                alamat: '',
                kota: '',
                provinsi: '',
                negara: 'Indonesia',
                kode_pos: '',
                telepon: '',
                kontak: '',
                email: '',
                bank: '',
                no_rek: '',
                limit_piutang: 0,
                jatuh_tempo_hari: 0,
                npwp: '',
                nik: '',
                paspor: '',
                dokumen_pembeli: 'TIN',
                nitku: '',
                keterangan: '',
                is_active: true,
            }}
        />
    );
}
