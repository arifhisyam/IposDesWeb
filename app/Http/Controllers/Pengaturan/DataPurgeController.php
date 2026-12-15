<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaturan\DataPurgeRequest;
use App\Services\DataPurgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Kosongkan Data Transaksi: backup wajib lalu hapus semua transaksi (master tetap). */
class DataPurgeController extends Controller
{
    public function __construct(private readonly DataPurgeService $service) {}

    public function index(Request $request): Response
    {
        $conn = DB::connection();
        $driver = $conn->getDriverName();
        $result = $request->session()->get('kosongkan_file');

        return Inertia::render('Pengaturan/KosongkanData', [
            'info' => [
                'server' => $driver === 'sqlite' ? 'localhost (SQLite)' : ($conn->getConfig('host') ?: '127.0.0.1'),
                'database' => basename((string) $conn->getDatabaseName()) ?: 'dbkasir',
            ],
            'defaultFile' => $this->service->defaultFileName(),
            'result' => $result && $this->service->backupPath($result) ? ['file' => $result] : null,
        ]);
    }

    public function run(DataPurgeRequest $request)
    {
        $res = $this->service->run($request->validated('nama_file'), $request->user());
        // Hanya file hasil proses di sesi ini yang boleh diunduh dari halaman ini.
        $request->session()->put('kosongkan_last', $res['file']);

        return redirect()->route('pengaturan.kosongkan.index')
            ->with('success', "Data transaksi berhasil dikosongkan ({$res['rows']} baris dihapus). Backup tersimpan sebagai {$res['file']}.")
            ->with('kosongkan_file', $res['file']);
    }

    public function download(Request $request)
    {
        $file = (string) $request->validate(['file' => ['required', 'string', 'max:130']])['file'];
        $path = $file ===$request->session()->get('kosongkan_last') ? $this->service->backupPath($file) : null;
        abort_unless($path, 404, 'File backup tidak ditemukan.');

        return response()->download($path, basename($path), ['Content-Type' => 'application/sql; charset=UTF-8']);
    }
}
