<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\BarcodeTemplate;
use App\Models\Brand;
use App\Models\Item;
use App\Models\PeriodDiscount;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ItemToolsController extends Controller
{
    public function stockCard(Request $request): Response
    {
        $kode = trim((string) $request->input('kode', ''));
        $month = max(1, min(12, (int) $request->input('month', now()->month)));
        $year = max(2000, min(2100, (int) $request->input('year', now()->year)));
        $warehouseId = $request->input('warehouse_id', 'all');

        $selectedItem = null;
        if ($kode !== '') {
            $selectedItem = Item::query()
                ->with('baseUnit:id,kode')
                ->where('kode', $kode)
                ->orWhere('barcode', $kode)
                ->first();
        }

        $movements = [];
        $summary = [
            'saldo_awal' => 0.0,
            'total_masuk' => 0.0,
            'total_keluar' => 0.0,
            'saldo_akhir' => 0.0,
        ];

        if ($selectedItem) {
            $start = Carbon::create($year, $month, 1, 0, 0, 0)->startOfMonth();
            $end = $start->copy()->endOfMonth();

            $baseQuery = StockMovement::query()
                ->where('item_id', $selectedItem->id)
                ->when($warehouseId !== 'all' && is_numeric($warehouseId), fn ($q) => $q->where('warehouse_id', (int) $warehouseId));

            $priorAgg = (clone $baseQuery)
                ->where('tanggal', '<', $start)
                ->selectRaw('COALESCE(SUM(qty_masuk), 0) as masuk, COALESCE(SUM(qty_keluar), 0) as keluar')
                ->first();

            $hasExplicitSaldoAwal = (clone $baseQuery)->where('tipe', 'SALDO_AWAL')->exists();
            $initialBaseline = $hasExplicitSaldoAwal ? 0.0 : (float) $selectedItem->stok_awal;

            $saldoAwal = $initialBaseline + (float) ($priorAgg->masuk ?? 0) - (float) ($priorAgg->keluar ?? 0);
            $runningSaldo = $saldoAwal;
            $totalMasuk = 0.0;
            $totalKeluar = 0.0;

            $rows = (clone $baseQuery)
                ->whereBetween('tanggal', [$start, $end])
                ->orderBy('tanggal')
                ->orderBy('id')
                ->get();

            foreach ($rows as $row) {
                $masuk = (float) $row->qty_masuk;
                $keluar = (float) $row->qty_keluar;
                $runningSaldo += $masuk - $keluar;
                $totalMasuk += $masuk;
                $totalKeluar += $keluar;

                $movements[] = [
                    'id' => $row->id,
                    'no_transaksi' => $row->no_transaksi,
                    'kantor' => $row->kantor,
                    'tanggal' => $row->tanggal->format('Y-m-d H:i'),
                    'tipe' => $row->tipe,
                    'keterangan' => $row->keterangan,
                    'qty_masuk' => $masuk,
                    'qty_keluar' => $keluar,
                    'saldo' => round($runningSaldo, 2),
                    'relasi_nama' => $row->relasi_nama,
                ];
            }

            $summary = [
                'saldo_awal' => round($saldoAwal, 2),
                'total_masuk' => round($totalMasuk, 2),
                'total_keluar' => round($totalKeluar, 2),
                'saldo_akhir' => round($runningSaldo, 2),
            ];
        }

        return Inertia::render('Master/Tools/KartuStok', [
            'selectedItem' => $selectedItem,
            'movements' => $movements,
            'summary' => $summary,
            'warehouses' => Warehouse::query()->orderBy('kode')->get(['id', 'kode', 'fungsi']),
            'items' => Item::query()->orderBy('kode')->get(['id', 'kode', 'barcode', 'nama']),
            'filters' => [
                'kode' => $kode,
                'month' => $month,
                'year' => $year,
                'warehouse_id' => $warehouseId,
            ],
        ]);
    }

    public function barcode(): Response
    {
        if (BarcodeTemplate::query()->count() === 0) {
            foreach ([
                ['nama' => 'ROL_106x28mm', 'width_mm' => 50, 'height_mm' => 28, 'columns' => 2],
                ['nama' => 'ROL_96x18mm', 'width_mm' => 45, 'height_mm' => 18, 'columns' => 2],
                ['nama' => 'TJ-107-OK', 'width_mm' => 50, 'height_mm' => 20, 'columns' => 3],
            ] as $tpl) {
                BarcodeTemplate::query()->firstOrCreate(['nama' => $tpl['nama']], $tpl);
            }
        }

        return Inertia::render('Master/Tools/Barcode', [
            'items' => Item::query()
                ->with('baseUnit:id,kode')
                ->orderBy('kode')
                ->get(['id', 'kode', 'barcode', 'nama', 'harga_jual_default', 'base_unit_id']),
            'templates' => BarcodeTemplate::query()->orderBy('nama')->get(),
        ]);
    }

    public function storeBarcodeTemplate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:80', 'unique:barcode_templates,nama'],
            'width_mm' => ['required', 'numeric', 'min:10', 'max:200'],
            'height_mm' => ['required', 'numeric', 'min:10', 'max:200'],
            'columns' => ['required', 'integer', 'min:1', 'max:6'],
            'show_price' => ['boolean'],
            'show_name' => ['boolean'],
        ]);

        BarcodeTemplate::query()->create($data);

        return back()->with('success', "Template barcode {$data['nama']} berhasil ditambahkan.");
    }

    public function destroyBarcodeTemplate(BarcodeTemplate $barcodeTemplate): RedirectResponse
    {
        $barcodeTemplate->delete();

        return back()->with('success', 'Template barcode berhasil dihapus.');
    }

    public function datasheet(Request $request): Response
    {
        [$items, $filters] = $this->queryDatasheetItems($request);

        return Inertia::render('Master/Tools/Datasheet', [
            'items' => $items,
            'brands' => Brand::query()->orderBy('kode')->get(['id', 'kode', 'nama']),
            'filters' => $filters,
        ]);
    }

    public function updateDatasheet(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.id' => ['required', 'exists:items,id'],
            'rows.*.harga_pokok' => ['required', 'numeric', 'min:0'],
            'rows.*.harga_jual_default' => ['required', 'numeric', 'min:0'],
            'rows.*.margin_persen' => ['nullable', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['rows'] as $row) {
                $hpp = (float) $row['harga_pokok'];
                $jual = (float) $row['harga_jual_default'];
                $margin = isset($row['margin_persen'])
                    ? (float) $row['margin_persen']
                    : ($hpp > 0 ? round((($jual - $hpp) / $hpp) * 100, 2) : 0);

                Item::query()->where('id', $row['id'])->update([
                    'harga_pokok' => $hpp,
                    'harga_jual_default' => $jual,
                    'margin_persen' => $margin,
                ]);
            }
        });

        return back()->with('success', count($data['rows']).' harga item berhasil diperbarui.');
    }

    public function exportDatasheet(Request $request): StreamedResponse
    {
        [$items] = $this->queryDatasheetItems($request);

        return response()->streamDownload(function () use ($items) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Kode Item', 'Barcode', 'Nama Item', 'Jenis', 'Merek', 'Rak', 'Tipe Item', 'Harga Pokok', 'Harga Jual', 'Satuan', 'Keterangan']);

            foreach ($items as $item) {
                fputcsv($out, [
                    $item->kode,
                    $item->barcode,
                    $item->nama,
                    $item->itemType?->kode ?? '',
                    $item->brand?->kode ?? '',
                    $item->rak ?? '',
                    $item->tipe,
                    $item->harga_pokok,
                    $item->harga_jual_default,
                    $item->baseUnit?->kode ?? '',
                    $item->keterangan ?? '',
                ]);
            }

            fclose($out);
        }, 'datasheet-harga-jual-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function discounts(): Response
    {
        return Inertia::render('Master/Tools/DiskonPeriode', [
            'discounts' => PeriodDiscount::query()
                ->with('items:id,kode,nama')
                ->withCount('items')
                ->orderBy('prioritas')
                ->orderBy('kode')
                ->get(),
            'items' => Item::query()->orderBy('kode')->get(['id', 'kode', 'nama']),
        ]);
    }

    public function storeDiscount(Request $request): RedirectResponse
    {
        $data = $this->validateDiscount($request);

        DB::transaction(function () use ($data) {
            $discount = PeriodDiscount::query()->create($this->extractDiscountAttributes($data));
            if (! $discount->applies_to_all) {
                $discount->items()->sync($data['item_ids'] ?? []);
            }
        });

        return back()->with('success', "Diskon periode {$data['kode']} berhasil ditambahkan.");
    }

    public function updateDiscount(Request $request, PeriodDiscount $periodDiscount): RedirectResponse
    {
        $data = $this->validateDiscount($request, $periodDiscount);

        DB::transaction(function () use ($periodDiscount, $data) {
            $periodDiscount->update($this->extractDiscountAttributes($data));
            $periodDiscount->items()->sync($periodDiscount->applies_to_all ? [] : ($data['item_ids'] ?? []));
        });

        return back()->with('success', "Diskon periode {$periodDiscount->kode} berhasil diperbarui.");
    }

    public function destroyDiscount(PeriodDiscount $periodDiscount): RedirectResponse
    {
        $kode = $periodDiscount->kode;
        $periodDiscount->delete();

        return back()->with('success', "Diskon periode {$kode} berhasil dihapus.");
    }

    private function queryDatasheetItems(Request $request): array
    {
        $q1 = trim((string) $request->input('q1', ''));
        $q2 = trim((string) $request->input('q2', ''));
        $brandId = $request->input('brand_id', 'all');
        $priceMode = (string) $request->input('price_mode', 'all');
        $sort = (string) $request->input('sort', 'kode');
        $dir = strtolower((string) $request->input('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        if (! in_array($sort, ['kode', 'nama', 'harga_pokok', 'harga_jual_default'], true)) {
            $sort = 'kode';
        }

        $query = Item::query()
            ->with(['itemType:id,kode', 'brand:id,kode', 'baseUnit:id,kode']);

        if ($q1 !== '') {
            $query->where(function ($sub) use ($q1) {
                $sub->where('kode', 'like', "%{$q1}%")
                    ->orWhere('barcode', 'like', "%{$q1}%")
                    ->orWhere('nama', 'like', "%{$q1}%");
            });
        }

        if ($q2 !== '') {
            $query->where(function ($sub) use ($q2) {
                $sub->where('rak', 'like', "%{$q2}%")
                    ->orWhereHas('itemType', fn ($t) => $t->where('kode', 'like', "%{$q2}%")->orWhere('nama', 'like', "%{$q2}%"))
                    ->orWhereHas('baseUnit', fn ($u) => $u->where('kode', 'like', "%{$q2}%"));
            });
        }

        if ($brandId !== 'all' && is_numeric($brandId)) {
            $query->where('brand_id', (int) $brandId);
        }

        if ($priceMode === 'none') {
            $query->where('harga_jual_default', '<=', 0);
        } elseif (in_array($priceMode, ['single', 'unit', 'qty', 'level'], true)) {
            $query->where('price_mode', $priceMode);
        }

        return [
            $query->orderBy($sort, $dir)->get(),
            [
                'q1' => $q1,
                'q2' => $q2,
                'brand_id' => $brandId,
                'price_mode' => $priceMode,
                'sort' => $sort,
                'dir' => $dir,
            ],
        ];
    }

    private function validateDiscount(Request $request, ?PeriodDiscount $discount = null): array
    {
        return $request->validate([
            'kode' => ['required', 'string', 'max:60', Rule::unique('period_discounts', 'kode')->ignore($discount?->id)],
            'nama' => ['nullable', 'string', 'max:255'],
            'tipe_periode' => ['required', Rule::in(['tanggal', 'hari', 'jam', 'selamanya'])],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date'],
            'hari_aktif' => ['nullable', 'array'],
            'jam_mulai' => ['nullable', 'string', 'max:10'],
            'jam_selesai' => ['nullable', 'string', 'max:10'],
            'pot_1' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pot_2' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pot_3' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pot_4' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'prioritas' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
            'applies_to_all' => ['boolean'],
            'item_ids' => ['nullable', 'array'],
            'item_ids.*' => ['exists:items,id'],
        ]);
    }

    private function extractDiscountAttributes(array $data): array
    {
        return [
            'kode' => $data['kode'],
            'nama' => $data['nama'] ?? null,
            'tipe_periode' => $data['tipe_periode'],
            'tanggal_mulai' => $data['tanggal_mulai'] ?? null,
            'tanggal_selesai' => $data['tanggal_selesai'] ?? null,
            'hari_aktif' => $data['hari_aktif'] ?? null,
            'jam_mulai' => $data['jam_mulai'] ?? null,
            'jam_selesai' => $data['jam_selesai'] ?? null,
            'pot_1' => (float) ($data['pot_1'] ?? 0),
            'pot_2' => (float) ($data['pot_2'] ?? 0),
            'pot_3' => (float) ($data['pot_3'] ?? 0),
            'pot_4' => (float) ($data['pot_4'] ?? 0),
            'prioritas' => (int) ($data['prioritas'] ?? 1),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'applies_to_all' => (bool) ($data['applies_to_all'] ?? true),
        ];
    }
}
