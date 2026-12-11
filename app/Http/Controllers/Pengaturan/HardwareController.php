<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaturan\CustomerDisplayRequest;
use App\Http\Requests\Pengaturan\PrinterSettingRequest;
use App\Models\CustomerDisplay;
use App\Services\AppSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Mini Printer & Kasir (19-20), Customer Display (21), Pilihan Tema (22), Tentang Sistem (23). */
class HardwareController extends Controller
{
    public function __construct(private readonly AppSettingService $settings) {}

    // ---------------------------------------------------------------- Mini Printer & Kasir

    public function printer(): Response
    {
        $s = $this->settings->all();
        $keys = array_filter(array_keys($s), fn ($k) => str_starts_with($k, 'printer_') && $k !== 'printer_logo_path');

        return Inertia::render('Pengaturan/MiniPrinter', [
            'settings' => collect($s)->only($keys)->all(),
            'logo' => $s['printer_logo_path'] ? Storage::disk('public')->url($s['printer_logo_path']) : null,
        ]);
    }

    public function savePrinter(PrinterSettingRequest $request): RedirectResponse
    {
        $d = $request->validated();
        $values = collect($d)->except(['logo', 'hapus_logo'])->all();
        $old = $this->settings->get('printer_logo_path');
        if ($request->hasFile('logo')) {
            $values['printer_logo_path'] = $request->file('logo')->store('printer', 'public');
            $old && Storage::disk('public')->delete($old);
        } elseif ($request->boolean('hapus_logo') && $old) {
            Storage::disk('public')->delete($old);
            $values['printer_logo_path'] = null;
        }
        $this->settings->save($values);

        return back()->with('success', 'Pengaturan Mini Printer & Kasir berhasil disimpan.');
    }

    // ---------------------------------------------------------------- Customer Display

    public function display(): Response
    {
        return Inertia::render('Pengaturan/CustomerDisplay', [
            'displays' => CustomerDisplay::query()->orderBy('nama')->get(),
            'messages' => collect($this->settings->all())->only(['display_welcome_1', 'display_welcome_2', 'display_thanks_1', 'display_thanks_2'])->all(),
            'options' => ['tipe' => CustomerDisplay::TIPE, 'template' => CustomerDisplay::TEMPLATES, 'baudrate' => CustomerDisplay::BAUDRATES],
        ]);
    }

    public function storeDisplay(CustomerDisplayRequest $request): RedirectResponse
    {
        $d = CustomerDisplay::query()->create($this->displayData($request->validated()) + ['is_active' => ! CustomerDisplay::query()->exists()]);

        return back()->with('success', "Customer Display {$d->nama} berhasil ditambahkan.");
    }

    public function updateDisplay(CustomerDisplayRequest $request, CustomerDisplay $display): RedirectResponse
    {
        $display->update($this->displayData($request->validated()));

        return back()->with('success', "Customer Display {$display->nama} berhasil diperbarui.");
    }

    public function activateDisplay(CustomerDisplay $display): RedirectResponse
    {
        DB::transaction(function () use ($display) {
            CustomerDisplay::query()->update(['is_active' => false]);
            $display->update(['is_active' => true]);
        });

        return back()->with('success', "{$display->nama} dijadikan Customer Display aktif.");
    }

    public function destroyDisplay(CustomerDisplay $display): RedirectResponse
    {
        $display->delete();

        return back()->with('success', 'Customer Display dihapus.');
    }

    public function saveMessages(Request $request): RedirectResponse
    {
        $d = $request->validate(collect(['display_welcome_1', 'display_welcome_2', 'display_thanks_1', 'display_thanks_2'])
            ->mapWithKeys(fn ($k) => [$k => ['nullable', 'string', 'max:40']])->all());
        $this->settings->save($d);

        return back()->with('success', 'Pesan Customer Display berhasil disimpan.');
    }

    private function displayData(array $d): array
    {
        if ($d['tipe'] === 'dual_screen') {
            $d['baudrate'] = null;
            $d['template'] = 'generic';
        }

        return $d;
    }

    // ---------------------------------------------------------------- Tema

    public function theme(Request $request): Response
    {
        return Inertia::render('Pengaturan/Tema', [
            'themes' => AppSettingService::THEMES,
            'userTheme' => $request->user()->theme,
            'systemTheme' => $this->settings->get('tema_default'),
            'canSystem' => (bool) $request->user()->hasPermission('pengaturan.hardware', 'edit'),
        ]);
    }

    /** Tema pribadi (null = ikut tema sistem). Boleh dilakukan setiap user untuk dirinya sendiri. */
    public function saveUserTheme(Request $request): RedirectResponse
    {
        $d = $request->validate(['theme' => ['nullable', Rule::in(array_keys(AppSettingService::THEMES))]]);
        $request->user()->forceFill(['theme' => $d['theme'] ?? null])->save();

        return back()->with('success', 'Tema tampilan Anda disimpan.');
    }

    public function saveSystemTheme(Request $request): RedirectResponse
    {
        $d = $request->validate(['theme' => ['required', Rule::in(array_keys(AppSettingService::THEMES))]]);
        $this->settings->save(['tema_default' => $d['theme']]);

        return back()->with('success', 'Tema bawaan sistem disimpan.');
    }

    // ---------------------------------------------------------------- Informasi

    public function about(): Response
    {
        return Inertia::render('Pengaturan/Tentang', [
            'info' => [
                'produk' => config('ipos.produk'), 'edisi' => config('ipos.edisi'), 'versi' => config('ipos.versi'), 'build' => config('ipos.build'),
                'pembuat' => config('ipos.pembuat'), 'laravel' => app()->version(), 'php' => PHP_VERSION,
                'database' => DB::connection()->getDriverName(),
            ],
        ]);
    }
}
