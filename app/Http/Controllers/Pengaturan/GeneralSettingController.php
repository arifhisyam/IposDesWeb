<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaturan\GeneralSettingRequest;
use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Models\Warehouse;
use App\Services\AppSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class GeneralSettingController extends Controller
{
    public function __construct(private readonly AppSettingService $settings) {}

    public function edit(): Response
    {
        $s = $this->settings->all();
        $s['background_url'] = $s['background_path'] ? Storage::disk('public')->url($s['background_path']) : null;

        return Inertia::render('Pengaturan/PengaturanUmum', [
            'settings' => $s,
            'locations' => Warehouse::query()->orderBy('kode')->pluck('kode'),
            'connections' => \App\Models\DatabaseConnection::query()->orderBy('display_name')->get(['id', 'name', 'display_name']),
        ]);
    }

    public function update(GeneralSettingRequest $request): RedirectResponse
    {
        $values = $request->validated()['settings'];
        unset($values['background_path']); // path hanya berubah lewat unggahan

        if ($request->hasFile('background')) {
            $old = $this->settings->get('background_path');
            $values['background_path'] = $request->file('background')->store('background', 'public');
            $values['background_mode'] = 'upload';
            $old && Storage::disk('public')->delete($old);
        } elseif (($values['background_mode'] ?? null) === 'upload' && ! $this->settings->get('background_path')) {
            $values['background_mode'] = 'default'; // belum ada gambar yang diunggah
        }
        $this->settings->save($values);

        return back()->with('success', 'Pengaturan Umum berhasil disimpan.');
    }

    /** Periode Akuntansi (Pengaturan/10): tampilan baca-saja; periode dikelola Proses Bulanan/Tahunan. */
    public function period(): Response
    {
        $closed = FiscalYear::query()->where('status', FiscalYear::CLOSED)->max('tahun');
        $tahun = $closed ? $closed + 1 : (int) now()->format('Y');
        $first = AccountingPeriod::query()->orderBy('periode')->value('periode');

        return Inertia::render('Pengaturan/PeriodeAkuntansi', [
            'period' => [
                'tahun' => $tahun,
                'bulan_akhir' => 12,
                'dari' => sprintf('%04d-01-01', $tahun),
                'sampai' => sprintf('%04d-12-31', $tahun),
                'mulai_tahun' => $first ? (int) substr($first, 0, 4) : $tahun,
                'mulai_bulan' => $first ? (int) substr($first, 5, 2) : 1,
            ],
        ]);
    }
}
