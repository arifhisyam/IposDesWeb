<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Services\ExportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Export Item ke Excel/CSV (Pengaturan/26-27). */
class ExportController extends Controller
{
    public function __construct(private readonly ExportService $service) {}

    public function item(): Response
    {
        return Inertia::render('Pengaturan/ExportItem', ['formats' => ExportService::FORMATS, 'prices' => ExportService::PRICES]);
    }

    public function download(Request $request): StreamedResponse
    {
        $d = $request->validate([
            'format' => ['required', Rule::in(array_keys(ExportService::FORMATS))],
            'harga' => ['required', Rule::in(array_keys(ExportService::PRICES))],
        ]);
        $data = $this->service->items($d['format'], $d['harga']);

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $data['header'], ';', '"', '');
            foreach ($data['rows'] as $row) {
                fputcsv($out, $row, ';', '"', '');
            }
            fclose($out);
        }, 'export-item-'.$d['format'].'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
