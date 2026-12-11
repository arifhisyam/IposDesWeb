<?php

namespace App\Http\Controllers\Akuntansi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Akuntansi\MonthlyProcessRequest;
use App\Http\Requests\Akuntansi\YearlyProcessRequest;
use App\Models\ClosingLog;
use App\Models\FiscalYear;
use App\Services\MonthlyClosingService;
use App\Services\PeriodLockService;
use App\Services\YearEndClosingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Proses Bulanan (kunci periode) dan Proses Tahunan (tutup buku) beserta buka kunci / buka tutup tahun. */
class PeriodClosingController extends Controller
{
    public function __construct(
        private readonly MonthlyClosingService $monthly,
        private readonly YearEndClosingService $yearly,
        private readonly PeriodLockService $locks,
    ) {}

    public function monthly(Request $request): Response
    {
        $u = $request->user();
        $locked = $this->locks->lockedPeriods();
        $last = $locked ? end($locked) : null;
        $next = $last ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $last.'-01')->addMonth() : now();

        return Inertia::render('Proses/Bulanan', [
            'defaults' => ['bulan' => (int) $next->month, 'tahun' => (int) $next->year],
            'locked' => $locked,
            'lastLocked' => $last,
            'logs' => $this->logs('BULAN'),
            'can' => [
                'process' => (bool) $u?->hasPermission('proses.bulanan', 'edit'),
                'unlock' => (bool) $u?->hasPermission('proses.buka_kunci', 'edit'),
            ],
        ]);
    }

    public function processMonth(MonthlyProcessRequest $request): RedirectResponse
    {
        $r = $this->monthly->process($request->periode(), $request->user()?->id, (bool) $request->boolean('perbaikan_stok'));
        $label = PeriodLockService::label($r['periode']);
        $msg = $r['sudah_terkunci']
            ? "Periode {$label} diproses ulang ({$r['akun']} akun, {$r['stok']} baris stok)."
            : "Proses Bulanan {$label} selesai dan periode dikunci ({$r['akun']} akun, {$r['stok']} baris stok).";
        if ($r['stok_minus'] > 0) {
            $msg .= " Peringatan: {$r['stok_minus']} baris stok bersaldo minus, lakukan opname stok.";
        }

        return back()->with('success', $msg);
    }

    public function unlockMonth(MonthlyProcessRequest $request): RedirectResponse
    {
        $periode = $request->periode();
        $this->locks->unlock($periode, $request->user()?->id, (string) $request->input('alasan'));

        return back()->with('success', 'Kunci periode '.PeriodLockService::label($periode).' dibuka.');
    }

    public function yearly(Request $request): Response
    {
        $u = $request->user();
        $tahun = (int) now()->year;
        $closed = FiscalYear::query()->orderBy('tahun')->get()->map(fn ($f) => [
            'tahun' => $f->tahun, 'status' => $f->status, 'laba_bersih' => $f->laba_bersih,
            'closed_at' => $f->closed_at?->format('d/m/Y H:i'), 'reopened_at' => $f->reopened_at?->format('d/m/Y H:i'),
            'alasan_buka' => $f->alasan_buka,
        ]);

        return Inertia::render('Proses/Tahunan', [
            'defaultTahun' => $tahun,
            'years' => $closed,
            'lockedPeriods' => $this->locks->lockedPeriods(),
            'logs' => $this->logs('TAHUN'),
            'can' => [
                'process' => (bool) $u?->hasPermission('proses.tahunan', 'edit'),
                'reopen' => (bool) $u?->hasPermission('proses.buka_kunci', 'edit'),
            ],
        ]);
    }

    public function processYear(YearlyProcessRequest $request): RedirectResponse
    {
        $tahun = (int) $request->input('tahun');
        $r = $this->yearly->close($tahun, $request->user()?->id);

        return back()->with('success', $r['sudah_ditutup']
            ? "Tahun {$tahun} sudah ditutup sebelumnya; tidak ada perubahan."
            : "Proses Tahunan {$tahun} selesai. Laba bersih: ".number_format($r['fiscal_year']->laba_bersih, 2, ',', '.').'.');
    }

    public function reopenYear(YearlyProcessRequest $request): RedirectResponse
    {
        $tahun = (int) $request->input('tahun');
        $this->yearly->reopen($tahun, $request->user()?->id, (string) $request->input('alasan'));

        return back()->with('success', "Tutup tahun {$tahun} dibuka kembali. Jurnal tutup dan saldo awal tahun berikutnya dihapus.");
    }

    private function logs(string $tipe): array
    {
        return ClosingLog::query()->where('tipe', $tipe)->latest('id')->limit(20)->get()->map(fn ($l) => [
            'id' => $l->id, 'periode' => $l->periode, 'aksi' => $l->aksi, 'alasan' => $l->alasan,
            'user' => \App\Models\User::query()->whereKey($l->user_id)->value('username'),
            'waktu' => $l->created_at?->format('d/m/Y H:i'),
        ])->all();
    }
}
