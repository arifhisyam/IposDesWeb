<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\Brand;
use App\Models\EMoney;
use App\Models\ItemType;
use App\Models\PriceCipher;
use App\Models\Region;
use App\Models\Unit;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SupportingMasterController extends Controller
{
    // ---- SATUAN ITEM ----
    public function units(Request $request): Response
    {
        $rows = $this->applySearchAndSort(
            Unit::query(),
            $request,
            ['kode', 'keterangan'],
            'kode'
        )->get();

        return Inertia::render('Master/Pendukung/Satuan', [
            'rows' => $rows,
            'filters' => $request->only(['search', 'sort', 'dir']),
        ]);
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:20', 'unique:units,kode'],
            'keterangan' => ['nullable', 'string', 'max:120'],
        ]);

        $data['kode'] = strtoupper(trim($data['kode']));
        Unit::query()->create($data);

        return back()->with('success', "Satuan '{$data['kode']}' berhasil ditambahkan.");
    }

    public function updateUnit(Request $request, Unit $unit): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:20', Rule::unique('units', 'kode')->ignore($unit->id)],
            'keterangan' => ['nullable', 'string', 'max:120'],
        ]);

        $data['kode'] = strtoupper(trim($data['kode']));
        $unit->update($data);

        return back()->with('success', "Satuan '{$unit->kode}' berhasil diperbarui.");
    }

    public function destroyUnit(Unit $unit): RedirectResponse
    {
        $kode = $unit->kode;
        $unit->delete();

        return back()->with('success', "Satuan '{$kode}' berhasil dihapus.");
    }

    // ---- JENIS ITEM ----
    public function itemTypes(Request $request): Response
    {
        $rows = $this->applySearchAndSort(
            ItemType::query(),
            $request,
            ['kode', 'nama', 'keterangan'],
            'kode'
        )->get();

        return Inertia::render('Master/Pendukung/Jenis', [
            'rows' => $rows,
            'filters' => $request->only(['search', 'sort', 'dir']),
        ]);
    }

    public function storeItemType(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:item_types,kode'],
            'nama' => ['required', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ]);

        ItemType::query()->create($data);

        return back()->with('success', "Jenis '{$data['nama']}' berhasil ditambahkan.");
    }

    public function updateItemType(Request $request, ItemType $itemType): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', Rule::unique('item_types', 'kode')->ignore($itemType->id)],
            'nama' => ['required', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ]);

        $itemType->update($data);

        return back()->with('success', "Jenis '{$itemType->nama}' berhasil diperbarui.");
    }

    public function destroyItemType(ItemType $itemType): RedirectResponse
    {
        $nama = $itemType->nama;
        $itemType->delete();

        return back()->with('success', "Jenis '{$nama}' berhasil dihapus.");
    }

    // ---- MEREK ----
    public function brands(Request $request): Response
    {
        $rows = $this->applySearchAndSort(
            Brand::query(),
            $request,
            ['kode', 'nama', 'keterangan'],
            'kode'
        )->get();

        return Inertia::render('Master/Pendukung/Merek', [
            'rows' => $rows,
            'filters' => $request->only(['search', 'sort', 'dir']),
        ]);
    }

    public function storeBrand(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:brands,kode'],
            'nama' => ['required', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ]);

        Brand::query()->create($data);

        return back()->with('success', "Merek '{$data['nama']}' berhasil ditambahkan.");
    }

    public function updateBrand(Request $request, Brand $brand): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', Rule::unique('brands', 'kode')->ignore($brand->id)],
            'nama' => ['required', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ]);

        $brand->update($data);

        return back()->with('success', "Merek '{$brand->nama}' berhasil diperbarui.");
    }

    public function destroyBrand(Brand $brand): RedirectResponse
    {
        $nama = $brand->nama;
        $brand->delete();

        return back()->with('success', "Merek '{$nama}' berhasil dihapus.");
    }

    // ---- DEPT / GUDANG ----
    public function warehouses(Request $request): Response
    {
        $rows = $this->applySearchAndSort(
            Warehouse::query(),
            $request,
            ['kode', 'fungsi', 'keterangan', 'alamat'],
            'kode'
        )->get();

        return Inertia::render('Master/Pendukung/Gudang', [
            'rows' => $rows,
            'filters' => $request->only(['search', 'sort', 'dir']),
        ]);
    }

    public function storeWarehouse(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:20', 'unique:warehouses,kode'],
            'fungsi' => ['required', 'string', 'max:50'],
            'keterangan' => ['nullable', 'string', 'max:150'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'telepon' => ['nullable', 'string', 'max:40'],
            'fax' => ['nullable', 'string', 'max:40'],
            'is_active' => ['boolean'],
        ]);

        $data['kode'] = strtoupper(trim($data['kode']));
        Warehouse::query()->create($data);

        return back()->with('success', "Dept/Gudang '{$data['kode']}' berhasil ditambahkan.");
    }

    public function updateWarehouse(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:20', Rule::unique('warehouses', 'kode')->ignore($warehouse->id)],
            'fungsi' => ['required', 'string', 'max:50'],
            'keterangan' => ['nullable', 'string', 'max:150'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'telepon' => ['nullable', 'string', 'max:40'],
            'fax' => ['nullable', 'string', 'max:40'],
            'is_active' => ['boolean'],
        ]);

        $data['kode'] = strtoupper(trim($data['kode']));
        $warehouse->update($data);

        return back()->with('success', "Dept/Gudang '{$warehouse->kode}' berhasil diperbarui.");
    }

    public function destroyWarehouse(Warehouse $warehouse): RedirectResponse
    {
        $kode = $warehouse->kode;
        $warehouse->delete();

        return back()->with('success', "Dept/Gudang '{$kode}' berhasil dihapus.");
    }

    // ---- BANK ----
    public function banks(Request $request): Response
    {
        $rows = $this->applySearchAndSort(
            Bank::query(),
            $request,
            ['kode', 'nama_bank', 'no_rekening', 'atas_nama'],
            'kode'
        )->get();

        return Inertia::render('Master/Pendukung/Bank', [
            'rows' => $rows,
            'filters' => $request->only(['search', 'sort', 'dir']),
        ]);
    }

    public function storeBank(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:banks,kode'],
            'nama_bank' => ['required', 'string', 'max:120'],
            'no_rekening' => ['nullable', 'string', 'max:60'],
            'atas_nama' => ['nullable', 'string', 'max:120'],
            'biaya_admin' => ['nullable', 'numeric', 'min:0'],
        ]);

        $data['biaya_admin'] = $data['biaya_admin'] ?? 0;
        Bank::query()->create($data);

        return back()->with('success', "Bank '{$data['kode']}' berhasil ditambahkan.");
    }

    public function updateBank(Request $request, Bank $bank): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', Rule::unique('banks', 'kode')->ignore($bank->id)],
            'nama_bank' => ['required', 'string', 'max:120'],
            'no_rekening' => ['nullable', 'string', 'max:60'],
            'atas_nama' => ['nullable', 'string', 'max:120'],
            'biaya_admin' => ['nullable', 'numeric', 'min:0'],
        ]);

        $data['biaya_admin'] = $data['biaya_admin'] ?? 0;
        $bank->update($data);

        return back()->with('success', "Bank '{$bank->kode}' berhasil diperbarui.");
    }

    public function destroyBank(Bank $bank): RedirectResponse
    {
        $kode = $bank->kode;
        $bank->delete();

        return back()->with('success', "Bank '{$kode}' berhasil dihapus.");
    }

    // ---- E-MONEY ----
    public function eMoneys(Request $request): Response
    {
        $rows = $this->applySearchAndSort(
            EMoney::query(),
            $request,
            ['kode', 'keterangan'],
            'kode'
        )->get();

        return Inertia::render('Master/Pendukung/EMoney', [
            'rows' => $rows,
            'filters' => $request->only(['search', 'sort', 'dir']),
        ]);
    }

    public function storeEMoney(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:e_moneys,kode'],
            'keterangan' => ['required', 'string', 'max:150'],
            'biaya_admin' => ['nullable', 'numeric', 'min:0'],
        ]);

        $data['biaya_admin'] = $data['biaya_admin'] ?? 0;
        EMoney::query()->create($data);

        return back()->with('success', "E-Money '{$data['kode']}' berhasil ditambahkan.");
    }

    public function updateEMoney(Request $request, EMoney $eMoney): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', Rule::unique('e_moneys', 'kode')->ignore($eMoney->id)],
            'keterangan' => ['required', 'string', 'max:150'],
            'biaya_admin' => ['nullable', 'numeric', 'min:0'],
        ]);

        $data['biaya_admin'] = $data['biaya_admin'] ?? 0;
        $eMoney->update($data);

        return back()->with('success', "E-Money '{$eMoney->kode}' berhasil diperbarui.");
    }

    public function destroyEMoney(EMoney $eMoney): RedirectResponse
    {
        $kode = $eMoney->kode;
        $eMoney->delete();

        return back()->with('success', "E-Money '{$kode}' berhasil dihapus.");
    }

    // ---- WILAYAH ----
    public function regions(Request $request): Response
    {
        $rows = $this->applySearchAndSort(
            Region::query()->with('parent:id,kode,nama'),
            $request,
            ['kode', 'nama'],
            'kode'
        )->get();

        $allRegions = Region::query()->orderBy('nama')->get(['id', 'kode', 'nama']);

        return Inertia::render('Master/Pendukung/Wilayah', [
            'rows' => $rows,
            'parentOptions' => $allRegions,
            'filters' => $request->only(['search', 'sort', 'dir']),
        ]);
    }

    public function storeRegion(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:regions,kode'],
            'nama' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:regions,id'],
        ]);

        Region::query()->create($data);

        return back()->with('success', "Wilayah '{$data['nama']}' berhasil ditambahkan.");
    }

    public function updateRegion(Request $request, Region $region): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', Rule::unique('regions', 'kode')->ignore($region->id)],
            'nama' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:regions,id', Rule::notIn([$region->id])],
        ]);

        $region->update($data);

        return back()->with('success', "Wilayah '{$region->nama}' berhasil diperbarui.");
    }

    public function destroyRegion(Region $region): RedirectResponse
    {
        $nama = $region->nama;
        $region->delete();

        return back()->with('success', "Wilayah '{$nama}' berhasil dihapus.");
    }

    // ---- SANDI ----
    public function ciphers(): Response
    {
        for ($d = 0; $d <= 9; $d++) {
            PriceCipher::query()->firstOrCreate(['digit' => $d], ['huruf' => '']);
        }

        return Inertia::render('Master/Pendukung/Sandi', [
            'ciphers' => PriceCipher::query()->orderBy('digit')->get(),
        ]);
    }

    public function updateCiphers(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ciphers' => ['required', 'array', 'size:10'],
            'ciphers.*.digit' => ['required', 'integer', 'min:0', 'max:9'],
            'ciphers.*.huruf' => ['nullable', 'string', 'max:10'],
            'ciphers.*.keterangan' => ['nullable', 'string', 'max:120'],
        ]);

        foreach ($validated['ciphers'] as $entry) {
            PriceCipher::query()->updateOrCreate(
                ['digit' => $entry['digit']],
                [
                    'huruf' => strtoupper(trim((string) ($entry['huruf'] ?? ''))),
                    'keterangan' => $entry['keterangan'] ?? null,
                ]
            );
        }

        return back()->with('success', 'Tabel Sandi berhasil disimpan.');
    }

    /**
     * Shared search and sort helper for supporting master lists.
     *
     * @param  array<int, string>  $searchColumns
     */
    private function applySearchAndSort(Builder $query, Request $request, array $searchColumns, string $defaultSort): Builder
    {
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($searchColumns, $search) {
                foreach ($searchColumns as $idx => $col) {
                    if ($idx === 0) {
                        $q->where($col, 'like', "%{$search}%");
                    } else {
                        $q->orWhere($col, 'like', "%{$search}%");
                    }
                }
            });
        }

        $sort = (string) $request->query('sort', $defaultSort);
        if (! in_array($sort, $searchColumns, true)) {
            $sort = $defaultSort;
        }

        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($sort, $dir);
    }
}
