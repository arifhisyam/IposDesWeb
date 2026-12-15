import React, { useRef, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import RibbonLayout, { closeWorkspaceTab } from '@/Components/Desktop/RibbonLayout';
import { BITMAPS } from '@/Components/Desktop/AssetMap';

/**
 * Import Excel/CSV (Pengaturan/24-25) dan Import dari program lama iPos 3.x (Pengaturan/28).
 * Langkah: 1) pilih file, 2) preview + validasi, 3) commit (satu transaksi; gagal = rollback penuh).
 */
export default function ImportWizard({ mode, entity, title, entities, columns, preview }) {
    const { flash = {}, errors: pageErrors = {} } = usePage().props;
    const fileRef = useRef(null);
    const [picked, setPicked] = useState(entities.map((x) => x.key));
    const form = useForm({ file: null, entities: entity ? [entity] : [] });
    const tab = title;
    const lama = mode === 'lama';
    const errorText = Object.values(pageErrors)[0];

    const toggle = (k) => setPicked((p) => (p.includes(k) ? p.filter((x) => x !== k) : [...p, k]));
    const doPreview = (e) => {
        e.preventDefault();
        // Inertia v3: transform() tidak bisa dirantai, panggil post() terpisah.
        form.transform((d) => ({ ...d, entities: lama ? picked : [entity] }));
        form.post('/pengaturan/import-preview', { forceFormData: true, preserveScroll: true });
    };
    const commit = () => router.post('/pengaturan/import-commit', { token: preview.token, entities: preview.entities }, { preserveScroll: true });
    const cancel = () => router.post('/pengaturan/import-batal', { token: preview.token }, { preserveScroll: true });

    return (
        <RibbonLayout title={`${title} - i P o s 4.0.9.0`} initialRibbon="pengaturan" activeWorkspaceTab={tab} shortcutHints="[CTRL+END] : Keluar">
            <Head title={title} />
            <div className="flex flex-1 items-start justify-center overflow-auto bg-[#e8eef5] p-4 text-[12px]">
                <div className="w-[900px] max-w-full overflow-hidden border border-[#6b7280] bg-[#f0f0f0] shadow-md">
                    <div className="win-titlebar flex h-7 items-center gap-1.5 px-2"><img src={BITMAPS.excel} alt="" className="h-4 w-4 object-contain" /><span>{title}</span></div>
                    <div className="space-y-3 p-3">
                        {flash.success && <div className="border border-[#86efac] bg-[#f0fdf4] px-2 py-1 text-[#166534]">{flash.success}</div>}
                        {errorText && <div className="border border-[#fca5a5] bg-[#fef2f2] px-2 py-1 text-[#991b1b]">{errorText}</div>}

                        <form onSubmit={doPreview} className="space-y-2 border border-[#b6c4d4] bg-white p-3">
                            <div className="font-semibold">Langkah 1 - Pilih File</div>
                            {lama ? (
                                <>
                                    <p>Unggah file CSV atau SQL (INSERT) hasil ekspor program lama iPos 3.x. Pilih jenis data yang akan diimpor:</p>
                                    <div className="flex flex-wrap gap-4">
                                        {entities.map((x) => <label key={x.key} className="flex items-center gap-1"><input type="checkbox" checked={picked.includes(x.key)} onChange={() => toggle(x.key)} />{x.title}</label>)}
                                    </div>
                                    <p className="text-[11px] text-[#475569]">File CSV hanya berisi satu jenis data. File SQL boleh memuat beberapa tabel sekaligus. Urutan impor: Supplier, Pelanggan, Item, lalu Saldo Awal.</p>
                                </>
                            ) : (
                                <>
                                    <p>Kolom file (urutan bebas, baris pertama adalah judul kolom). Tanda * wajib diisi:</p>
                                    <div className="flex flex-wrap gap-1">{columns.map((c) => <span key={c.label} className={`border px-1.5 ${c.required ? 'border-[#f59e0b] bg-[#fffbeb]' : 'border-[#cbd5e1] bg-[#f8fafc]'}`}>{c.label}{c.required ? ' *' : ''}</span>)}</div>
                                    <a href={`/pengaturan/import/${entity}/contoh`} className="inline-block text-[#1d4ed8] underline">Download Contoh File</a>
                                </>
                            )}
                            <div className="flex items-center gap-2">
                                <input ref={fileRef} type="file" accept=".csv,.txt,.sql" onChange={(e) => form.setData('file', e.target.files?.[0] || null)} />
                                <button type="submit" disabled={!form.data.file || form.processing || (lama && picked.length === 0)} className="win-btn h-[26px] rounded-[2px] px-4">Preview</button>
                            </div>
                            {form.errors.file && <div className="text-[11px] text-[#b91c1c]">{form.errors.file}</div>}
                            {form.errors.entities && <div className="text-[11px] text-[#b91c1c]">{form.errors.entities}</div>}
                        </form>

                        {preview && (
                            <div className="space-y-2 border border-[#b6c4d4] bg-white p-3">
                                <div className="font-semibold">Langkah 2 - Preview &amp; Validasi</div>
                                {preview.sections.map((s) => (
                                    <div key={s.entity} className="border border-[#d5dde8]">
                                        <div className="flex justify-between bg-[#e1e7ee] px-2 py-1 font-semibold">
                                            <span>{s.title}</span>
                                            <span>{s.total} baris · <span className="text-[#166534]">{s.valid_count} valid</span> · <span className={s.error_count ? 'text-[#b91c1c]' : ''}>{s.error_count} error</span></span>
                                        </div>
                                        {s.error_count > 0 && (
                                            <ul className="max-h-[120px] overflow-auto bg-[#fef2f2] px-3 py-1 text-[#991b1b]">
                                                {s.errors.map((er, i) => <li key={i}>Baris {er.row}: {er.message}</li>)}
                                            </ul>
                                        )}
                                        {s.preview.length > 0 && (
                                            <div className="max-h-[180px] overflow-auto">
                                                <table className="w-full border-collapse">
                                                    <thead><tr className="win-table-header">{s.columns.map((c) => <th key={c} className="whitespace-nowrap border border-[#cbd5e1] px-2 py-0.5 text-left font-normal">{c}</th>)}</tr></thead>
                                                    <tbody>{s.preview.map((r, i) => <tr key={i}>{r.map((v, j) => <td key={j} className="whitespace-nowrap border border-[#e2e8f0] px-2">{String(v ?? '')}</td>)}</tr>)}</tbody>
                                                </table>
                                            </div>
                                        )}
                                    </div>
                                ))}
                                <div className="font-semibold">Langkah 3 - Simpan</div>
                                {!preview.can_commit && <p className="text-[#991b1b]">Impor tidak dapat dilanjutkan sebelum seluruh error diperbaiki. Perbaiki file lalu ulangi Preview.</p>}
                                <div className="flex gap-2">
                                    <button type="button" disabled={!preview.can_commit} onClick={commit} className="win-btn flex h-[28px] items-center gap-2 rounded-[2px] px-4"><img src={BITMAPS.simpan} alt="" className="h-4 w-4" />Proses Import</button>
                                    <button type="button" onClick={cancel} className="win-btn h-[28px] rounded-[2px] px-4">Batal</button>
                                </div>
                            </div>
                        )}
                        <div className="flex justify-end"><button type="button" onClick={() => closeWorkspaceTab(tab)} className="win-btn flex h-[28px] w-[104px] items-center justify-center gap-2 rounded-[2px]"><img src={BITMAPS.tutup} alt="" className="h-4 w-4" />Tutup</button></div>
                    </div>
                </div>
            </div>
        </RibbonLayout>
    );
}
