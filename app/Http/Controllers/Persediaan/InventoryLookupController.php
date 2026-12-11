<?php

namespace App\Http\Controllers\Persediaan;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemSerial;
use App\Models\Warehouse;
use App\Services\SalesService;
use App\Services\StockMovementService;
use Illuminate\Support\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryLookupController extends Controller
{
    /** Pencarian cepat item persediaan (kode / barcode / nama); `gudang` opsional untuk menyertakan stok. */
    public function item(Request $request, SalesService $sales): JsonResponse
    {
        $k = trim((string) $request->query('q'));
        $gudang = $request->filled('gudang') ? (int) $request->query('gudang') : null;

        $items = Item::query()
            ->where('is_active', true)
            ->whereNotIn('tipe', ['jasa', 'non_inventory'])
            ->where(function ($w) use ($k) {
                $w->where('kode', 'like', "%{$k}%")
                    ->orWhere('barcode', 'like', "%{$k}%")
                    ->orWhere('nama', 'like', "%{$k}%")
                    ->orWhereHas('unitConversions', fn ($u) => $u->where('barcode', 'like', "%{$k}%"));
            })
            ->orderByRaw('CASE WHEN kode = ? OR barcode = ? THEN 0 ELSE 1 END', [$k, $k])
            ->orderBy('kode')
            ->limit(15)
            ->with(['brand:id,nama', 'itemType:id,nama'])
            ->get();

        return response()->json($items->map(fn (Item $i) => $this->present($i, $sales, $gudang))->values());
    }

    /** Dialog "Daftar Item": Kata Kunci 1-3, Kode Supplier, Merek, Kantor/Gudang, urutan, paginasi. */
    public function itemList(Request $request, SalesService $sales): JsonResponse
    {
        $gudang = $request->filled('gudang') ? (int) $request->query('gudang') : null;
        $urut = in_array($request->query('urut'), ['kode', 'barcode', 'nama'], true) ? $request->query('urut') : 'kode';
        $arah = $request->query('arah') === 'desc' ? 'desc' : 'asc';

        $q = Item::query()
            ->where('is_active', true)
            ->whereNotIn('tipe', ['jasa', 'non_inventory'])
            ->with(['brand:id,nama', 'itemType:id,nama']);

        if ($k1 = trim((string) $request->query('k1'))) {
            $q->where(fn ($w) => $w->where('kode', 'like', "%{$k1}%")->orWhere('barcode', 'like', "%{$k1}%")->orWhere('nama', 'like', "%{$k1}%"));
        }

        if ($k2 = trim((string) $request->query('k2'))) {
            $q->where(function ($w) use ($k2) {
                $w->where('rak', 'like', "%{$k2}%")
                    ->orWhereHas('itemType', fn ($t) => $t->where('nama', 'like', "%{$k2}%")->orWhere('kode', 'like', "%{$k2}%"))
                    ->orWhereHas('baseUnit', fn ($u) => $u->where('kode', 'like', "%{$k2}%"));
            });
        }

        if ($k3 = trim((string) $request->query('k3'))) {
            $q->where('keterangan', 'like', "%{$k3}%");
        }

        if ($sup = trim((string) $request->query('supplier'))) {
            $q->whereHas('supplier', fn ($s) => $s->where('kode', 'like', "%{$sup}%")->orWhere('nama', 'like', "%{$sup}%"));
        }

        if ($request->filled('brand_id')) {
            $q->where('brand_id', (int) $request->query('brand_id'));
        }

        $page = $q->orderBy($urut, $arah)->paginate(50)->through(
            fn (Item $i) => $this->present($i, $sales, $gudang)
        );

        return response()->json($page);
    }

    /** Serial yang masih tersedia untuk satu item (opsional per gudang). */
    public function serials(Request $request): JsonResponse
    {
        $q = ItemSerial::query()
            ->where('item_id', (int) $request->query('item_id'))
            ->where('status', 'available');

        if ($request->filled('gudang')) {
            $q->where('warehouse_id', (int) $request->query('gudang'));
        }

        return response()->json($q->orderBy('serial_number')->limit(500)->pluck('serial_number')->values());
    }

    /**
     * Stok sistem per item di satu gudang pada tanggal tertentu (dipakai form Opname:
     * tombol "Ambil Item" & kolom Stok Sistem). Filter opsional: kata kunci, jenis, merek, rak.
     */
    public function warehouseStock(Request $request, StockMovementService $stock): JsonResponse
    {
        $gudang = (int) $request->query('gudang');
        abort_unless(Warehouse::query()->whereKey($gudang)->exists(), 422, 'Gudang wajib dipilih.');
        $until = $request->filled('tanggal') ? Carbon::parse($request->query('tanggal'))->endOfDay() : null;
        $ids = array_filter(array_map('intval', (array) $request->query('ids', [])));

        $items = Item::query()
            ->with('baseUnit:id,kode')
            ->where('is_active', true)
            ->whereNotIn('tipe', ['jasa', 'non_inventory'])
            ->when($ids, fn ($q) => $q->whereIn('id', $ids))
            ->when(trim((string) $request->query('q')), function ($q, $k) {
                $q->where(fn ($w) => $w->where('kode', 'like', "%{$k}%")->orWhere('nama', 'like', "%{$k}%")->orWhere('barcode', 'like', "%{$k}%"));
            })
            ->when($request->filled('item_type_id'), fn ($q) => $q->where('item_type_id', (int) $request->query('item_type_id')))
            ->when($request->filled('brand_id'), fn ($q) => $q->where('brand_id', (int) $request->query('brand_id')))
            ->when(trim((string) $request->query('rak')), fn ($q, $rak) => $q->where('rak', 'like', "%{$rak}%"))
            ->orderBy('kode')
            ->limit(1000)
            ->get(['id', 'kode', 'nama', 'base_unit_id', 'harga_pokok', 'is_serial']);

        return response()->json($items->map(fn (Item $i) => [
            'id' => $i->id,
            'kode' => $i->kode,
            'nama' => $i->nama,
            'satuan' => $i->baseUnit?->kode,
            'base_unit_id' => $i->base_unit_id,
            'harga_pokok' => (float) $i->harga_pokok,
            'is_serial' => (bool) $i->is_serial,
            'stok' => $stock->onHand($i->id, $gudang, $until),
        ])->values());
    }

    public function warehouses(): JsonResponse
    {
        return response()->json(
            Warehouse::query()->where('is_active', true)->orderBy('kode')->get(['id', 'kode', 'fungsi'])
        );
    }

    // ------------------------------------------------------------------ util

    private function present(Item $i, SalesService $sales, ?int $gudang): array
    {
        $base = DB::table('units')->where('id', $i->base_unit_id)->first(['id', 'kode']);
        $others = DB::table('item_units')
            ->join('units', 'units.id', '=', 'item_units.unit_id')
            ->where('item_units.item_id', $i->id)
            ->get(['units.id as unit_id', 'units.kode as nama', 'item_units.konversi']);

        $units = collect($base ? [['unit_id' => $base->id, 'nama' => $base->kode, 'konversi' => 1.0]] : [])
            ->merge(
                $others->reject(fn ($u) => $base && (int) $u->unit_id === (int) $base->id)
                    ->map(fn ($u) => ['unit_id' => $u->unit_id, 'nama' => $u->nama, 'konversi' => (float) $u->konversi])
            )
            ->values();

        return [
            'id' => $i->id,
            'kode' => $i->kode,
            'nama' => $i->nama,
            'barcode' => $i->barcode,
            'tipe' => $i->tipe,
            'base_unit_id' => $i->base_unit_id,
            'satuan' => $base?->kode,
            'harga_pokok' => (float) $i->harga_pokok,
            'harga_jual' => (float) $i->harga_jual_default,
            'stok_minimum' => (float) $i->stok_minimum,
            'rak' => $i->rak,
            'jenis' => $i->itemType?->nama,
            'merek' => $i->brand?->nama,
            'is_serial' => (bool) $i->is_serial,
            'units' => $units,
            'stok' => $gudang ? $sales->onHand($i->id, $gudang) : null,
        ];
    }
}
