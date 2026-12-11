<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** User yang dinonaktifkan saat sedang login langsung dikeluarkan (Fase 8A). */
class EnsureUserActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Akun user ini sedang dinonaktifkan.'], 403)
                : redirect()->route('login')->withErrors(['username' => 'Akun user ini sedang dinonaktifkan.']);
        }

        return $next($request);
    }
}
