import React from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import ActionToolbar from '../../../Components/Desktop/ActionToolbar';

export default function Sandi({ ciphers = [] }) {
    const { flash } = usePage().props;
    const { data, setData, put, processing } = useForm({
        ciphers: ciphers.map((c) => ({
            digit: c.digit,
            huruf: c.huruf || '',
            keterangan: c.keterangan || '',
        })),
    });

    const updateRow = (index, field, value) => {
        const next = [...data.ciphers];
        next[index] = { ...next[index], [field]: value };
        setData('ciphers', next);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        put('/master/sandi');
    };

    return (
        <RibbonLayout
            activeWorkspaceTab="Sandi"
            shortcutHints="[F9] : Baru, [F11] : Edit, [F12] : Hapus, [CTRL+END] : Keluar"
            statusText={flash?.success || 'Pengaturan Sandi Angka ke Huruf (0-9)'}
        >
            <Head title="Sandi" />

            <form onSubmit={handleSubmit} className="flex flex-1 flex-col overflow-hidden bg-[#f0f0f0]">
                {flash?.success && (
                    <div className="border-b border-[#bbf7d0] bg-[#f0fdf4] px-3 py-1 text-[11.5px] text-[#166534]">
                        {flash.success}
                    </div>
                )}

                <div className="flex-1 overflow-auto bg-white p-2">
                    <table className="w-full max-w-[520px] border-collapse border border-[#cbd5e1] text-[12px]">
                        <thead>
                            <tr className="win-table-header">
                                <th className="w-[70px] border border-[#cbd5e1] px-2 py-1 text-center font-normal">
                                    Angka
                                </th>
                                <th className="w-[120px] border border-[#cbd5e1] px-2 py-1 text-left font-normal">
                                    Huruf
                                </th>
                                <th className="border border-[#cbd5e1] px-2 py-1 text-left font-normal">
                                    Keterangan
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {data.ciphers.map((row, idx) => (
                                <tr key={row.digit} className={idx % 2 === 1 ? 'bg-[#f8fafc]' : 'bg-white'}>
                                    <td className="border border-[#e2e8f0] px-2 py-1 text-center font-semibold">
                                        {row.digit}
                                    </td>
                                    <td className="border border-[#e2e8f0] p-1">
                                        <input
                                            type="text"
                                            maxLength={10}
                                            value={row.huruf}
                                            onChange={(e) => updateRow(idx, 'huruf', e.target.value.toUpperCase())}
                                            className="win-input h-[22px] w-full px-1.5 text-[12px]"
                                        />
                                    </td>
                                    <td className="border border-[#e2e8f0] p-1">
                                        <input
                                            type="text"
                                            maxLength={120}
                                            value={row.keterangan}
                                            onChange={(e) => updateRow(idx, 'keterangan', e.target.value)}
                                            className="win-input h-[22px] w-full px-1.5 text-[12px]"
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <ActionToolbar
                    actions={[
                        { key: 'simpan', type: 'submit', disabled: processing },
                        { key: 'tutup', align: 'right', onClick: () => router.visit('/') },
                    ]}
                />
            </form>
        </RibbonLayout>
    );
}
