<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaturan\CompanyRequest;
use App\Models\CompanyProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function edit(): Response
    {
        $c = CompanyProfile::current();

        return Inertia::render('Pengaturan/DataPerusahaan', [
            'company' => $c->only(['nama', 'alamat1', 'alamat2', 'telepon', 'fax', 'npwp', 'nitku', 'tanggal_pkp', 'is_activated']) + ['logo' => $c->logoUrl()],
        ]);
    }

    public function update(CompanyRequest $request): RedirectResponse
    {
        $c = CompanyProfile::current();
        $data = collect($request->validated())->except(['logo', 'hapus_logo'])->all();

        if ($request->hasFile('logo')) {
            $old = $c->logo_path;
            $data['logo_path'] = $request->file('logo')->store('company', 'public');
            $old && Storage::disk('public')->delete($old);
        } elseif ($request->boolean('hapus_logo') && $c->logo_path) {
            Storage::disk('public')->delete($c->logo_path);
            $data['logo_path'] = null;
        }
        $c->update($data);

        return back()->with('success', 'Data Perusahaan berhasil disimpan.');
    }
}
