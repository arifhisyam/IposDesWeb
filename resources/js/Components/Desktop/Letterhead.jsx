import React from 'react';
import { usePage } from '@inertiajs/react';

/** Kop perusahaan (Data Perusahaan) untuk halaman cetak faktur/dokumen. */
export default function Letterhead({ company: given = null }) {
    const company = given || usePage().props.company;
    if (!company?.nama) {
        return null;
    }

    return (
        <div className="mb-3 flex items-center gap-3 border-b-2 border-black pb-2">
            {company.logo && <img src={company.logo} alt="" className="h-12 w-12 object-contain" />}
            <div>
                <div className="text-[15px] font-bold">{company.nama}</div>
                {company.alamat && <div>{company.alamat}</div>}
                {(company.telepon || company.npwp) && (
                    <div>
                        {company.telepon && `Telp. ${company.telepon}`}
                        {company.telepon && company.npwp && ' • '}
                        {company.npwp && `NPWP ${company.npwp}`}
                    </div>
                )}
            </div>
        </div>
    );
}
