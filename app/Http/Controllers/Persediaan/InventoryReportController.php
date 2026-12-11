<?php

namespace App\Http\Controllers\Persediaan;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Services\StockMovementService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Monitoring Stok Minimum (Persediaan/06) dan Kontrol Mutasi Barang (Persediaan/07),
 * keduanya dihitung dari StockMovementService.
 */
class InventoryReportController extends Controller
{
    public function __construct(private readonly StockMovementService $stock) {}

    // ------------------------------------------------------------------ Stok Minimum

    public function minimumStock(Request $r): Response
    {
        [$gudang, $keyword] = $this->minimumFilters($r);
        $rows = $this->stock->belowMinimum($gudang, $keyword);

        return Inertia::render('Persediaan/StokMinimum', [
            'rows' => $rows->values(),
            'filters' => ['gudang' => $gudang === null ? '' : (string) $gudang, 'q' => $keyword ?? ''],
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('kode')->get(['id', 'kode', 'fungsi']),
            'can' => [
                'print' => (bool) $r->user()?->hasPermission('persediaan.stok_minimum', 'print'),
                'po' => (bool) $r->user()?->hasPermission('pembelian.po', 'create'),
            ],
        ]);
    }

    public function minimumStockCsv(Request $r): StreamedResponse
    {
        [$gudang, $keyword] = $this->minimumFilters($r);
        $rows = $this->stock->belowMinimum($gudang, $keyword);

        return $this->csv('stok-minimum-'.now()->format('Ymd').'.csv',
            ['Kode', 'Nama Item', 'Gudang', 'Satuan', 'Stok', 'Stok Minimum', 'Stok Maksimum', 'Kurang', 'Saran Pesan', 'Supplier'],
            $rows->map(fn ($x) => [$x['kode'], $x['nama'], $x['gudang'], $x['satuan'], $x['stok'], $x['stok_minimum'], $x['stok_maksimum'], $x['kurang'], $x['saran_pesan'], $x['supplier']]));
    }

    private function minimumFilters(Request $r): array
    {
        $gudang = $r->filled('gudang') ? (int) $r->query('gudang') : null;
        $keyword = trim((string) $r->query('q')) ?: null;

        return [$gudang, $keyword];
    }

    // ------------------------------------------------------------------ Mutasi

    public function mutation(Request $r): Response
    {
        [$dari, $sampai, $gudang, $keyword, $aktif] = $this->mutationFilters($r);
        $rows = $this->stock->mutationSummary($dari->copy()->startOfDay(), $sampai->copy()->endOfDay(), $gudang, $keyword, $aktif);

        return Inertia::render('Persediaan/Mutasi', [
            'rows' => $rows,
            'totals' => [
                'stok_awal' => round($rows->sum('stok_awal'), 2),
                'masuk' => round($rows->sum('masuk'), 2),
                'keluar' => round($rows->sum('keluar'), 2),
                'stok_akhir' => round($rows->sum('stok_akhir'), 2),
                'nilai_akhir' => round($rows->sum('nilai_akhir'), 2),
            ],
            'filters' => [
                'dari' => $dari->toDateString(), 'sampai' => $sampai->toDateString(),
                'gudang' => $gudang === null ? '' : (string) $gudang, 'q' => $keyword ?? '', 'aktif' => $aktif,
            ],
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('kode')->get(['id', 'kode', 'fungsi']),
            'can' => ['print' => (bool) $r->user()?->hasPermission('persediaan.mutasi', 'print')],
        ]);
    }

    public function mutationCsv(Request $r): StreamedResponse
    {
        [$dari, $sampai, $gudang, $keyword, $aktif] = $this->mutationFilters($r);
        $rows = $this->stock->mutationSummary($dari->copy()->startOfDay(), $sampai->copy()->endOfDay(), $gudang, $keyword, $aktif);

        return $this->csv('mutasi-item-'.$dari->format('Ymd').'-'.$sampai->format('Ymd').'.csv',
            ['Kode', 'Nama Item', 'Satuan', 'Stok Awal', 'Masuk', 'Keluar', 'Stok Akhir', 'HPP', 'Nilai Akhir'],
            $rows->map(fn ($x) => [$x['kode'], $x['nama'], $x['satuan'], $x['stok_awal'], $x['masuk'], $x['keluar'], $x['stok_akhir'], $x['hpp'], $x['nilai_akhir']]));
    }

    private function mutationFilters(Request $r): array
    {
        $dari = $r->filled('dari') ? Carbon::parse($r->query('dari')) : now()->startOfMonth();
        $sampai = $r->filled('sampai') ? Carbon::parse($r->query('sampai')) : now();
        if ($sampai->lt($dari)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return [
            $dari,
            $sampai,
            $r->filled('gudang') ? (int) $r->query('gudang') : null,
            trim((string) $r->query('q')) ?: null,
            $r->boolean('aktif', true),
        ];
    }

    private function csv(string $name, array $header, $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, ';');
            foreach ($rows as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
