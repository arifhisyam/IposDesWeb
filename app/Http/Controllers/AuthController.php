<?php

namespace App\Http\Controllers;

use App\Models\DatabaseConnection;
use App\Models\User;
use App\Services\DatabaseConnectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function __construct(private readonly DatabaseConnectionService $dbService)
    {
    }

    public function showLogin(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has(DatabaseConnectionService::SESSION_KEY)) {
            return redirect()->route('db.index');
        }

        return Inertia::render('Auth/Login', [
            'activeConnection' => $this->dbService->activeProfile($request),
            'trialInfo' => [
                'opened_count' => 5,
                'max_trial' => 99,
                'is_activated' => false,
            ],
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:60'],
            'password' => ['required', 'string'],
            'database_connection_id' => ['nullable', 'integer', 'exists:'.DatabaseConnection::validationTable().',id'],
        ], [
            'username.required' => 'Nama user wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        if (! empty($credentials['database_connection_id'])) {
            $profile = DatabaseConnection::query()->find($credentials['database_connection_id']);
            if ($profile) {
                // Pilih + pasang database di request ini juga, supaya user dicari di database tersebut.
                $this->dbService->switchTo($request, $profile);
            }
        }

        $user = User::query()
            ->with('userGroup')
            ->whereRaw('LOWER(username) = ?', [strtolower(trim($credentials['username']))])
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withInput($request->only('username', 'database_connection_id'))
                ->withErrors(['username' => 'User atau password tidak sesuai.']);
        }

        if (! $user->is_active) {
            return back()
                ->withInput($request->only('username', 'database_connection_id'))
                ->withErrors(['username' => 'Akun user ini sedang dinonaktifkan.']);
        }

        Auth::login($user);
        $request->session()->regenerate();
        // Catat database tempat user login; pindah database = wajib login ulang (UseSelectedDatabase).
        $request->session()->put(\App\Http\Middleware\UseSelectedDatabase::AUTH_DB_KEY, $this->dbService->activeProfile($request)['name'] ?? null);

        $user->forceFill(['last_login_at' => now()])->save();

        // Tampilan Menu "Modul Kasir : Langsung Tampil Modul Kasir": seperti iPos, user kasir langsung masuk layar Kasir.
        if ($this->langsungKasir($user)) {
            return redirect()->route('penjualan.kasir.terminal');
        }

        return redirect()->intended(route('home'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $activeDb = $request->session()->get(DatabaseConnectionService::SESSION_KEY);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($activeDb) {
            $request->session()->put(DatabaseConnectionService::SESSION_KEY, $activeDb);
        }

        return redirect()->route('login')->with('success', 'Anda telah keluar dari sistem.');
    }

    /** Grup non-admin dengan Tampilan Menu "Langsung Tampil Modul Kasir" dan hak tambah transaksi Kasir. */
    private function langsungKasir(User $user): bool
    {
        return ! $user->userGroup?->is_super_admin
            && $user->hasPermission('menu.kasir')
            && $user->hasPermission('penjualan.kasir', 'create');
    }
}
