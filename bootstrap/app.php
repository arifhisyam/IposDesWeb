<?php

use App\Services\DatabaseConnectionService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\UseSelectedDatabase::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
        ]);
        // Database pilihan harus terpasang setelah session dimulai, tetapi sebelum user dimuat
        // (auth) dan sebelum route model binding, agar semuanya membaca database yang benar.
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: \App\Http\Middleware\UseSelectedDatabase::class,
        );

        $middleware->alias([
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'active' => \App\Http\Middleware\EnsureUserActive::class,
            'db.selected' => \App\Http\Middleware\EnsureDatabaseSelected::class,
        ]);

        // Tamu: belum pilih database -> Form Koneksi DB, sudah pilih -> Login.
        $middleware->redirectGuestsTo(function (Request $request) {
            return $request->session()->has(DatabaseConnectionService::SESSION_KEY)
                ? route('login')
                : route('db.index');
        });
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
