<?php

namespace App\Http\Middleware;

use App\Services\DatabaseConnectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        if ($user) {
            $user->loadMissing('userGroup');
        }

        $activeConnection = [
            'name' => 'dbkasir',
            'driver' => config('database.default', 'sqlite'),
            'host' => '127.0.0.1',
            'database' => 'dbkasir',
        ];

        try {
            if (Schema::connection(\App\Models\DatabaseConnection::mainConnection())->hasTable('database_connections')) {
                $activeConnection = app(DatabaseConnectionService::class)->activeProfile($request);
            }
        } catch (\Throwable) {
            // Fallback to default connection metadata if migrations have not run yet.
        }

        $company = null;
        $appearance = null;
        try {
            if (Schema::hasTable('company_profiles')) {
                $company = \App\Models\CompanyProfile::current()->letterhead();
                $settings = app(\App\Services\AppSettingService::class);
                $path = $settings->get('background_path');
                $appearance = [
                    'background_mode' => $settings->get('background_mode'),
                    'background_preset' => $settings->get('background_preset'),
                    'theme' => $settings->get('tema_default'),
                    'background_url' => $path ? \Illuminate\Support\Facades\Storage::disk('public')->url($path) : null,
                ];
            }
        } catch (\Throwable) {
            // migrasi Fase 8A belum dijalankan
        }

        return [
            ...parent::share($request),
            'company' => $user ? $company : null,
            'theme' => $user ? ($user->theme ?: ($appearance['theme'] ?? 'classic_blue')) : null,
            'appearance' => $user ? $appearance : null,
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'username' => $user->username,
                    'name' => $user->name,
                    'email' => $user->email,
                    'location_code' => $user->location_code ?? 'UTM',
                    'is_active' => (bool) $user->is_active,
                    'user_group' => $user->userGroup ? [
                        'id' => $user->userGroup->id,
                        'code' => $user->userGroup->code,
                        'name' => $user->userGroup->name,
                        'is_super_admin' => (bool) $user->userGroup->is_super_admin,
                    ] : null,
                ] : null,
                'permissions' => $user ? $user->permissionMap() : [],
            ],
            'activeConnection' => $activeConnection,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
