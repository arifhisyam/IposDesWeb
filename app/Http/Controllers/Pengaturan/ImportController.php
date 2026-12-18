<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pengaturan\ImportFileRequest;
use App\Services\Import\ImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Import dari Excel/CSV (Pengaturan/24-25) dan dari program lama iPos 3.x (Pengaturan/28): preview dulu, baru commit. */
class ImportController extends Controller
{
    private const SINGLE = ['item', 'supplier', 'pelanggan', 'saldo_item'];

    public function __construct(private readonly ImportService $service) {}

    public function show(Request $request, string $entity): Response
    {
        abort_unless(in_array($entity, self::SINGLE, true), 404);

        return $this->page($request, 'excel', $entity);
    }

    public function legacy(Request $request): Response
    {
        return $this->page($request, 'lama', null);
    }

    private function page(Request $request, string $mode, ?string $entity): Response
    {
        $defs = $this->service->definitions();

        return Inertia::render('Pengaturan/ImportWizard', [
            'mode' => $mode,
            'entity' => $entity,
            'title' => $mode === 'lama' ? 'Import Data dari Program Lama' : 'Import '.$defs[$entity]->title().' dari Excel',
            'entities' => collect($mode === 'lama' ? ImportService::ORDER : [$entity])->map(fn ($k) => ['key' => $k, 'title' => $defs[$k]->title()])->values(),
            'columns' => $entity ? collect($defs[$entity]->columns())->map(fn ($c) => ['label' => $c['label'], 'required' => $c['required']])->values() : [],
            'preview' => $request->session()->get('import_preview'),
        ]);
    }

    public function template(string $entity)
    {
        $csv = $this->service->templateCsv($entity);

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="contoh-import-'.$entity.'.csv"']);
    }

    public function preview(ImportFileRequest $request): RedirectResponse
    {
        $result = $this->service->preview($request->file('file'), $request->input('entities', []));
        $result['entities'] = array_column($result['sections'], 'entity');

        return back()->with('import_preview', $result);
    }

    public function commit(Request $request): RedirectResponse
    {
        $d = $request->validate(['token' => ['required', 'string', 'size:40'], 'entities' => ['required', 'array'], 'entities.*' => ['string']]);
        $counts = $this->service->commit($d['token'], $d['entities'], $request->user());
        $defs = $this->service->definitions();
        $text = collect($counts)->map(fn ($n, $k) => "{$n} {$defs[$k]->title()}")->implode(', ');

        return back()->with('success', "Impor berhasil: {$text}.");
    }

    public function cancel(Request $request): RedirectResponse
    {
        $d = $request->validate(['token' => ['required', 'string', 'size:40']]);
        $this->service->discard($d['token']);

        return back();
    }
}
