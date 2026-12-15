<?php

namespace App\Http\Middleware;

use App\Services\DatabaseConnectionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pasang database yang dipilih di Koneksi Database sebagai koneksi default request ini.
 *
 * Berjalan setelah StartSession dan sebelum autentikasi + route model binding (lihat priority di bootstrap/app.php),
 * sehingga user, permission, dan seluruh data dibaca dari database yang dipilih.
 * Profil koneksi, session, cache, dan queue tetap di database utama.
 */
class UseSelectedDatabase
{
    /** Nama profil database tempat user di session ini login. */
    public const AUTH_DB_KEY = 'ipos_auth_db';

    public function __construct(private readonly DatabaseConnectionService $service) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            $this->service->activate(null);

            return $next($request);
        }

        $selected = $request->session()->get(DatabaseConnectionService::SESSION_KEY);
        $profile = null;
        if (is_array($selected) && ! empty($selected['id'])) {
            $profile = $this->service->selectedProfile($request);
            if (! $profile) {
                // Profil sudah dihapus: kembali ke pemilihan database.
                $request->session()->forget([DatabaseConnectionService::SESSION_KEY, self::AUTH_DB_KEY]);
                Auth::guard('web')->logout();
            }
        }
        $this->service->activate($profile);

        // Login hanya berlaku untuk database tempat user login (id user berbeda di tiap database).
        $authDb = $request->session()->get(self::AUTH_DB_KEY);
        $loggedIn = $request->session()->has(Auth::guard('web')->getName());
        if ($loggedIn && $authDb !== ($profile?->name)) {
            Auth::guard('web')->logout();
            $request->session()->forget(self::AUTH_DB_KEY);
        }

        return $next($request);
    }
}
