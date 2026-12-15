<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaturan\RestoreRequest;
use App\Services\BackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** Backup (Pengaturan/29) dan Restore (30-31) database. */
class BackupController extends Controller
{
    public function __construct(private readonly BackupService $service) {}

    public function backup(Request $request): Response
    {
        return Inertia::render('Pengaturan/Backup', [
            'info' => ['driver' => $this->service->driver(), 'database' => basename((string) DB::connection()->getDatabaseName()) ?: 'dbkasir', 'sqlite' => $this->service->sqlitePath() !== null],
            'stamp' => now()->format('d-m-Y'),
        ]);
    }

    public function download(Request $request)
    {
        $d = $request->validate(['format' => ['required', 'in:sql,sqlite']]);
        $name = 'backup-'.preg_replace('/[^A-Za-z0-9_-]/', '', pathinfo((string) DB::connection()->getDatabaseName(), PATHINFO_FILENAME) ?: 'dbkasir').'-'.\App\Services\BackupService::stamp('d-m-Y-His');

        if ($d['format'] === 'sqlite') {
            $tmp = tempnam(sys_get_temp_dir(), 'bk');
            $this->service->copySqliteTo($tmp);

            return response()->download($tmp, "{$name}.sqlite", ['Content-Type' => 'application/octet-stream'])->deleteFileAfterSend(true);
        }

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            $this->service->writeSqlDump($out);
            fclose($out);
        }, "{$name}.sql", ['Content-Type' => 'application/sql; charset=UTF-8']);
    }

    public function restorePage(): Response
    {
        return Inertia::render('Pengaturan/Restore', ['info' => ['driver' => $this->service->driver(), 'sqlite' => $this->service->sqlitePath() !== null]]);
    }

    public function restore(RestoreRequest $request)
    {
        $file = $request->file('file');
        $path = $file->getRealPath();
        $ext = strtolower($file->getClientOriginalExtension());

        if ($ext === 'sql') {
            $counts = $this->service->restoreSql($path);
            $msg = 'Restore berhasil: '.count($counts).' tabel dipulihkan.';
        } else {
            $this->service->restoreSqliteFile($path);
            $msg = 'Restore berhasil: file database dipulihkan.';
        }

        // Data user/hak akses bisa berubah: sesi lama tidak lagi dipercaya.
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('db.index')->with('success', $msg.' Silakan pilih database dan login kembali.');
    }
}
