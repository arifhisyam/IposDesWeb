<?php

namespace App\Http\Controllers;

use App\Models\DatabaseConnection;
use App\Services\DatabaseConnectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DatabaseConnectionController extends Controller
{
    public function __construct(private readonly DatabaseConnectionService $dbService)
    {
    }

    public function index(Request $request): Response
    {
        return Inertia::render('DatabaseConnection', [
            'profiles' => $this->dbService->listProfiles(),
            'activeConnection' => $this->dbService->activeProfile($request),
            'isAuthenticated' => (bool) $request->user(),
            'canDelete' => (bool) $request->user()?->hasPermission('pengaturan.database', 'delete'),
            'hasSelectedDb' => $request->session()->has(DatabaseConnectionService::SESSION_KEY),
        ]);
    }

    public function test(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'driver' => ['required', 'in:sqlite,mysql,pgsql'],
            'host' => ['nullable', 'string', 'max:120'],
            'port' => ['nullable', 'string', 'max:10'],
            'database' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $this->dbService->testConnection($validated);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function scan(): JsonResponse
    {
        $profiles = $this->dbService->scanLocalSqliteFiles();

        return response()->json([
            'ok' => true,
            'message' => 'Daftar database lokal berhasil dipindai.',
            'profiles' => $profiles,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'display_name' => ['nullable', 'string', 'max:120'],
            'driver' => ['required', 'in:sqlite,mysql,pgsql'],
            'host' => ['nullable', 'string', 'max:120'],
            'port' => ['nullable', 'string', 'max:10'],
            'database' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        $test = $this->dbService->testConnection($validated);
        if (! $test['ok']) {
            return back()->withErrors(['database' => $test['message']]);
        }

        $profile = DatabaseConnection::query()->updateOrCreate(
            ['name' => $validated['name']],
            [
                'display_name' => $validated['display_name'] ?: $validated['name'],
                'driver' => $validated['driver'],
                'host' => ($validated['host'] ?? null) ?: '127.0.0.1',
                'port' => $validated['port'] ?: null,
                'database' => $validated['database'],
                'username' => $validated['username'] ?: null,
                'password' => $validated['password'] ?? null,
                'is_active' => true,
                'last_tested_at' => now(),
            ]
        );

        $stay = $this->dbService->switchTo($request, $profile);
        $msg = "Profil koneksi '{$profile->name}' berhasil disimpan dan dipilih.";

        return $stay ? back()->with('success', $msg) : redirect()->route('login')->with('success', $msg.' Silakan login ke database ini.');
    }

    public function createDatabase(Request $request): RedirectResponse
    {
        // Sebelum login dibutuhkan untuk bootstrap; setelah login wajib berizin Pengaturan Database.
        abort_if($request->user() && ! $request->user()->hasPermission('pengaturan.database', 'create'), 403, 'Anda tidak memiliki hak akses untuk fitur ini.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'host' => ['nullable', 'string', 'max:120'],
        ], [
            'name.regex' => 'Nama database hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
        ]);

        $profile = $this->dbService->createSqliteProfile(
            $validated['name'],
            ($validated['host'] ?? null) ?: '127.0.0.1'
        );

        $stay = $this->dbService->switchTo($request, $profile);
        $msg = "Database baru '{$profile->name}' berhasil dibuat dan disiapkan (tabel + data awal).";

        return $stay ? back()->with('success', $msg) : redirect()->route('login')->with('success', $msg.' Silakan login ke database baru.');
    }

    public function destroy(Request $request, DatabaseConnection $profile): RedirectResponse
    {
        $request->validate(['confirm_name' => ['required', 'in:'.$profile->name]], ['confirm_name.in' => 'Ketik nama database persis sama untuk mengonfirmasi penghapusan.']);
        $active = $this->dbService->activeProfile($request)['name'] ?? null;
        $name = $profile->name;
        $file = $this->dbService->deleteProfile($profile, $active);

        return back()->with('success', "Database '{$name}' berhasil dihapus".($file ? ' beserta file-nya.' : '.'));
    }

    public function select(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'connection_id' => ['required', 'integer', 'exists:'.DatabaseConnection::validationTable().',id'],
        ]);

        $profile = DatabaseConnection::query()->findOrFail($validated['connection_id']);
        $stay = $this->dbService->switchTo($request, $profile);

        $target = $stay ? route('home') : route('login');

        return redirect($target)->with('success', "Database aktif: {$profile->name}");
    }
}
