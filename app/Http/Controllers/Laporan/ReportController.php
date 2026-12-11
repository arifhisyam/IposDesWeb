<?php

namespace App\Http\Controllers\Laporan;

use App\Http\Controllers\Controller;
use App\Models\CompanyProfile;
use App\Services\AccountAccessService;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportOptions;
use App\Services\Reports\ReportRegistry;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pintu tunggal semua laporan (Fase 7A-7C). Query ada di ReportDefinition; controller hanya
 * menormalkan filter, memanggil build(), lalu merender tabel / cetak / CSV dari hasil yang sama.
 */
class ReportController extends Controller
{
    public function __construct(private readonly ReportRegistry $registry) {}

    private function resolve(Request $r, string $key): array
    {
        $def = $this->registry->find($key) ?? abort(404, 'Laporan tidak ditemukan.');
        // Izin per laporan: laporan.operasional (7A), laporan.hutang_piutang (7B), laporan.keuangan (7C).
        abort_unless($r->user()?->hasPermission($def->permission(), $this->needsPrint($r) ? 'print' : 'view'), 403, 'Anda tidak memiliki hak akses untuk fitur ini.');

        $filters = $def->normalize($r->query());
        $filters['_akun_boleh'] = app(AccountAccessService::class)->allowedCodes($r->user());
        $variant = (string) $r->query('jenis_laporan', '');
        if (! array_key_exists($variant, $def->variants())) {
            $variant = $def->defaultVariant();
        }

        return [$def, $filters, $variant];
    }

    private function needsPrint(Request $r): bool
    {
        return in_array($r->route()?->getName(), ['laporan.cetak', 'laporan.csv'], true);
    }

    public function show(Request $r, string $key): Response
    {
        [$def, $filters, $variant] = $this->resolve($r, $key);
        $result = $r->boolean('tampil') ? $def->build($filters, $variant)->toArray() : null;

        return Inertia::render('Laporan/Halaman', [
            'report' => $this->meta($def),
            'filters' => \Illuminate\Support\Arr::except($filters, '_akun_boleh'),
            'variant' => $variant,
            'options' => $this->limitAccounts(ReportOptions::forFields($def->fields()), $filters['_akun_boleh']),
            'result' => $result,
            'can' => ['print' => (bool) $r->user()?->hasPermission($def->permission(), 'print')],
        ]);
    }

    public function print(Request $r, string $key): Response
    {
        [$def, $filters, $variant] = $this->resolve($r, $key);

        return Inertia::render('Laporan/Cetak', [
            'report' => $this->meta($def),
            'variantLabel' => $def->variants()[$variant],
            'filters' => \Illuminate\Support\Arr::except($filters, '_akun_boleh'),
            'result' => $def->build($filters, $variant)->toArray(),
            'company' => CompanyProfile::current()->letterhead(), // kop dari Data Perusahaan (Fase 8A)
            'printedBy' => $r->user()?->name,
            'printedAt' => now()->format('d/m/Y H:i'),
        ]);
    }

    public function csv(Request $r, string $key): StreamedResponse
    {
        [$def, $filters, $variant] = $this->resolve($r, $key);
        $result = $def->build($filters, $variant);
        $header = array_column($result->columns, 'label');
        $rows = $result->flatRows();

        return response()->streamDownload(function () use ($header, $rows, $def, $variant) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [$def->title().' - '.$def->variants()[$variant]], ';');
            fputcsv($out, $header, ';');
            foreach ($rows as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, $def->key().'-'.$variant.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Dropdown akun hanya memuat akun yang boleh diakses user. */
    private function limitAccounts(array $options, ?array $boleh): array
    {
        if ($boleh !== null && isset($options['accounts'])) {
            $options['accounts'] = array_values(array_filter($options['accounts'], fn ($o) => in_array($o[0], $boleh, true)));
        }

        return $options;
    }

    private function meta(ReportDefinition $def): array
    {
        return [
            'key' => $def->key(),
            'title' => $def->title(),
            'variants' => $def->variants(),
            'fields' => $def->fields(),
            'is_chart' => $def->isChart(),
        ];
    }
}
