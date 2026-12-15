import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import RibbonLayout from '../../../Components/Desktop/RibbonLayout';
import ActionToolbar from '../../../Components/Desktop/ActionToolbar';
import { BITMAPS } from '../../../Components/Desktop/AssetMap';

const TABS = [
    { id: 'umum', label: 'Data Umum' },
    { id: 'satuan', label: 'Satuan' },
    { id: 'harga', label: 'Harga Jual' },
    { id: 'potongan', label: 'Potongan Harga Jual' },
    { id: 'lain', label: 'Lain-lain' },
    { id: 'akunting', label: 'Akunting' },
    { id: 'pajak', label: 'Data Pendukung Pajak' },
];

const ITEM_TYPES = [
    { value: 'barang', label: 'Barang (INV)' },
    { value: 'rakitan', label: 'Rakitan (ASM)' },
    { value: 'non_inventory', label: 'Non Inventory (NON-INV)' },
    { value: 'jasa', label: 'Jasa (SRV)' },
];

const PRICE_MODES = [
    {
        value: 'single',
        label: 'Satu Harga',
        desc: 'Pengisian Cepat Untuk Pemula. Dimana 1 barang hanya untuk 1 harga jual, penentuan harga ini adalah dari satuan dasar barang.',
    },
    {
        value: 'qty',
        label: 'Berdasarkan Jumlah',
        desc: 'Harga jual otomatis menyesuaikan jumlah beli (grosir/bertingkat qty).',
    },
    {
        value: 'level',
        label: 'Level Harga',
        desc: 'Harga jual dibedakan berdasarkan grup pelanggan / level harga.',
    },
    {
        value: 'unit',
        label: 'Berdasarkan Satuan',
        desc: 'Harga jual ditentukan per masing-masing satuan konversi (PCS, DUS, PAK).',
    },
];

function readCookie(name) {
    const m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[-.]/g, '\\$&') + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : '';
}

function appendFormData(fd, value, key) {
    if (value instanceof File || value instanceof Blob) {
        fd.append(key, value);
    } else if (Array.isArray(value)) {
        value.forEach((v, i) => appendFormData(fd, v, `${key}[${i}]`));
    } else if (value !== null && typeof value === 'object') {
        Object.entries(value).forEach(([k, v]) => appendFormData(fd, v, key ? `${key}[${k}]` : k));
    } else if (typeof value === 'boolean') {
        fd.append(key, value ? '1' : '0');
    } else {
        fd.append(key, value === null || value === undefined ? '' : String(value));
    }
}

function calcEffectiveTieredDiscount(basePrice, pot1, pot2, pot3, pot4) {
    let price = Number(basePrice || 0);
    [pot1, pot2, pot3, pot4].forEach((p) => {
        const pct = Math.max(0, Math.min(100, Number(p || 0)));
        if (pct > 0) {
            price *= 1 - pct / 100;
        }
    });
    const net = Math.round(price * 100) / 100;
    const discAmt = Math.max(0, Math.round((Number(basePrice || 0) - net) * 100) / 100);
    const effPct = Number(basePrice || 0) > 0 ? Math.round((discAmt / Number(basePrice)) * 10000) / 100 : 0;
    return { net, discAmt, effPct };
}

/**
 * Isi form Data Item (tab kiri + konten + tombol Simpan/Batal/Tutup).
 * variant 'page'  : dipakai di halaman /master/item/baru & edit (via Inertia).
 * variant 'modal' : dipakai di dialog bertumpuk (mis. dari Daftar Item -> Tambah),
 *                   simpan lewat fetch JSON lalu memanggil onSaved(item).
 */
export function ItemFormPanel({
    variant = 'page',
    onSaved,
    onClose,
    onReset,
    item = null,
    nextCode = '',
    units = [],
    itemTypes = [],
    brands = [],
    warehouses = [],
    suppliers = [],
    customerGroups = [],
    componentItems = [],
    accounts = [],
}) {
    const isEdit = Boolean(item?.id);
    const isModal = variant === 'modal';
    const pageProps = usePage().props;
    const [localErrors, setLocalErrors] = useState({});
    const errors = isModal ? localErrors : pageProps.errors;
    const flash = isModal ? null : pageProps.flash;
    const fileInputRef = useRef(null);

    const [activeTab, setActiveTab] = useState('umum');
    const [saving, setSaving] = useState(false);

    const [form, setForm] = useState({
        kode: item?.kode || nextCode || '',
        barcode: item?.barcode || '',
        nama: item?.nama || '',
        tipe: item?.tipe || 'barang',
        item_type_id: item?.item_type_id || itemTypes[0]?.id || '',
        brand_id: item?.brand_id || brands[0]?.id || '',
        warehouse_id: item?.warehouse_id || warehouses[0]?.id || '',
        supplier_id: item?.supplier_id || '',
        base_unit_id: item?.base_unit_id || units[0]?.id || '',
        mata_uang: item?.mata_uang || 'IDR',
        rak: item?.rak || '',
        keterangan: item?.keterangan || '',
        is_active: item ? Boolean(item.is_active) : true,
        is_serial: item ? Boolean(item.is_serial) : false,
        no_point: item ? Boolean(item.no_point) : false,
        poin_tukar: item?.poin_tukar ?? 0,
        stok_minimum: item?.stok_minimum ?? 0,
        stok_maksimum: item?.stok_maksimum ?? 0,
        stok_awal: item?.stok_awal ?? 0,
        harga_pokok: item?.harga_pokok ?? 0,
        komisi_sales: item?.komisi_sales ?? 0,
        price_mode: item?.price_mode || 'single',
        margin_persen: item?.margin_persen ?? 0,
        harga_jual_default: item?.harga_jual_default ?? 0,
        tiered_discount: item?.tiered_discount || '',
        acc_hpp: item?.acc_hpp || '',
        acc_pendapatan_jual: item?.acc_pendapatan_jual || '',
        acc_pendapatan_jasa: item?.acc_pendapatan_jasa || '',
        acc_persediaan: item?.acc_persediaan || '',
        acc_biaya_non_inv: item?.acc_biaya_non_inv || '',
        acc_retur_jual: item?.acc_retur_jual || '',
        tax_option: item?.tax_option || 'Kena Pajak (PPN)',
        tax_ref_code: item?.tax_ref_code || '',
    });

    const [imageFile, setImageFile] = useState(null);
    const [imagePreview, setImagePreview] = useState(item?.image_url || null);
    const [removeImage, setRemoveImage] = useState(false);

    const [unitConversions, setUnitConversions] = useState(
        (item?.unit_conversions || []).map((uc) => ({
            unit_id: uc.unit_id,
            konversi: uc.konversi,
            barcode: uc.barcode || '',
            harga_pokok: uc.harga_pokok ?? 0,
            komisi_sales: uc.komisi_sales ?? 0,
            berat: uc.berat ?? 0,
            is_default_beli: Boolean(uc.is_default_beli),
            is_default_jual: Boolean(uc.is_default_jual),
        }))
    );

    const [prices, setPrices] = useState(
        (item?.prices || []).map((p) => ({
            mode: p.mode,
            unit_id: p.unit_id || '',
            min_qty: p.min_qty ?? 0,
            max_qty: p.max_qty ?? 0,
            customer_group_id: p.customer_group_id || '',
            level_harga: p.level_harga || '',
            margin_persen: p.margin_persen ?? 0,
            harga_jual: p.harga_jual ?? 0,
        }))
    );

    const [discounts, setDiscounts] = useState(
        (item?.discounts || []).map((d) => ({
            customer_group_id: d.customer_group_id || '',
            pot_1: d.pot_1 ?? 0,
            pot_2: d.pot_2 ?? 0,
            pot_3: d.pot_3 ?? 0,
            pot_4: d.pot_4 ?? 0,
        }))
    );

    const [assemblyComponents, setAssemblyComponents] = useState(
        (item?.assembly_components || []).map((c) => ({
            component_item_id: c.component_item_id,
            unit_id: c.unit_id || '',
            qty: c.qty ?? 1,
            keterangan: c.keterangan || '',
        }))
    );

    const [serials, setSerials] = useState(
        (item?.serials || []).map((s) => ({
            serial_number: s.serial_number,
            warehouse_id: s.warehouse_id || '',
            status: s.status || 'available',
            notes: s.notes || '',
        }))
    );

    const setField = (key, val) => setForm((prev) => ({ ...prev, [key]: val }));

    const baseUnitCode = useMemo(
        () => units.find((u) => String(u.id) === String(form.base_unit_id))?.kode || '-',
        [units, form.base_unit_id]
    );

    const handleSingleMarginChange = (marginVal) => {
        const margin = Number(marginVal || 0);
        const hpp = Number(form.harga_pokok || 0);
        const hargaJual = hpp > 0 ? Math.round(hpp * (1 + margin / 100)) : form.harga_jual_default;
        setForm((prev) => ({ ...prev, margin_persen: marginVal, harga_jual_default: hargaJual }));
    };

    const handleSinglePriceChange = (priceVal) => {
        const price = Number(priceVal || 0);
        const hpp = Number(form.harga_pokok || 0);
        const margin = hpp > 0 ? Math.round(((price - hpp) / hpp) * 10000) / 100 : 0;
        setForm((prev) => ({ ...prev, harga_jual_default: priceVal, margin_persen: margin }));
    };

    const handlePickImage = (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        setImageFile(file);
        setRemoveImage(false);
        const reader = new FileReader();
        reader.onload = () => setImagePreview(reader.result);
        reader.readAsDataURL(file);
    };

    const handleClearImage = () => {
        setImageFile(null);
        setImagePreview(null);
        setRemoveImage(true);
        if (fileInputRef.current) fileInputRef.current.value = '';
    };

    const handleRecalcBaseCost = () => {
        if (unitConversions.length === 0) return;
        const first = unitConversions[0];
        const conv = Number(first.konversi || 1);
        const hppConv = Number(first.harga_pokok || 0);
        if (conv > 0 && hppConv > 0) {
            setField('harga_pokok', Math.round((hppConv / conv) * 100) / 100);
        }
    };

    const handleSubmit = (e) => {
        e?.preventDefault();
        setSaving(true);

        const payload = {
            ...form,
            is_active: form.is_active ? 1 : 0,
            is_serial: form.is_serial ? 1 : 0,
            no_point: form.no_point ? 1 : 0,
            remove_image: removeImage ? 1 : 0,
            unit_conversions: unitConversions.filter((u) => u.unit_id),
            prices: prices.filter((p) => p.mode),
            discounts,
            assembly_components: form.tipe === 'rakitan' ? assemblyComponents.filter((c) => c.component_item_id) : [],
            serials: form.is_serial ? serials.filter((s) => s.serial_number.trim() !== '') : [],
        };

        if (imageFile) {
            payload.image = imageFile;
        }
        if (isEdit) {
            payload._method = 'put';
        }

        if (isModal) {
            const fd = new FormData();
            appendFormData(fd, payload, '');
            setLocalErrors({});
            fetch(isEdit ? `/master/item/${item.id}` : '/master/item', {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': readCookie('XSRF-TOKEN'),
                },
            })
                .then(async (res) => {
                    const body = await res.json().catch(() => ({}));
                    if (res.status === 422) {
                        const errs = {};
                        Object.entries(body.errors || {}).forEach(([k, v]) => {
                            errs[k] = Array.isArray(v) ? v[0] : v;
                        });
                        setLocalErrors(errs);
                        return;
                    }
                    if (!res.ok) {
                        setLocalErrors({ _: body.message || `Gagal menyimpan (HTTP ${res.status}).` });
                        return;
                    }
                    onSaved?.(body.item || null, body.message);
                })
                .catch(() => setLocalErrors({ _: 'Gagal menghubungi server.' }))
                .finally(() => setSaving(false));
            return;
        }

        router.post(isEdit ? `/master/item/${item.id}` : '/master/item', payload, {
            forceFormData: true,
            onFinish: () => setSaving(false),
        });
    };

    const handleCancel = () => {
        if (isModal) {
            onReset?.();
        } else {
            router.visit('/master/item');
        }
    };

    const handleClose = () => {
        if (isModal) {
            onClose?.();
        } else {
            router.visit('/master/item');
        }
    };

    // [F11] Simpan, [F12] Batal, [CTRL+END] Tutup (Esc juga menutup bila dialog)
    const submitRef = useRef(null);
    submitRef.current = { handleSubmit, handleCancel, handleClose, saving };
    useEffect(() => {
        const onKey = (e) => {
            const h = submitRef.current;
            if (e.key === 'F11') {
                e.preventDefault();
                e.stopImmediatePropagation();
                if (!h.saving) h.handleSubmit();
            } else if (e.key === 'F12') {
                e.preventDefault();
                e.stopImmediatePropagation();
                h.handleCancel();
            } else if ((e.ctrlKey && e.key === 'End') || (isModal && e.key === 'Escape')) {
                e.preventDefault();
                e.stopImmediatePropagation();
                h.handleClose();
            }
        };
        window.addEventListener('keydown', onKey, true);
        return () => window.removeEventListener('keydown', onKey, true);
    }, [isModal]);

    const activePriceRows = (mode) => prices.map((p, idx) => ({ ...p, _idx: idx })).filter((p) => p.mode === mode);

    return (
            <form onSubmit={handleSubmit} className={`flex flex-col overflow-hidden bg-white ${isModal ? 'h-full' : 'flex-1'}`}>
                {flash?.success && (
                    <div className="border-b border-[#bbf7d0] bg-[#f0fdf4] px-3 py-1 text-[11px] text-[#166534]">
                        {flash.success}
                    </div>
                )}
                {Object.keys(errors || {}).length > 0 && (
                    <div className="border-b border-[#fecaca] bg-[#fef2f2] px-3 py-1.5 text-[11px] text-[#991b1b]">
                        {Object.values(errors).join(' • ')}
                    </div>
                )}

                <div className="flex flex-1 overflow-hidden">
                    {/* Left Vertical Tabs matching 02..08 */}
                    <aside className="w-44 shrink-0 border-r border-[#cbd5e1] bg-[#f1f5f9] py-1">
                        {TABS.map((tab) => {
                            const active = activeTab === tab.id;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    onClick={() => setActiveTab(tab.id)}
                                    className={`block w-full border-l-4 px-3 py-1.5 text-left text-[11.5px] transition ${
                                        active
                                            ? 'border-[#2563eb] bg-white font-semibold text-[#0f172a]'
                                            : 'border-transparent text-[#334155] hover:bg-white/60'
                                    }`}
                                >
                                    {tab.label}
                                </button>
                            );
                        })}
                    </aside>

                    {/* Tab Content Area */}
                    <div className="flex-1 overflow-y-auto p-4 text-[12px]">
                        {/* TAB 1: DATA UMUM */}
                        {activeTab === 'umum' && (
                            <div className="max-w-4xl space-y-2.5">
                                <div className="flex items-start gap-2">
                                    <span className="w-32 pt-0.5 text-right font-medium text-[#334155]">Tipe Item :</span>
                                    <div className="flex flex-col gap-1">
                                        {ITEM_TYPES.map((t) => (
                                            <label key={t.value} className="flex cursor-pointer items-center gap-1.5">
                                                <input
                                                    type="radio"
                                                    name="tipe"
                                                    checked={form.tipe === t.value}
                                                    onChange={() => setField('tipe', t.value)}
                                                />
                                                <span>{t.label}</span>
                                            </label>
                                        ))}
                                    </div>
                                </div>

                                <div className="flex items-center gap-2">
                                    <label className="w-32 text-right font-medium text-[#334155]">Kode Item :</label>
                                    <input
                                        type="text"
                                        value={form.kode}
                                        onChange={(e) => setField('kode', e.target.value)}
                                        placeholder="Otomatis jika dikosongkan"
                                        className="win-input h-6 w-48 font-mono"
                                    />
                                </div>

                                <div className="flex items-center gap-2">
                                    <label className="w-32 text-right font-medium text-[#334155]">Nama Item :</label>
                                    <input
                                        type="text"
                                        required
                                        value={form.nama}
                                        onChange={(e) => setField('nama', e.target.value)}
                                        className="win-input h-6 flex-1 max-w-md"
                                    />
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    <label className="w-32 text-right font-medium text-[#334155]">Jenis :</label>
                                    <select
                                        value={form.item_type_id}
                                        onChange={(e) => setField('item_type_id', e.target.value)}
                                        className="win-input h-6 w-44"
                                    >
                                        <option value="">-- Pilih Jenis --</option>
                                        {itemTypes.map((it) => (
                                            <option key={it.id} value={it.id}>
                                                {it.kode} - {it.nama}
                                            </option>
                                        ))}
                                    </select>

                                    <label className="ml-4 font-medium text-[#334155]">Merek :</label>
                                    <select
                                        value={form.brand_id}
                                        onChange={(e) => setField('brand_id', e.target.value)}
                                        className="win-input h-6 w-44"
                                    >
                                        <option value="">-- Pilih Merek --</option>
                                        {brands.map((b) => (
                                            <option key={b.id} value={b.id}>
                                                {b.kode} - {b.nama}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="flex items-center gap-2">
                                    <label className="w-32 text-right font-medium text-[#334155]">Mata Uang :</label>
                                    <input
                                        type="text"
                                        value={form.mata_uang}
                                        onChange={(e) => setField('mata_uang', e.target.value)}
                                        className="win-input h-6 w-28"
                                    />
                                </div>

                                <div className="flex items-center gap-2">
                                    <label className="w-32 text-right font-medium text-[#334155]">Rak :</label>
                                    <input
                                        type="text"
                                        value={form.rak}
                                        onChange={(e) => setField('rak', e.target.value)}
                                        className="win-input h-6 w-36"
                                    />
                                </div>

                                <div className="flex items-center gap-2">
                                    <label className="w-32 text-right font-medium text-[#334155]">Dept / Gudang :</label>
                                    <select
                                        value={form.warehouse_id}
                                        onChange={(e) => setField('warehouse_id', e.target.value)}
                                        className="win-input h-6 w-36"
                                    >
                                        <option value="">-- Pilih --</option>
                                        {warehouses.map((w) => (
                                            <option key={w.id} value={w.id}>
                                                {w.kode}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="flex items-start gap-2">
                                    <label className="w-32 pt-1 text-right font-medium text-[#334155]">Keterangan :</label>
                                    <textarea
                                        rows={2}
                                        value={form.keterangan}
                                        onChange={(e) => setField('keterangan', e.target.value)}
                                        className="win-input w-full max-w-md p-1.5"
                                    />
                                </div>

                                <div className="flex items-center gap-2">
                                    <span className="w-32 text-right font-medium text-[#334155]">Status Jual :</span>
                                    <label className="flex cursor-pointer items-center gap-1.5">
                                        <input
                                            type="radio"
                                            checked={form.is_active === true}
                                            onChange={() => setField('is_active', true)}
                                        />
                                        <span>Masih dijual</span>
                                    </label>
                                    <label className="ml-4 flex cursor-pointer items-center gap-1.5">
                                        <input
                                            type="radio"
                                            checked={form.is_active === false}
                                            onChange={() => setField('is_active', false)}
                                        />
                                        <span>Tidak Dijual</span>
                                    </label>
                                </div>

                                <div className="flex items-start gap-2">
                                    <span className="w-32 pt-0.5 text-right font-medium text-[#334155]">Pilihan :</span>
                                    <div className="flex flex-col gap-1">
                                        <label className="flex cursor-pointer items-center gap-1.5">
                                            <input
                                                type="checkbox"
                                                checked={form.is_serial}
                                                onChange={(e) => setField('is_serial', e.target.checked)}
                                            />
                                            <span>Serial (Multi Serial Number)</span>
                                        </label>
                                        <label className="flex cursor-pointer items-center gap-1.5">
                                            <input
                                                type="checkbox"
                                                checked={form.no_point}
                                                onChange={(e) => setField('no_point', e.target.checked)}
                                            />
                                            <span>Tidak dapat point</span>
                                        </label>
                                        <label className="flex items-center gap-1.5">
                                            <span>Point untuk tukar barang (per satuan dasar)</span>
                                            <input
                                                type="number"
                                                min="0"
                                                value={form.poin_tukar}
                                                onChange={(e) => setField('poin_tukar', e.target.value)}
                                                className="w-24 border border-[#9aa7b8] bg-white px-1.5 py-0.5 text-right"
                                            />
                                        </label>
                                    </div>
                                </div>

                                {/* Komponen Rakitan (ASM) */}
                                {form.tipe === 'rakitan' && (
                                    <div className="mt-4 rounded border border-[#cbd5e1] bg-[#f8fafc] p-3">
                                        <div className="mb-2 flex items-center justify-between">
                                            <span className="font-semibold text-[#1e293b]">
                                                Komponen Rakitan (Bill of Materials)
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setAssemblyComponents((prev) => [
                                                        ...prev,
                                                        { component_item_id: '', unit_id: '', qty: 1, keterangan: '' },
                                                    ])
                                                }
                                                className="win-btn px-2 py-0.5 text-[11px]"
                                            >
                                                + Tambah Komponen
                                            </button>
                                        </div>
                                        <table className="w-full border-collapse border border-[#cbd5e1] bg-white text-[11px]">
                                            <thead className="win-table-header">
                                                <tr>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-left">Item Komponen</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-left w-28">Satuan</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-right w-24">Qty</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-left">Keterangan</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 w-16">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {assemblyComponents.map((row, idx) => (
                                                    <tr key={idx}>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <select
                                                                value={row.component_item_id}
                                                                onChange={(e) => {
                                                                    const picked = componentItems.find(
                                                                        (ci) => String(ci.id) === e.target.value
                                                                    );
                                                                    setAssemblyComponents((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx
                                                                                ? {
                                                                                      ...r,
                                                                                      component_item_id: e.target.value,
                                                                                      unit_id: picked?.base_unit_id || r.unit_id,
                                                                                  }
                                                                                : r
                                                                        )
                                                                    );
                                                                }}
                                                                className="win-input h-6 w-full"
                                                            >
                                                                <option value="">-- Pilih Komponen --</option>
                                                                {componentItems.map((ci) => (
                                                                    <option key={ci.id} value={ci.id}>
                                                                        {ci.kode} - {ci.nama}
                                                                    </option>
                                                                ))}
                                                            </select>
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <select
                                                                value={row.unit_id}
                                                                onChange={(e) =>
                                                                    setAssemblyComponents((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, unit_id: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full"
                                                            >
                                                                <option value="">-</option>
                                                                {units.map((u) => (
                                                                    <option key={u.id} value={u.id}>
                                                                        {u.kode}
                                                                    </option>
                                                                ))}
                                                            </select>
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <input
                                                                type="number"
                                                                step="0.01"
                                                                min="0.01"
                                                                value={row.qty}
                                                                onChange={(e) =>
                                                                    setAssemblyComponents((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, qty: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full text-right"
                                                            />
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <input
                                                                type="text"
                                                                value={row.keterangan}
                                                                onChange={(e) =>
                                                                    setAssemblyComponents((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, keterangan: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full"
                                                            />
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1 text-center">
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    setAssemblyComponents((prev) => prev.filter((_, i) => i !== idx))
                                                                }
                                                                className="text-red-600 hover:underline"
                                                            >
                                                                Hapus
                                                            </button>
                                                        </td>
                                                    </tr>
                                                ))}
                                                {assemblyComponents.length === 0 && (
                                                    <tr>
                                                        <td colSpan={5} className="p-2 text-center text-[#64748b]">
                                                            Belum ada komponen rakitan.
                                                        </td>
                                                    </tr>
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                )}

                                {/* Multi Serial */}
                                {form.is_serial && (
                                    <div className="mt-4 rounded border border-[#bfdbfe] bg-[#eff6ff] p-3">
                                        <div className="mb-2 flex items-center justify-between">
                                            <span className="font-semibold text-[#1e3a8a]">
                                                Daftar Nomor Serial (Multi Serial)
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setSerials((prev) => [
                                                        ...prev,
                                                        {
                                                            serial_number: '',
                                                            warehouse_id: form.warehouse_id || '',
                                                            status: 'available',
                                                            notes: '',
                                                        },
                                                    ])
                                                }
                                                className="win-btn px-2 py-0.5 text-[11px]"
                                            >
                                                + Tambah Serial
                                            </button>
                                        </div>
                                        <table className="w-full border-collapse border border-[#cbd5e1] bg-white text-[11px]">
                                            <thead className="win-table-header">
                                                <tr>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-left">Nomor Serial</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-left w-28">Gudang</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-left w-28">Status</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-left">Catatan</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 w-16">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {serials.map((sn, idx) => (
                                                    <tr key={idx}>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <input
                                                                type="text"
                                                                value={sn.serial_number}
                                                                onChange={(e) =>
                                                                    setSerials((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, serial_number: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                placeholder="SN-..."
                                                                className="win-input h-6 w-full font-mono"
                                                            />
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <select
                                                                value={sn.warehouse_id}
                                                                onChange={(e) =>
                                                                    setSerials((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, warehouse_id: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full"
                                                            >
                                                                <option value="">-</option>
                                                                {warehouses.map((w) => (
                                                                    <option key={w.id} value={w.id}>
                                                                        {w.kode}
                                                                    </option>
                                                                ))}
                                                            </select>
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <select
                                                                value={sn.status}
                                                                onChange={(e) =>
                                                                    setSerials((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, status: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full"
                                                            >
                                                                <option value="available">Tersedia</option>
                                                                <option value="sold">Terjual</option>
                                                                <option value="returned">Retur</option>
                                                            </select>
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <input
                                                                type="text"
                                                                value={sn.notes}
                                                                onChange={(e) =>
                                                                    setSerials((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, notes: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full"
                                                            />
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1 text-center">
                                                            <button
                                                                type="button"
                                                                onClick={() => setSerials((prev) => prev.filter((_, i) => i !== idx))}
                                                                className="text-red-600 hover:underline"
                                                            >
                                                                Hapus
                                                            </button>
                                                        </td>
                                                    </tr>
                                                ))}
                                                {serials.length === 0 && (
                                                    <tr>
                                                        <td colSpan={5} className="p-2 text-center text-[#64748b]">
                                                            Belum ada nomor serial terdaftar.
                                                        </td>
                                                    </tr>
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        )}

                        {/* TAB 2: SATUAN */}
                        {activeTab === 'satuan' && (
                            <div className="max-w-4xl space-y-3">
                                <div className="flex flex-wrap items-center gap-4">
                                    <div className="flex items-center gap-2">
                                        <label className="w-28 text-right font-medium text-[#334155]">Satuan Dasar :</label>
                                        <select
                                            value={form.base_unit_id}
                                            onChange={(e) => setField('base_unit_id', e.target.value)}
                                            className="win-input h-6 w-36"
                                        >
                                            <option value="">-- Pilih --</option>
                                            {units.map((u) => (
                                                <option key={u.id} value={u.id}>
                                                    {u.kode}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <p className="text-[11px] text-red-600">
                                        Disarankan untuk tidak mengubah satuan jika sudah terdapat transaksi yang berhubungan dengan item ini.
                                    </p>
                                </div>

                                <div className="flex items-center gap-2">
                                    <label className="w-28 text-right font-medium text-[#334155]">Harga Pokok :</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        value={form.harga_pokok}
                                        onChange={(e) => setField('harga_pokok', e.target.value)}
                                        className="win-input h-6 w-36 text-right"
                                    />
                                </div>

                                <div className="flex items-center gap-2">
                                    <label className="w-28 text-right font-medium text-[#334155]">Barcode :</label>
                                    <input
                                        type="text"
                                        value={form.barcode}
                                        onChange={(e) => setField('barcode', e.target.value)}
                                        className="win-input h-6 w-48 font-mono"
                                    />
                                </div>

                                <div className="flex items-center gap-2">
                                    <label className="w-28 text-right font-medium text-[#334155]">Komisi Sales :</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        value={form.komisi_sales}
                                        onChange={(e) => setField('komisi_sales', e.target.value)}
                                        className="win-input h-6 w-36 text-right"
                                    />
                                </div>

                                <div className="flex items-start gap-2 pt-2">
                                    <span className="w-28 pt-1 text-right font-medium text-[#334155]">Daftar Konversi :</span>
                                    <div className="flex-1">
                                        <div className="mb-1.5 flex items-center gap-2">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setUnitConversions((prev) => [
                                                        ...prev,
                                                        {
                                                            unit_id: '',
                                                            konversi: 12,
                                                            barcode: '',
                                                            harga_pokok: 0,
                                                            komisi_sales: 0,
                                                            berat: 0,
                                                            is_default_beli: false,
                                                            is_default_jual: false,
                                                        },
                                                    ])
                                                }
                                                className="win-btn px-2.5 py-0.5 text-[11px]"
                                            >
                                                + Tambah Satuan
                                            </button>
                                            <button
                                                type="button"
                                                onClick={handleRecalcBaseCost}
                                                className="win-btn px-2.5 py-0.5 text-[11px]"
                                            >
                                                Hitung Harga Pokok Dasar
                                            </button>
                                        </div>

                                        <table className="w-full border-collapse border border-[#cbd5e1] text-[11px]">
                                            <thead className="win-table-header">
                                                <tr>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-left">Satuan</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-right w-24">Konversi</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-left w-32">Barcode</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-right w-28">Harga Pokok</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 text-right w-24">Komisi Sales</th>
                                                    <th className="border border-[#cbd5e1] px-2 py-1 w-16">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {unitConversions.map((uc, idx) => (
                                                    <tr key={idx}>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <select
                                                                value={uc.unit_id}
                                                                onChange={(e) =>
                                                                    setUnitConversions((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, unit_id: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full"
                                                            >
                                                                <option value="">-- Pilih --</option>
                                                                {units
                                                                    .filter((u) => String(u.id) !== String(form.base_unit_id))
                                                                    .map((u) => (
                                                                        <option key={u.id} value={u.id}>
                                                                            {u.kode}
                                                                        </option>
                                                                    ))}
                                                            </select>
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <input
                                                                type="number"
                                                                step="0.01"
                                                                value={uc.konversi}
                                                                onChange={(e) =>
                                                                    setUnitConversions((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, konversi: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full text-right"
                                                            />
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <input
                                                                type="text"
                                                                value={uc.barcode}
                                                                onChange={(e) =>
                                                                    setUnitConversions((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, barcode: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full font-mono"
                                                            />
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <input
                                                                type="number"
                                                                step="0.01"
                                                                value={uc.harga_pokok}
                                                                onChange={(e) =>
                                                                    setUnitConversions((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, harga_pokok: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full text-right"
                                                            />
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1">
                                                            <input
                                                                type="number"
                                                                step="0.01"
                                                                value={uc.komisi_sales}
                                                                onChange={(e) =>
                                                                    setUnitConversions((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, komisi_sales: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full text-right"
                                                            />
                                                        </td>
                                                        <td className="border border-[#e2e8f0] p-1 text-center">
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    setUnitConversions((prev) => prev.filter((_, i) => i !== idx))
                                                                }
                                                                className="text-red-600 hover:underline"
                                                            >
                                                                Hapus
                                                            </button>
                                                        </td>
                                                    </tr>
                                                ))}
                                                {unitConversions.length === 0 && (
                                                    <tr>
                                                        <td colSpan={6} className="p-2 text-center text-[#64748b]">
                                                            Contoh: 1 DUS = 12 {baseUnitCode}, 1 PAK = 120 {baseUnitCode}.
                                                        </td>
                                                    </tr>
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        )}

                        {/* TAB 3: HARGA JUAL */}
                        {activeTab === 'harga' && (
                            <div className="flex max-w-5xl flex-col gap-4 md:flex-row">
                                <div className="w-full shrink-0 space-y-2 md:w-64">
                                    <div className="font-semibold text-[#334155]">Pilihan Harga Jual :</div>
                                    {PRICE_MODES.map((m) => (
                                        <label key={m.value} className="flex cursor-pointer items-center gap-1.5">
                                            <input
                                                type="radio"
                                                name="price_mode"
                                                checked={form.price_mode === m.value}
                                                onChange={() => setField('price_mode', m.value)}
                                            />
                                            <span>{m.label}</span>
                                        </label>
                                    ))}
                                    <div className="mt-3 rounded border border-[#e2e8f0] bg-[#f8fafc] p-2 text-[11px] text-[#475569]">
                                        <div className="font-semibold">Keterangan :</div>
                                        <p>{PRICE_MODES.find((m) => m.value === form.price_mode)?.desc}</p>
                                    </div>
                                </div>

                                <div className="flex-1">
                                    {form.price_mode === 'single' && (
                                        <div className="space-y-3">
                                            <div className="flex items-center gap-2">
                                                <label className="font-medium text-[#334155]">Harga Jual :</label>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    value={form.margin_persen}
                                                    onChange={(e) => handleSingleMarginChange(e.target.value)}
                                                    className="win-input h-6 w-20 text-right"
                                                />
                                                <span>%</span>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    value={form.harga_jual_default}
                                                    onChange={(e) => handleSinglePriceChange(e.target.value)}
                                                    className="win-input h-6 w-36 text-right font-semibold"
                                                />
                                            </div>
                                            <div className="font-semibold text-[#1e293b]">
                                                Harga Jual Satuan Dasar ({baseUnitCode})
                                            </div>
                                        </div>
                                    )}

                                    {form.price_mode !== 'single' && (
                                        <div className="space-y-2">
                                            <div className="flex items-center justify-between">
                                                <span className="font-semibold text-[#1e293b]">
                                                    Daftar Harga ({PRICE_MODES.find((m) => m.value === form.price_mode)?.label})
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setPrices((prev) => [
                                                            ...prev,
                                                            {
                                                                mode: form.price_mode,
                                                                unit_id: form.base_unit_id || '',
                                                                min_qty: 1,
                                                                max_qty: 0,
                                                                customer_group_id: '',
                                                                level_harga: 'Level 1',
                                                                margin_persen: 0,
                                                                harga_jual: form.harga_jual_default || 0,
                                                            },
                                                        ])
                                                    }
                                                    className="win-btn px-2.5 py-0.5 text-[11px]"
                                                >
                                                    + Tambah Baris Harga
                                                </button>
                                            </div>

                                            <table className="w-full border-collapse border border-[#cbd5e1] text-[11px]">
                                                <thead className="win-table-header">
                                                    <tr>
                                                        {form.price_mode === 'qty' && (
                                                            <>
                                                                <th className="border border-[#cbd5e1] px-2 py-1 text-right">Min Qty</th>
                                                                <th className="border border-[#cbd5e1] px-2 py-1 text-right">Max Qty</th>
                                                            </>
                                                        )}
                                                        {form.price_mode === 'level' && (
                                                            <>
                                                                <th className="border border-[#cbd5e1] px-2 py-1 text-left">Grup Pelanggan</th>
                                                                <th className="border border-[#cbd5e1] px-2 py-1 text-left">Level</th>
                                                            </>
                                                        )}
                                                        <th className="border border-[#cbd5e1] px-2 py-1 text-left">Satuan</th>
                                                        <th className="border border-[#cbd5e1] px-2 py-1 text-right">Margin (%)</th>
                                                        <th className="border border-[#cbd5e1] px-2 py-1 text-right">Harga Jual</th>
                                                        <th className="border border-[#cbd5e1] px-2 py-1 w-14">Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {activePriceRows(form.price_mode).map((row) => (
                                                        <tr key={row._idx}>
                                                            {form.price_mode === 'qty' && (
                                                                <>
                                                                    <td className="border border-[#e2e8f0] p-1">
                                                                        <input
                                                                            type="number"
                                                                            step="0.01"
                                                                            value={row.min_qty}
                                                                            onChange={(e) =>
                                                                                setPrices((prev) =>
                                                                                    prev.map((r, i) =>
                                                                                        i === row._idx
                                                                                            ? { ...r, min_qty: e.target.value }
                                                                                            : r
                                                                                    )
                                                                                )
                                                                            }
                                                                            className="win-input h-6 w-full text-right"
                                                                        />
                                                                    </td>
                                                                    <td className="border border-[#e2e8f0] p-1">
                                                                        <input
                                                                            type="number"
                                                                            step="0.01"
                                                                            value={row.max_qty}
                                                                            onChange={(e) =>
                                                                                setPrices((prev) =>
                                                                                    prev.map((r, i) =>
                                                                                        i === row._idx
                                                                                            ? { ...r, max_qty: e.target.value }
                                                                                            : r
                                                                                    )
                                                                                )
                                                                            }
                                                                            className="win-input h-6 w-full text-right"
                                                                        />
                                                                    </td>
                                                                </>
                                                            )}
                                                            {form.price_mode === 'level' && (
                                                                <>
                                                                    <td className="border border-[#e2e8f0] p-1">
                                                                        <select
                                                                            value={row.customer_group_id}
                                                                            onChange={(e) =>
                                                                                setPrices((prev) =>
                                                                                    prev.map((r, i) =>
                                                                                        i === row._idx
                                                                                            ? {
                                                                                                  ...r,
                                                                                                  customer_group_id: e.target.value,
                                                                                              }
                                                                                            : r
                                                                                    )
                                                                                )
                                                                            }
                                                                            className="win-input h-6 w-full"
                                                                        >
                                                                            <option value="">-- Umum --</option>
                                                                            {customerGroups.map((g) => (
                                                                                <option key={g.id} value={g.id}>
                                                                                    {g.kode} - {g.nama}
                                                                                </option>
                                                                            ))}
                                                                        </select>
                                                                    </td>
                                                                    <td className="border border-[#e2e8f0] p-1">
                                                                        <input
                                                                            type="text"
                                                                            value={row.level_harga}
                                                                            onChange={(e) =>
                                                                                setPrices((prev) =>
                                                                                    prev.map((r, i) =>
                                                                                        i === row._idx
                                                                                            ? { ...r, level_harga: e.target.value }
                                                                                            : r
                                                                                    )
                                                                                )
                                                                            }
                                                                            className="win-input h-6 w-full"
                                                                        />
                                                                    </td>
                                                                </>
                                                            )}
                                                            <td className="border border-[#e2e8f0] p-1">
                                                                <select
                                                                    value={row.unit_id}
                                                                    onChange={(e) =>
                                                                        setPrices((prev) =>
                                                                            prev.map((r, i) =>
                                                                                i === row._idx
                                                                                    ? { ...r, unit_id: e.target.value }
                                                                                    : r
                                                                            )
                                                                        )
                                                                    }
                                                                    className="win-input h-6 w-full"
                                                                >
                                                                    <option value="">-- Dasar --</option>
                                                                    {units.map((u) => (
                                                                        <option key={u.id} value={u.id}>
                                                                            {u.kode}
                                                                        </option>
                                                                    ))}
                                                                </select>
                                                            </td>
                                                            <td className="border border-[#e2e8f0] p-1">
                                                                <input
                                                                    type="number"
                                                                    step="0.01"
                                                                    value={row.margin_persen}
                                                                    onChange={(e) =>
                                                                        setPrices((prev) =>
                                                                            prev.map((r, i) =>
                                                                                i === row._idx
                                                                                    ? { ...r, margin_persen: e.target.value }
                                                                                    : r
                                                                            )
                                                                        )
                                                                    }
                                                                    className="win-input h-6 w-full text-right"
                                                                />
                                                            </td>
                                                            <td className="border border-[#e2e8f0] p-1">
                                                                <input
                                                                    type="number"
                                                                    step="0.01"
                                                                    value={row.harga_jual}
                                                                    onChange={(e) =>
                                                                        setPrices((prev) =>
                                                                            prev.map((r, i) =>
                                                                                i === row._idx
                                                                                    ? { ...r, harga_jual: e.target.value }
                                                                                    : r
                                                                            )
                                                                        )
                                                                    }
                                                                    className="win-input h-6 w-full text-right font-semibold"
                                                                />
                                                            </td>
                                                            <td className="border border-[#e2e8f0] p-1 text-center">
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        setPrices((prev) =>
                                                                            prev.filter((_, i) => i !== row._idx)
                                                                        )
                                                                    }
                                                                    className="text-red-600 hover:underline"
                                                                >
                                                                    Hapus
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    ))}
                                                    {activePriceRows(form.price_mode).length === 0 && (
                                                        <tr>
                                                            <td colSpan={6} className="p-2 text-center text-[#64748b]">
                                                                Belum ada daftar harga untuk mode ini.
                                                            </td>
                                                        </tr>
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}

                        {/* TAB 4: POTONGAN HARGA JUAL */}
                        {activeTab === 'potongan' && (
                            <div className="max-w-4xl space-y-3">
                                <div className="flex items-center gap-2">
                                    <label className="font-medium text-[#334155]">Diskon Bertingkat Default :</label>
                                    <input
                                        type="text"
                                        value={form.tiered_discount}
                                        onChange={(e) => setField('tiered_discount', e.target.value)}
                                        placeholder="contoh: 10+5+2"
                                        className="win-input h-6 w-40 font-mono"
                                    />
                                    <span className="text-[11px] text-[#64748b]">
                                        Format bertingkat (misal 10+5+2) jika tidak diatur per grup di bawah.
                                    </span>
                                </div>

                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setDiscounts((prev) => [
                                                ...prev,
                                                { customer_group_id: '', pot_1: 0, pot_2: 0, pot_3: 0, pot_4: 0 },
                                            ])
                                        }
                                        className="win-btn flex items-center gap-1 px-2.5 py-1 text-[11px]"
                                    >
                                        <img src={BITMAPS.grupPelanggan} alt="" className="h-3.5 w-3.5" />
                                        <span>Grup Pelanggan</span>
                                    </button>
                                </div>

                                <table className="w-full border-collapse border border-[#cbd5e1] text-[11px]">
                                    <thead className="win-table-header">
                                        <tr>
                                            <th className="border border-[#cbd5e1] px-2 py-1 text-left">Kode Grup Pelanggan</th>
                                            <th className="border border-[#cbd5e1] px-2 py-1 text-right w-20">Pot. 1 (%)</th>
                                            <th className="border border-[#cbd5e1] px-2 py-1 text-right w-20">Pot. 2 (%)</th>
                                            <th className="border border-[#cbd5e1] px-2 py-1 text-right w-20">Pot. 3 (%)</th>
                                            <th className="border border-[#cbd5e1] px-2 py-1 text-right w-20">Pot. 4 (%)</th>
                                            <th className="border border-[#cbd5e1] px-2 py-1 text-right w-28">Efektif / Neto</th>
                                            <th className="border border-[#cbd5e1] px-2 py-1 w-16">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {discounts.map((d, idx) => {
                                            const sim = calcEffectiveTieredDiscount(
                                                form.harga_jual_default,
                                                d.pot_1,
                                                d.pot_2,
                                                d.pot_3,
                                                d.pot_4
                                            );
                                            return (
                                                <tr key={idx}>
                                                    <td className="border border-[#e2e8f0] p-1">
                                                        <select
                                                            value={d.customer_group_id}
                                                            onChange={(e) =>
                                                                setDiscounts((prev) =>
                                                                    prev.map((r, i) =>
                                                                        i === idx
                                                                            ? { ...r, customer_group_id: e.target.value }
                                                                            : r
                                                                    )
                                                                )
                                                            }
                                                            className="win-input h-6 w-full"
                                                        >
                                                            <option value="">Semua Grup (Default)</option>
                                                            {customerGroups.map((g) => (
                                                                <option key={g.id} value={g.id}>
                                                                    {g.kode} - {g.nama}
                                                                </option>
                                                            ))}
                                                        </select>
                                                    </td>
                                                    {['pot_1', 'pot_2', 'pot_3', 'pot_4'].map((pk) => (
                                                        <td key={pk} className="border border-[#e2e8f0] p-1">
                                                            <input
                                                                type="number"
                                                                step="0.01"
                                                                min="0"
                                                                max="100"
                                                                value={d[pk]}
                                                                onChange={(e) =>
                                                                    setDiscounts((prev) =>
                                                                        prev.map((r, i) =>
                                                                            i === idx ? { ...r, [pk]: e.target.value } : r
                                                                        )
                                                                    )
                                                                }
                                                                className="win-input h-6 w-full text-right"
                                                            />
                                                        </td>
                                                    ))}
                                                    <td className="border border-[#e2e8f0] px-2 text-right tabular-nums text-[#334155]">
                                                        {sim.effPct}% / {sim.net.toLocaleString('id-ID')}
                                                    </td>
                                                    <td className="border border-[#e2e8f0] p-1 text-center">
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setDiscounts((prev) => prev.filter((_, i) => i !== idx))
                                                            }
                                                            className="text-red-600 hover:underline"
                                                        >
                                                            Hapus
                                                        </button>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                        {discounts.length === 0 && (
                                            <tr>
                                                <td colSpan={7} className="p-2 text-center text-[#64748b]">
                                                    Klik "Grup Pelanggan" untuk menambahkan potongan harga bertingkat.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        {/* TAB 5: LAIN-LAIN */}
                        {activeTab === 'lain' && (
                            <div className="max-w-3xl space-y-3">
                                <div className="flex items-center gap-2">
                                    <label className="w-28 text-right font-medium text-[#334155]">Stok Minimum :</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        value={form.stok_minimum}
                                        onChange={(e) => setField('stok_minimum', e.target.value)}
                                        className="win-input h-6 w-28 text-right"
                                    />
                                    <span className="rounded bg-[#e2e8f0] px-2 py-0.5 text-[11px] font-medium">
                                        {baseUnitCode}
                                    </span>
                                </div>

                                <div className="flex items-center gap-2">
                                    <label className="w-28 text-right font-medium text-[#334155]">Stok Awal :</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        value={form.stok_awal}
                                        onChange={(e) => setField('stok_awal', e.target.value)}
                                        className="win-input h-6 w-28 text-right"
                                    />
                                </div>

                                <div className="flex items-center gap-2">
                                    <label className="w-28 text-right font-medium text-[#334155]">Supplier :</label>
                                    <select
                                        value={form.supplier_id}
                                        onChange={(e) => setField('supplier_id', e.target.value)}
                                        className="win-input h-6 w-60"
                                    >
                                        <option value="">-- Pilih Supplier --</option>
                                        {suppliers.map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.kode} - {s.nama}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="flex items-start gap-2 pt-2">
                                    <span className="w-28 text-right font-medium text-[#334155]">Gambar :</span>
                                    <div className="flex items-start gap-3">
                                        <div className="flex h-44 w-44 items-center justify-center overflow-hidden border border-[#94a3b8] bg-[#f8fafc] text-[11px] text-[#64748b]">
                                            {imagePreview ? (
                                                <img
                                                    src={imagePreview}
                                                    alt={form.nama || 'Gambar Item'}
                                                    className="h-full w-full object-contain"
                                                />
                                            ) : (
                                                <span>Gambar tidak tersedia</span>
                                            )}
                                        </div>
                                        <div className="space-y-2">
                                            <input
                                                ref={fileInputRef}
                                                type="file"
                                                accept="image/*"
                                                onChange={handlePickImage}
                                                className="hidden"
                                            />
                                            <div className="flex flex-col gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => fileInputRef.current?.click()}
                                                    className="win-btn w-28 justify-center py-1 text-[11px]"
                                                >
                                                    Pilih
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={handleClearImage}
                                                    className="win-btn w-28 justify-center py-1 text-[11px]"
                                                >
                                                    Bersihkan
                                                </button>
                                            </div>
                                            <p className="max-w-xs text-[11px] text-[#475569]">
                                                Pastikan ukuran gambar tidak terlalu besar, ukuran terbaik adalah 70x70 pixel (maks 2 MB).
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        )}

                        {/* TAB 6: AKUNTING */}
                        {activeTab === 'akunting' && (
                            <div className="max-w-3xl space-y-2.5">
                                <p className="text-[11px] text-[#475569]">
                                    Override akun per item. Kosongkan / pilih "Ikuti Setting Perkiraan" untuk memakai akun default sistem.
                                </p>
                                {[
                                    ['acc_persediaan', 'Persediaan', ['ASET']],
                                    ['acc_hpp', 'Harga Pokok Penjualan', ['HPP', 'BEBAN']],
                                    ['acc_pendapatan_jual', 'Pendapatan Jual', ['PENDAPATAN', 'PENDAPATAN_LAIN']],
                                    ['acc_pendapatan_jasa', 'Pendapatan Jasa', ['PENDAPATAN', 'PENDAPATAN_LAIN']],
                                    ['acc_retur_jual', 'Retur Penjualan', ['PENDAPATAN']],
                                    ['acc_biaya_non_inv', 'Biaya Non Inventory', ['BEBAN', 'HPP', 'BEBAN_LAIN']],
                                ].map(([key, label, groups]) => {
                                    const opts = accounts.filter((a) => groups.includes(a.kelompok));
                                    const known = !form[key] || opts.some((a) => a.kode === form[key]);

                                    return (
                                        <div key={key} className="flex items-center gap-2">
                                            <label className="w-44 text-right font-medium text-[#334155]">{label} :</label>
                                            {accounts.length ? (
                                                <select value={form[key] || ''} onChange={(e) => setField(key, e.target.value)} className="win-input h-6 w-[360px]">
                                                    <option value="">(Ikuti Setting Perkiraan)</option>
                                                    {!known && <option value={form[key]}>{form[key]}</option>}
                                                    {opts.map((a) => <option key={a.kode} value={a.kode}>{a.kode} - {a.nama}</option>)}
                                                </select>
                                            ) : (
                                                <input type="text" value={form[key]} onChange={(e) => setField(key, e.target.value)} className="win-input h-6 w-28 font-mono" />
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        )}

                        {/* TAB 7: DATA PENDUKUNG PAJAK */}
                        {activeTab === 'pajak' && (
                            <div className="max-w-2xl space-y-3">
                                <div className="flex items-center gap-2">
                                    <label className="w-36 text-right font-medium text-[#334155]">Opsi Barang/Jasa :</label>
                                    <select
                                        value={form.tax_option}
                                        onChange={(e) => setField('tax_option', e.target.value)}
                                        className="win-input h-6 w-56"
                                    >
                                        <option value="Kena Pajak (PPN)">Kena Pajak (PPN)</option>
                                        <option value="Bebas Pajak">Bebas Pajak</option>
                                        <option value="Tidak Kena Pajak">Tidak Kena Pajak</option>
                                    </select>
                                </div>

                                <div className="flex items-start gap-2">
                                    <label className="w-36 pt-1 text-right font-medium text-[#334155]">Kode Referensi :</label>
                                    <div className="space-y-1">
                                        <input
                                            type="text"
                                            value={form.tax_ref_code}
                                            onChange={(e) => setField('tax_ref_code', e.target.value)}
                                            className="win-input h-6 w-56 font-mono"
                                        />
                                        <p className="text-[11px] text-red-600">
                                            Kode Referensi Barang/Jasa untuk Impor ke Coretax, sesuaikan dengan referensi dari DJP
                                        </p>
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>
                </div>

                {/* Bottom Action Toolbar: Simpan, Batal (kiri) - Tutup (kanan) */}
                <ActionToolbar
                    className="shrink-0 px-3 py-2"
                    actions={[
                        {
                            key: 'simpan',
                            label: saving ? 'Menyimpan...' : 'Simpan',
                            icon: BITMAPS.simpan,
                            shortcut: 'F11',
                            disabled: saving,
                            onClick: handleSubmit,
                        },
                        {
                            key: 'batal',
                            label: 'Batal',
                            icon: BITMAPS.refresh,
                            shortcut: 'F12',
                            onClick: handleCancel,
                        },
                        {
                            key: 'tutup',
                            label: 'Tutup',
                            icon: BITMAPS.kembali,
                            shortcut: 'Ctrl+End',
                            align: 'right',
                            onClick: handleClose,
                        },
                    ]}
                />
            </form>
    );
}

export default function ItemForm(props) {
    const isEdit = Boolean(props.item?.id);

    return (
        <RibbonLayout
            title={`${isEdit ? 'Edit Item' : 'Data Item Baru'} - i P o s 4.0.9.0`}
            activeWorkspaceTab={isEdit ? `Edit: ${props.item.kode}` : 'Data Item Baru'}
            initialRibbon="master"
            shortcutHints="[F11] : Simpan, [F12] : Batal, [CTRL+END] : Keluar"
        >
            <Head title={isEdit ? `Edit Item ${props.item.kode}` : 'Data Item Baru'} />
            <ItemFormPanel {...props} variant="page" />
        </RibbonLayout>
    );
}
