import React from 'react';
import SupportingCrudPage from '../../../Components/Desktop/SupportingCrudPage';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

export default function Supplier({ rows = [], nextCodePreview = '', banks = [], filters = {} }) {
    return (
        <SupportingCrudPage
            title="Daftar Supplier"
            baseUrl="/master/supplier"
            saldoAwalUrl="/pembelian/saldo-awal-hutang"
            rows={rows}
            filters={filters}
            modalIcon={BITMAPS.supplier}
            modalWidthClass="w-[740px]"
            modalColumns={2}
            columns={[
                { key: 'kode', label: 'Kode', width: '110px' },
                { key: 'mata_uang', label: 'Mata Uang', width: '80px', align: 'center' },
                { key: 'nama', label: 'Nama', width: '180px' },
                { key: 'alamat', label: 'Alamat', width: '200px' },
                { key: 'kota', label: 'Kota', width: '110px' },
                { key: 'provinsi', label: 'Provinsi', width: '90px' },
                { key: 'negara', label: 'Negara', width: '80px' },
                { key: 'kode_pos', label: 'Kode Pos', width: '70px' },
                { key: 'telepon', label: 'Telepon', width: '120px' },
                { key: 'fax', label: 'Fax', width: '90px' },
                { key: 'kontak', label: 'Kontak', width: '120px' },
                { key: 'email', label: 'Email', width: '130px' },
                { key: 'no_rek', label: 'No Rek', width: '120px' },
                { key: 'pemilik_rek', label: 'Pemilik Rek', width: '110px' },
                { key: 'bank', label: 'Bank', width: '90px' },
                { key: 'keterangan', label: 'Keterangan' },
            ]}
            fields={[
                { name: 'kode', label: 'Kode', placeholder: `Kosong = Auto (${nextCodePreview})` },
                { name: 'mata_uang', label: 'Mata Uang', placeholder: 'IDR' },
                { name: 'nama', label: 'Nama' },
                { name: 'alamat', label: 'Alamat' },
                { name: 'kota', label: 'Kota' },
                { name: 'provinsi', label: 'Provinsi' },
                { name: 'negara', label: 'Negara' },
                { name: 'kode_pos', label: 'Kode Pos' },
                { name: 'telepon', label: 'Telepon' },
                { name: 'fax', label: 'Fax' },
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
                { name: 'npwp', label: 'NPWP' },
                { name: 'jatuh_tempo_hari', label: 'Jatuh Tempo (Hr)', type: 'number' },
                { name: 'keterangan', label: 'Keterangan' },
                { name: 'is_active', label: 'Status', type: 'checkbox', checkboxLabel: 'Aktif' },
            ]}
            initialValues={{
                kode: '',
                mata_uang: 'IDR',
                nama: '',
                alamat: '',
                kota: '',
                provinsi: '',
                negara: 'Indonesia',
                kode_pos: '',
                telepon: '',
                fax: '',
                kontak: '',
                email: '',
                bank: '',
                no_rek: '',
                pemilik_rek: '',
                npwp: '',
                jatuh_tempo_hari: 0,
                keterangan: '',
                is_active: true,
            }}
        />
    );
}
