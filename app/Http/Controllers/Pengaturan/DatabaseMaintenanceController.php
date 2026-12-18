<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaturan Database (Pengaturan/DB): Vacuum Standard/Full, Re Index, Patch Database. */
class DatabaseMaintenanceController extends Controller
{
    public function index(): Response
    {
        $conn = DB::connection();

        return Inertia::render('Pengaturan/PengaturanDatabase', [
            'info' => [
                'server' => (string) ($conn->getConfig('host') ?: '127.0.0.1'),
                'database' => basename((string) $conn->getDatabaseName()),
                'driver' => $conn->getDriverName(),
            ],
        ]);
    }

    public function run(Request $request): RedirectResponse
    {
        $d = $request->validate(['aksi' => ['required', 'in:vacuum,vacuum_full,reindex,patch']]);
        $driver = DB::connection()->getDriverName();

        try {
            match ($d['aksi']) {
                'vacuum', 'vacuum_full' => $this->vacuum($driver),
                'reindex' => $this->reindex($driver),
                'patch' => Artisan::call('migrate', ['--force' => true]),
            };
        } catch (\Throwable $e) {
            return back()->withErrors(['aksi' => 'Proses gagal: '.$e->getMessage()]);
        }

        return back()->with('success', match ($d['aksi']) {
            'vacuum' => 'Vacuum Standard selesai.',
            'vacuum_full' => 'Vacuum Full selesai.',
            'reindex' => 'Re Index selesai.',
            'patch' => 'Patch Database selesai.',
        });
    }

    private function vacuum(string $driver): void
    {
        if ($driver === 'sqlite') {
            if (DB::transactionLevel() > 0) {
                return; // VACUUM tidak boleh di dalam transaksi
            }
            DB::connection()->getPdo()->exec('VACUUM');

            return;
        }
        foreach (DB::select('SHOW TABLES') as $row) {
            DB::statement('OPTIMIZE TABLE `'.array_values((array) $row)[0].'`');
        }
    }

    private function reindex(string $driver): void
    {
        if ($driver === 'sqlite') {
            DB::connection()->getPdo()->exec('REINDEX');

            return;
        }
        $this->vacuum($driver);
    }
}
