<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\PointSetting;
use App\Models\Region;
use App\Models\Salesperson;
use App\Models\Supplier;
use App\Services\MasterNumberingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RelationMasterController extends Controller
{
    public function __construct(private readonly MasterNumberingService $numberingService)
    {
    }

    // ---- GRUP PELANGGAN ----
    public function customerGroups(Request $request): Response
    {
        $rows = $this->applySearchAndSort(
            CustomerGroup::query(),
            $request,
            ['kode', 'nama', 'potongan_persen', 'level_harga'],
            'kode'
        )->get();

        return Inertia::render('Master/Relasi/GrupPelanggan', [
            'rows' => $rows,
            'filters' => $request->only(['search', 'sort', 'dir']),
        ]);
    }

    public function storeCustomerGroup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:customer_groups,kode'],
            'nama' => ['required', 'string', 'max:100'],
            'potongan_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'level_harga' => ['required', 'integer', 'min:1', 'max:10'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ]);

        $data['potongan_persen'] = $data['potongan_persen'] ?? 0;
        CustomerGroup::query()->create($data);

        return back()->with('success', "Grup Pelanggan '{$data['nama']}' berhasil ditambahkan.");
    }

    public function updateCustomerGroup(Request $request, CustomerGroup $customerGroup): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', Rule::unique('customer_groups', 'kode')->ignore($customerGroup->id)],
            'nama' => ['required', 'string', 'max:100'],
            'potongan_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'level_harga' => ['required', 'integer', 'min:1', 'max:10'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ]);

        $data['potongan_persen'] = $data['potongan_persen'] ?? 0;
        $customerGroup->update($data);

        return back()->with('success', "Grup Pelanggan '{$customerGroup->nama}' berhasil diperbarui.");
    }

    public function destroyCustomerGroup(CustomerGroup $customerGroup): RedirectResponse
    {
        $nama = $customerGroup->nama;
        $customerGroup->delete();

        return back()->with('success', "Grup Pelanggan '{$nama}' berhasil dihapus.");
    }

    // ---- SUPPLIER ----
    public function suppliers(Request $request): Response
    {
        $rows = $this->applySearchAndSort(
            Supplier::query(),
            $request,
            ['kode', 'nama', 'alamat', 'kota', 'telepon', 'kontak'],
            'kode'
        )->get();

        return Inertia::render('Master/Relasi/Supplier', [
            'rows' => $rows,
            'nextCodePreview' => $this->numberingService->preview('supplier'),
            'banks' => Bank::query()->orderBy('kode')->pluck('kode'),
            'filters' => $request->only(['search', 'sort', 'dir']),
        ]);
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        $data = $this->validateSupplier($request);
        if (trim((string) ($data['kode'] ?? '')) === '' || strtoupper(trim((string) $data['kode'])) === 'AUTO') {
            $data['kode'] = $this->numberingService->generateNext('supplier');
        }

        Supplier::query()->create($data);

        return back()->with('success', "Supplier '{$data['nama']}' ({$data['kode']}) berhasil ditambahkan.");
    }

    public function updateSupplier(Request $request, Supplier $supplier): RedirectResponse
    {
        $data = $this->validateSupplier($request, $supplier->id);
        if (trim((string) ($data['kode'] ?? '')) === '') {
            $data['kode'] = $supplier->kode;
        }

        $supplier->update($data);

        return back()->with('success', "Supplier '{$supplier->nama}' berhasil diperbarui.");
    }

    public function destroySupplier(Supplier $supplier): RedirectResponse
    {
        $nama = $supplier->nama;
        $supplier->delete();

        return back()->with('success', "Supplier '{$nama}' berhasil dihapus.");
    }

    // ---- PELANGGAN ----
    public function customers(Request $request): Response
    {
        $rows = $this->applySearchAndSort(
            Customer::query()->with(['customerGroup:id,kode,nama', 'region:id,kode,nama', 'subRegion:id,kode,nama']),
            $request,
            ['kode', 'nama', 'alamat', 'kota', 'telepon', 'kontak'],
            'kode'
        )->get();

        return Inertia::render('Master/Relasi/Pelanggan', [
            'rows' => $rows,
            'nextCodePreview' => $this->numberingService->preview('pelanggan'),
            'customerGroups' => CustomerGroup::query()->orderBy('level_harga')->get(['id', 'kode', 'nama']),
            'regions' => Region::query()->orderBy('nama')->get(['id', 'kode', 'nama', 'parent_id']),
            'banks' => Bank::query()->orderBy('kode')->pluck('kode'),
            'filters' => $request->only(['search', 'sort', 'dir']),
        ]);
    }

    public function storeCustomer(Request $request): RedirectResponse
    {
        $data = $this->validateCustomer($request);
        if (trim((string) ($data['kode'] ?? '')) === '' || strtoupper(trim((string) $data['kode'])) === 'AUTO') {
            $data['kode'] = $this->numberingService->generateNext('pelanggan');
        }

        Customer::query()->create($data);

        return back()->with('success', "Pelanggan '{$data['nama']}' ({$data['kode']}) berhasil ditambahkan.");
    }

    public function updateCustomer(Request $request, Customer $customer): RedirectResponse
    {
        $data = $this->validateCustomer($request, $customer->id);
        if (trim((string) ($data['kode'] ?? '')) === '') {
            $data['kode'] = $customer->kode;
        }

        $customer->update($data);

        return back()->with('success', "Pelanggan '{$customer->nama}' berhasil diperbarui.");
    }

    public function destroyCustomer(Customer $customer): RedirectResponse
    {
        $nama = $customer->nama;
        $customer->delete();

        return back()->with('success', "Pelanggan '{$nama}' berhasil dihapus.");
    }

    // ---- SALES ----
    public function salespeople(Request $request): Response
    {
        $rows = $this->applySearchAndSort(
            Salesperson::query()->with('region:id,kode,nama'),
            $request,
            ['kode', 'nama', 'alamat', 'kota', 'telepon', 'kontak'],
            'kode'
        )->get();

        return Inertia::render('Master/Relasi/Sales', [
            'rows' => $rows,
            'nextCodePreview' => $this->numberingService->preview('sales'),
            'regions' => Region::query()->orderBy('nama')->get(['id', 'kode', 'nama']),
            'banks' => Bank::query()->orderBy('kode')->pluck('kode'),
            'filters' => $request->only(['search', 'sort', 'dir']),
        ]);
    }

    public function storeSalesperson(Request $request): RedirectResponse
    {
        $data = $this->validateSalesperson($request);
        if (trim((string) ($data['kode'] ?? '')) === '' || strtoupper(trim((string) $data['kode'])) === 'AUTO') {
            $data['kode'] = $this->numberingService->generateNext('sales');
        }

        Salesperson::query()->create($data);

        return back()->with('success', "Sales '{$data['nama']}' ({$data['kode']}) berhasil ditambahkan.");
    }

    public function updateSalesperson(Request $request, Salesperson $salesperson): RedirectResponse
    {
        $data = $this->validateSalesperson($request, $salesperson->id);
        if (trim((string) ($data['kode'] ?? '')) === '') {
            $data['kode'] = $salesperson->kode;
        }

        $salesperson->update($data);

        return back()->with('success', "Sales '{$salesperson->nama}' berhasil diperbarui.");
    }

    public function destroySalesperson(Salesperson $salesperson): RedirectResponse
    {
        $nama = $salesperson->nama;
        $salesperson->delete();

        return back()->with('success', "Sales '{$nama}' berhasil dihapus.");
    }

    // ---- POINT PELANGGAN ----
    public function pointSettings(): Response
    {
        $setting = PointSetting::query()->first();
        if (! $setting) {
            $setting = PointSetting::query()->create([
                'mode' => 'none',
                'nominal_per_point' => 10000,
                'non_member_kode' => 'UMUM',
                'nilai_tukar_per_point' => 100,
                'masa_berlaku_hari' => 15,
            ]);
        }

        return Inertia::render('Master/Relasi/PointPelanggan', [
            'setting' => $setting,
        ]);
    }

    public function closePoints(Request $request, \App\Services\PointService $points): RedirectResponse
    {
        $n = $points->closeAll($request->user()?->id);

        return back()->with('success', "Tutup Point selesai: {$n} pelanggan diambil seluruh pointnya.");
    }

    public function updatePointSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:none,gift,discount'],
            'nominal_per_point' => ['required', 'numeric', 'min:1'],
            'periode_dari' => ['nullable', 'date'],
            'periode_sampai' => ['nullable', 'date', 'after_or_equal:periode_dari'],
            'non_member_kode' => ['nullable', 'string', 'max:40'],
            'non_member_dapat_point' => ['boolean'],
            'tukar_dari' => ['nullable', 'date'],
            'tukar_sampai' => ['nullable', 'date'],
            'keterangan_hadiah' => ['nullable', 'string', 'max:1000'],
            'nilai_tukar_per_point' => ['nullable', 'numeric', 'min:0'],
            'masa_berlaku_hari' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'keterangan_potongan' => ['nullable', 'string', 'max:1000'],
        ]);

        $setting = PointSetting::query()->first();
        if ($setting) {
            $setting->update($data);
        } else {
            PointSetting::query()->create($data);
        }

        return back()->with('success', 'Pengaturan Point Pelanggan berhasil disimpan.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSupplier(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'kode' => ['nullable', 'string', 'max:40', Rule::unique('suppliers', 'kode')->ignore($ignoreId)],
            'mata_uang' => ['nullable', 'string', 'max:10'],
            'nama' => ['required', 'string', 'max:150'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'kota' => ['nullable', 'string', 'max:80'],
            'provinsi' => ['nullable', 'string', 'max:80'],
            'negara' => ['nullable', 'string', 'max:80'],
            'kode_pos' => ['nullable', 'string', 'max:20'],
            'telepon' => ['nullable', 'string', 'max:40'],
            'fax' => ['nullable', 'string', 'max:40'],
            'kontak' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:120'],
            'no_rek' => ['nullable', 'string', 'max:60'],
            'pemilik_rek' => ['nullable', 'string', 'max:120'],
            'bank' => ['nullable', 'string', 'max:80'],
            'npwp' => ['nullable', 'string', 'max:40'],
            'jatuh_tempo_hari' => ['nullable', 'integer', 'min:0'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $data['mata_uang'] = ($data['mata_uang'] ?? null) ?: 'IDR';
        $data['negara'] = ($data['negara'] ?? null) ?: 'Indonesia';
        $data['jatuh_tempo_hari'] = $data['jatuh_tempo_hari'] ?? 0;

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCustomer(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'kode' => ['nullable', 'string', 'max:40', Rule::unique('customers', 'kode')->ignore($ignoreId)],
            'mata_uang' => ['nullable', 'string', 'max:10'],
            'nama' => ['required', 'string', 'max:150'],
            'customer_group_id' => ['nullable', 'integer', 'exists:customer_groups,id'],
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'sub_region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'kota' => ['nullable', 'string', 'max:80'],
            'provinsi' => ['nullable', 'string', 'max:80'],
            'negara' => ['nullable', 'string', 'max:80'],
            'kode_pos' => ['nullable', 'string', 'max:20'],
            'telepon' => ['nullable', 'string', 'max:40'],
            'fax' => ['nullable', 'string', 'max:40'],
            'kontak' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:120'],
            'no_rek' => ['nullable', 'string', 'max:60'],
            'pemilik_rek' => ['nullable', 'string', 'max:120'],
            'bank' => ['nullable', 'string', 'max:80'],
            'npwp' => ['nullable', 'string', 'max:40'],
            'nik' => ['nullable', 'string', 'max:30'],
            'paspor' => ['nullable', 'string', 'max:30'],
            'dokumen_pembeli' => ['nullable', 'in:TIN,National ID,Passport,Other ID'],
            'nitku' => ['nullable', 'string', 'max:30'],
            'limit_piutang' => ['nullable', 'numeric', 'min:0'],
            'jatuh_tempo_hari' => ['nullable', 'integer', 'min:0'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $data['mata_uang'] = ($data['mata_uang'] ?? null) ?: 'IDR';
        $data['negara'] = ($data['negara'] ?? null) ?: 'Indonesia';
        $data['limit_piutang'] = $data['limit_piutang'] ?? 0;
        $data['jatuh_tempo_hari'] = $data['jatuh_tempo_hari'] ?? 0;

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSalesperson(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'kode' => ['nullable', 'string', 'max:40', Rule::unique('salespeople', 'kode')->ignore($ignoreId)],
            'mata_uang' => ['nullable', 'string', 'max:10'],
            'nama' => ['required', 'string', 'max:150'],
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'kota' => ['nullable', 'string', 'max:80'],
            'provinsi' => ['nullable', 'string', 'max:80'],
            'negara' => ['nullable', 'string', 'max:80'],
            'kode_pos' => ['nullable', 'string', 'max:20'],
            'telepon' => ['nullable', 'string', 'max:40'],
            'fax' => ['nullable', 'string', 'max:40'],
            'kontak' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:120'],
            'no_rek' => ['nullable', 'string', 'max:60'],
            'pemilik_rek' => ['nullable', 'string', 'max:120'],
            'bank' => ['nullable', 'string', 'max:80'],
            'komisi_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'komisi_nominal' => ['nullable', 'numeric', 'min:0'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $data['mata_uang'] = ($data['mata_uang'] ?? null) ?: 'IDR';
        $data['negara'] = ($data['negara'] ?? null) ?: 'Indonesia';
        $data['komisi_persen'] = $data['komisi_persen'] ?? 0;
        $data['komisi_nominal'] = $data['komisi_nominal'] ?? 0;

        return $data;
    }

    /**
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
