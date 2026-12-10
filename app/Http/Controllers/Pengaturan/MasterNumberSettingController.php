<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Models\MasterNumberSetting;
use App\Services\MasterNumberingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MasterNumberSettingController extends Controller
{
    public function __construct(private readonly MasterNumberingService $numberingService)
    {
    }

    public function index(): Response
    {
        foreach (['supplier', 'pelanggan', 'sales', 'item'] as $entity) {
            $this->numberingService->preview($entity);
        }

        $settings = MasterNumberSetting::query()
            ->orderByRaw("CASE entity WHEN 'supplier' THEN 1 WHEN 'pelanggan' THEN 2 WHEN 'sales' THEN 3 ELSE 4 END")
            ->get()
            ->map(fn (MasterNumberSetting $s) => [
                'id' => $s->id,
                'entity' => $s->entity,
                'label' => $s->label,
                'prefix' => $s->prefix,
                'separator' => $s->separator,
                'digit_count' => $s->digit_count,
                'last_number' => $s->last_number,
                'preview' => $s->formatNumber($s->last_number + 1),
            ]);

        return Inertia::render('Pengaturan/NomorMaster', [
            'settings' => $settings,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*.entity' => ['required', 'in:supplier,pelanggan,sales,item'],
            'settings.*.prefix' => ['required', 'string', 'max:20'],
            'settings.*.separator' => ['nullable', 'string', 'max:10'],
            'settings.*.digit_count' => ['required', 'integer', 'min:1', 'max:10'],
            'settings.*.last_number' => ['required', 'integer', 'min:0'],
        ]);

        // Enforce unique prefixes across supplier, pelanggan, and sales (per Pengaturan/18 - Pengaturan Nomor Master.png)
        $relationPrefixes = collect($validated['settings'])
            ->whereIn('entity', ['supplier', 'pelanggan', 'sales'])
            ->map(fn ($item) => strtoupper(trim((string) $item['prefix'])));

        if ($relationPrefixes->count() !== $relationPrefixes->unique()->count()) {
            return back()->withErrors([
                'settings' => 'Format prefix tidak boleh sama antara Supplier, Pelanggan, dan Sales.',
            ]);
        }

        foreach ($validated['settings'] as $item) {
            MasterNumberSetting::query()
                ->where('entity', $item['entity'])
                ->update([
                    'prefix' => strtoupper(trim((string) $item['prefix'])),
                    'separator' => (string) ($item['separator'] ?? ''),
                    'digit_count' => (int) $item['digit_count'],
                    'last_number' => (int) $item['last_number'],
                ]);
        }

        return back()->with('success', 'Pengaturan Nomor Master berhasil disimpan.');
    }
}
