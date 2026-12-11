<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaturan\NumberFormatRequest;
use App\Models\Warehouse;
use App\Services\TransactionNumberService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaturan Nomor Transaksi (Pengaturan/17). */
class NumberFormatController extends Controller
{
    public function __construct(private readonly TransactionNumberService $service) {}

    public function index(Request $request): Response
    {
        $locations = Warehouse::query()->where('is_active', true)->orderBy('kode')->pluck('kode');
        $kantor = (string) $request->query('kantor', $request->user()->location_code ?: 'UTM');
        $kantor = $locations->contains($kantor) ? $kantor : ($locations->first() ?? 'UTM');

        $modules = [];
        foreach (TransactionNumberService::MODULES as $prefix => $label) {
            $s = $this->service->settings($prefix, $kantor);
            $last = $this->service->lastNumber($prefix, $kantor);
            $modules[] = [
                'prefix' => $prefix, 'label' => $label, 'format' => array_pad($s['parts'], TransactionNumberService::SLOTS, ''),
                'digit_count' => $s['digit'], 'reset_mode' => $s['reset'], 'last_number' => $last,
                'example' => $this->service->render($s['parts'], $s['digit'], $last + 1, $kantor, Carbon::today()),
            ];
        }

        return Inertia::render('Pengaturan/NomorTransaksi', [
            'kantor' => $kantor, 'locations' => $locations, 'modules' => $modules,
            'tokens' => TransactionNumberService::TOKENS, 'resetModes' => TransactionNumberService::RESET_MODES,
            'maxLength' => TransactionNumberService::MAX_LENGTH,
        ]);
    }

    public function update(NumberFormatRequest $request): RedirectResponse
    {
        $d = $request->validated();
        $this->service->save($d['kantor'], $d['prefix'], $d['format'], (int) $d['digit_count'], $d['reset_mode'], isset($d['last_number']) ? (int) $d['last_number'] : null);

        return back()->with('success', 'Format nomor '.TransactionNumberService::MODULES[$d['prefix']].' berhasil disimpan.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $d = $request->validate(['kantor' => ['required', 'exists:warehouses,kode'], 'prefix' => ['required', 'in:'.implode(',', array_keys(TransactionNumberService::MODULES))]]);
        $this->service->resetCounter($d['prefix'], $d['kantor']);

        return back()->with('success', 'No terakhir berhasil direset ke 0.');
    }
}
