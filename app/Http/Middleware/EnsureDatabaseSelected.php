<?php

namespace App\Http\Middleware;

use App\Services\DatabaseConnectionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memastikan database sudah dipilih pada session ini.
 * Jika belum, pengguna diarahkan ke Form Koneksi Database.
 */
class EnsureDatabaseSelected
{
    public function handle(Request $request, Closure $next): Response
    {
        $selected = $request->session()->get(DatabaseConnectionService::SESSION_KEY);

        if (! is_array($selected) || empty($selected['name'])) {
            return redirect()->route('db.index');
        }

        return $next($request);
    }
}
