<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Brand;
use App\Models\CustomerGroup;
use App\Models\Item;
use App\Models\ItemType;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\MasterNumberingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    public function __construct(
        private readonly MasterNumberingService $numbering,
    ) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->input('q', ''));
        $tipe = (string) $request->input('tipe', 'all');
        $warehouseId = $request->input('warehouse_id', 'all');
        $sort = (string) $request->input('sort', 'kode');
        $dir = strtolower((string) $request->input('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $allowedSorts = ['kode', 'nama', 'harga_jual_default', 'harga_pokok', 'stok_awal'];
        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'kode';
        }

        $query = Item::query()
            ->with(['baseUnit:id,kode', 'itemType:id,kode,nama', 'brand:id,kode,nama', 'warehouse:id,kode', 'supplier:id,kode,nama'])
            ->withCount(['serials', 'unitConversions']);

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('kode', 'like', "%{$q}%")
                    ->orWhere('barcode', 'like', "%{$q}%")
                    ->orWhere('nama', 'like', "%{$q}%")
                    ->orWhere('keterangan', 'like', "%{$q}%");
            });
        }

        if ($tipe !== 'all' && array_key_exists($tipe, Item::TYPES)) {
            $query->where('tipe', $tipe);
        }

        if ($warehouseId !== 'all' && is_numeric($warehouseId)) {
            $query->where('warehouse_id', (int) $warehouseId);
        }

        $items = $query->orderBy($sort, $dir)->get();

        return Inertia::render('Master/Item/Index', [
            'items' => $items,
            'warehouses' => Warehouse::query()->orderBy('kode')->get(['id', 'kode', 'fungsi']),
            'satuanSalah' => DB::table('item_units as u')
                ->join('items as i', 'i.id', '=', 'u.item_id')
                ->join('units as n', 'n.id', '=', 'u.unit_id')
                ->where('u.konversi', '<=', 0)
                ->orderBy('i.kode')
                ->get(['u.id', 'i.kode', 'i.nama', 'n.kode as satuan', 'u.konversi']),
            'filters' => [
                'q' => $q,
                'tipe' => $tipe,
                'warehouse_id' => $warehouseId,
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]);
    }

    public function hapusSatuanSalah(Request $request): RedirectResponse
    {
        $ids = array_map('intval', (array) $request->input('ids', []));
        DB::table('item_units')->whereIn('id', $ids)->where('konversi', '<=', 0)->delete();

        return back()->with('success', 'Satuan yang salah sudah dihapus.');
    }

    public function create(Request $request): Response|JsonResponse
    {
        $props = [
            'item' => null,
            'nextCode' => $this->numbering->preview('item'),
            ...$this->formOptions(),
        ];

        // Dipakai dialog "Data Item Baru" yang ditumpuk (bukan halaman Inertia).
        if ($this->isDialogRequest($request)) {
            return response()->json($props);
        }

        return Inertia::render('Master/Item/Form', $props);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $this->validateItem($request);

        $item = DB::transaction(function () use ($request, $data) {
            if (empty($data['kode'])) {
                $data['kode'] = $this->numbering->generateNext('item');
            }

            $attributes = $this->extractItemAttributes($data);
            if ($request->hasFile('image')) {
                $attributes['image_path'] = $request->file('image')->store('items', 'public');
            }

            $item = Item::query()->create($attributes);
            $this->syncRelations($item, $data);

            return $item;
        });

        $message = "Item {$item->kode} - {$item->nama} berhasil disimpan.";

        if ($this->isDialogRequest($request)) {
            return response()->json([
                'message' => $message,
                'item' => $item->only(['id', 'kode', 'nama']),
            ], 201);
        }

        return redirect()
            ->route('master.item.edit', $item)
            ->with('success', $message);
    }

    private function isDialogRequest(Request $request): bool
    {
        return $request->wantsJson() && ! $request->header('X-Inertia');
    }

    public function edit(Item $item): Response
    {
        $item->load([
            'unitConversions.unit',
            'prices.unit',
            'prices.customerGroup',
            'discounts.customerGroup',
            'assemblyComponents.componentItem:id,kode,nama,harga_pokok,base_unit_id',
            'assemblyComponents.unit:id,kode',
            'serials.warehouse:id,kode',
        ]);

        return Inertia::render('Master/Item/Form', [
            'item' => $item,
            'nextCode' => $item->kode,
            ...$this->formOptions($item->id),
        ]);
    }

    public function update(Request $request, Item $item): RedirectResponse
    {
        $data = $this->validateItem($request, $item);

        DB::transaction(function () use ($request, $item, $data) {
            $attributes = $this->extractItemAttributes($data);

            if (! empty($data['remove_image']) && $item->image_path) {
                Storage::disk('public')->delete($item->image_path);
                $attributes['image_path'] = null;
            }

            if ($request->hasFile('image')) {
                if ($item->image_path) {
                    Storage::disk('public')->delete($item->image_path);
                }
                $attributes['image_path'] = $request->file('image')->store('items', 'public');
            }

            $item->update($attributes);
            $this->syncRelations($item, $data);
        });

        return redirect()
            ->route('master.item.edit', $item)
            ->with('success', "Item {$item->kode} - {$item->nama} berhasil diperbarui.");
    }

    public function duplicate(Item $item): RedirectResponse
    {
        $copy = DB::transaction(function () use ($item) {
            $item->load(['unitConversions', 'prices', 'discounts', 'assemblyComponents']);

            $newCode = $this->numbering->generateNext('item');
            while (Item::query()->where('kode', $newCode)->exists()) {
                $newCode = $this->numbering->generateNext('item');
            }

            $copy = $item->replicate(['kode', 'barcode', 'image_path']);
            $copy->kode = $newCode;
            $copy->barcode = null;
            $copy->nama = $item->nama.' (Copy)';
            $copy->stok_awal = 0;
            $copy->save();

            foreach ($item->unitConversions as $uc) {
                $copy->unitConversions()->create([
                    'unit_id' => $uc->unit_id,
                    'konversi' => $uc->konversi,
                    'barcode' => null,
                    'harga_pokok' => $uc->harga_pokok,
                    'komisi_sales' => $uc->komisi_sales,
                    'berat' => $uc->berat,
                    'is_default_beli' => $uc->is_default_beli,
                    'is_default_jual' => $uc->is_default_jual,
                ]);
            }

            foreach ($item->prices as $price) {
                $copy->prices()->create($price->only([
                    'unit_id',
                    'mode',
                    'min_qty',
                    'max_qty',
                    'customer_group_id',
                    'level_harga',
                    'margin_persen',
                    'harga_jual',
                ]));
            }

            foreach ($item->discounts as $disc) {
                $copy->discounts()->create($disc->only([
                    'customer_group_id',
                    'pot_1',
                    'pot_2',
                    'pot_3',
                    'pot_4',
                ]));
            }

            foreach ($item->assemblyComponents as $comp) {
                $copy->assemblyComponents()->create($comp->only([
                    'component_item_id',
                    'unit_id',
                    'qty',
                    'keterangan',
                ]));
            }

            return $copy;
        });

        return redirect()
            ->route('master.item.edit', $copy)
            ->with('success', "Item berhasil diduplikasi menjadi {$copy->kode}.");
    }

    public function destroy(Item $item): RedirectResponse
    {
        if ($item->image_path) {
            Storage::disk('public')->delete($item->image_path);
        }

        $kode = $item->kode;
        $item->delete();

        return redirect()
            ->route('master.item.index')
            ->with('success', "Item {$kode} berhasil dihapus.");
    }

    private function formOptions(?int $excludeItemId = null): array
    {
        return [
            'units' => Unit::query()->orderBy('kode')->get(['id', 'kode', 'keterangan']),
            'itemTypes' => ItemType::query()->orderBy('kode')->get(['id', 'kode', 'nama']),
            'brands' => Brand::query()->orderBy('kode')->get(['id', 'kode', 'nama']),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('kode')->get(['id', 'kode', 'fungsi']),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('kode')->get(['id', 'kode', 'nama']),
            'customerGroups' => CustomerGroup::query()->orderBy('kode')->get(['id', 'kode', 'nama', 'level_harga']),
            'componentItems' => Item::query()
                ->when($excludeItemId, fn ($q) => $q->where('id', '!=', $excludeItemId))
                ->whereIn('tipe', ['barang', 'non_inventory', 'jasa'])
                ->with('baseUnit:id,kode')
                ->orderBy('kode')
                ->get(['id', 'kode', 'nama', 'harga_pokok', 'base_unit_id']),
            'accounts' => Account::query()->detail()->orderBy('kode')->get(['kode', 'nama', 'kelompok']),
        ];
    }

    private function validateItem(Request $request, ?Item $item = null): array
    {
        $detailAccount = Rule::exists('accounts', 'kode')->where('is_header', false);

        return $request->validate([
            'kode' => ['nullable', 'string', 'max:60', Rule::unique('items', 'kode')->ignore($item?->id)],
            'barcode' => ['nullable', 'string', 'max:100'],
            'nama' => ['required', 'string', 'max:255'],
            'tipe' => ['required', Rule::in(array_keys(Item::TYPES))],
            'item_type_id' => ['nullable', 'exists:item_types,id'],
            'brand_id' => ['nullable', 'exists:brands,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'base_unit_id' => ['nullable', 'exists:units,id'],
            'mata_uang' => ['nullable', 'string', 'max:10'],
            'rak' => ['nullable', 'string', 'max:50'],
            'keterangan' => ['nullable', 'string'],
            'is_active' => ['boolean'],
            'is_serial' => ['boolean'],
            'no_point' => ['boolean'],
            'poin_tukar' => ['nullable', 'numeric', 'min:0'],
            'stok_minimum' => ['nullable', 'numeric', 'min:0'],
            'stok_maksimum' => ['nullable', 'numeric', 'min:0'],
            'stok_awal' => ['nullable', 'numeric'],
            'harga_pokok' => ['nullable', 'numeric', 'min:0'],
            'komisi_sales' => ['nullable', 'numeric', 'min:0'],
            'price_mode' => ['required', Rule::in(['single', 'qty', 'level', 'unit'])],
            'margin_persen' => ['nullable', 'numeric', 'min:0'],
            'harga_jual_default' => ['nullable', 'numeric', 'min:0'],
            'tiered_discount' => ['nullable', 'string', 'max:50'],
            'image' => ['nullable', 'image', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'acc_hpp' => ['nullable', 'string', 'max:30', $detailAccount],
            'acc_pendapatan_jual' => ['nullable', 'string', 'max:30', $detailAccount],
            'acc_pendapatan_jasa' => ['nullable', 'string', 'max:30', $detailAccount],
            'acc_persediaan' => ['nullable', 'string', 'max:30', $detailAccount],
            'acc_biaya_non_inv' => ['nullable', 'string', 'max:30', $detailAccount],
            'acc_retur_jual' => ['nullable', 'string', 'max:30', $detailAccount],
            'tax_option' => ['nullable', 'string', 'max:50'],
            'tax_ref_code' => ['nullable', 'string', 'max:100'],

            'unit_conversions' => ['nullable', 'array'],
            'unit_conversions.*.unit_id' => ['required', 'exists:units,id'],
            'unit_conversions.*.konversi' => ['required', 'numeric', 'gt:0'],
            'unit_conversions.*.barcode' => ['nullable', 'string', 'max:100'],
            'unit_conversions.*.harga_pokok' => ['nullable', 'numeric', 'min:0'],
            'unit_conversions.*.komisi_sales' => ['nullable', 'numeric', 'min:0'],
            'unit_conversions.*.berat' => ['nullable', 'numeric', 'min:0'],
            'unit_conversions.*.is_default_beli' => ['nullable', 'boolean'],
            'unit_conversions.*.is_default_jual' => ['nullable', 'boolean'],

            'prices' => ['nullable', 'array'],
            'prices.*.unit_id' => ['nullable', 'exists:units,id'],
            'prices.*.mode' => ['required', Rule::in(['qty', 'level', 'unit'])],
            'prices.*.min_qty' => ['nullable', 'numeric', 'min:0'],
            'prices.*.max_qty' => ['nullable', 'numeric', 'min:0'],
            'prices.*.customer_group_id' => ['nullable', 'exists:customer_groups,id'],
            'prices.*.level_harga' => ['nullable', 'string', 'max:30'],
            'prices.*.margin_persen' => ['nullable', 'numeric', 'min:0'],
            'prices.*.harga_jual' => ['required', 'numeric', 'min:0'],

            'discounts' => ['nullable', 'array'],
            'discounts.*.customer_group_id' => ['nullable', 'exists:customer_groups,id'],
            'discounts.*.pot_1' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discounts.*.pot_2' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discounts.*.pot_3' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discounts.*.pot_4' => ['nullable', 'numeric', 'min:0', 'max:100'],

            'assembly_components' => ['nullable', 'array'],
            'assembly_components.*.component_item_id' => ['required', 'exists:items,id'],
            'assembly_components.*.unit_id' => ['nullable', 'exists:units,id'],
            'assembly_components.*.qty' => ['required', 'numeric', 'gt:0'],
            'assembly_components.*.keterangan' => ['nullable', 'string', 'max:255'],

            'serials' => ['nullable', 'array'],
            'serials.*.serial_number' => ['required', 'string', 'max:120'],
            'serials.*.warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'serials.*.status' => ['nullable', Rule::in(['available', 'sold', 'returned'])],
            'serials.*.notes' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function extractItemAttributes(array $data): array
    {
        return [
            'kode' => $data['kode'],
            'barcode' => $data['barcode'] ?? null,
            'nama' => $data['nama'],
            'tipe' => $data['tipe'],
            'item_type_id' => $data['item_type_id'] ?? null,
            'brand_id' => $data['brand_id'] ?? null,
            'warehouse_id' => $data['warehouse_id'] ?? null,
            'supplier_id' => $data['supplier_id'] ?? null,
            'base_unit_id' => $data['base_unit_id'] ?? null,
            'mata_uang' => ($data['mata_uang'] ?? null) ?: 'IDR',
            'rak' => $data['rak'] ?? null,
            'keterangan' => $data['keterangan'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'is_serial' => (bool) ($data['is_serial'] ?? false),
            'no_point' => (bool) ($data['no_point'] ?? false),
            'poin_tukar' => (float) ($data['poin_tukar'] ?? 0),
            'stok_minimum' => (float) ($data['stok_minimum'] ?? 0),
            'stok_maksimum' => (float) ($data['stok_maksimum'] ?? 0),
            'stok_awal' => (float) ($data['stok_awal'] ?? 0),
            'harga_pokok' => (float) ($data['harga_pokok'] ?? 0),
            'komisi_sales' => (float) ($data['komisi_sales'] ?? 0),
            'price_mode' => $data['price_mode'] ?? 'single',
            'margin_persen' => (float) ($data['margin_persen'] ?? 0),
            'harga_jual_default' => (float) ($data['harga_jual_default'] ?? 0),
            'tiered_discount' => $data['tiered_discount'] ?? null,
            'acc_hpp' => ($data['acc_hpp'] ?? null) ?: null,
            'acc_pendapatan_jual' => ($data['acc_pendapatan_jual'] ?? null) ?: null,
            'acc_pendapatan_jasa' => ($data['acc_pendapatan_jasa'] ?? null) ?: null,
            'acc_persediaan' => ($data['acc_persediaan'] ?? null) ?: null,
            'acc_biaya_non_inv' => ($data['acc_biaya_non_inv'] ?? null) ?: null,
            'acc_retur_jual' => ($data['acc_retur_jual'] ?? null) ?: null,
            'tax_option' => $data['tax_option'] ?? null,
            'tax_ref_code' => $data['tax_ref_code'] ?? null,
        ];
    }

    private function syncRelations(Item $item, array $data): void
    {
        // Multi-satuan konversi
        $item->unitConversions()->delete();
        $seenUnits = [];
        foreach ($data['unit_conversions'] ?? [] as $uc) {
            $unitId = (int) $uc['unit_id'];
            if (in_array($unitId, $seenUnits, true)) {
                continue;
            }
            $seenUnits[] = $unitId;

            $item->unitConversions()->create([
                'unit_id' => $unitId,
                'konversi' => (float) $uc['konversi'],
                'barcode' => $uc['barcode'] ?? null,
                'harga_pokok' => (float) ($uc['harga_pokok'] ?? 0),
                'komisi_sales' => (float) ($uc['komisi_sales'] ?? 0),
                'berat' => (float) ($uc['berat'] ?? 0),
                'is_default_beli' => (bool) ($uc['is_default_beli'] ?? false),
                'is_default_jual' => (bool) ($uc['is_default_jual'] ?? false),
            ]);
        }

        // Multi-harga jual
        $item->prices()->delete();
        foreach ($data['prices'] ?? [] as $price) {
            $item->prices()->create([
                'unit_id' => $price['unit_id'] ?? null,
                'mode' => $price['mode'],
                'min_qty' => (float) ($price['min_qty'] ?? 0),
                'max_qty' => (float) ($price['max_qty'] ?? 0),
                'customer_group_id' => $price['customer_group_id'] ?? null,
                'level_harga' => $price['level_harga'] ?? null,
                'margin_persen' => (float) ($price['margin_persen'] ?? 0),
                'harga_jual' => (float) $price['harga_jual'],
            ]);
        }

        // Potongan Harga Jual (Diskon Bertingkat)
        $item->discounts()->delete();
        foreach ($data['discounts'] ?? [] as $disc) {
            $item->discounts()->create([
                'customer_group_id' => $disc['customer_group_id'] ?? null,
                'pot_1' => (float) ($disc['pot_1'] ?? 0),
                'pot_2' => (float) ($disc['pot_2'] ?? 0),
                'pot_3' => (float) ($disc['pot_3'] ?? 0),
                'pot_4' => (float) ($disc['pot_4'] ?? 0),
            ]);
        }

        // Komponen Rakitan
        $item->assemblyComponents()->delete();
        if ($item->tipe === 'rakitan') {
            foreach ($data['assembly_components'] ?? [] as $comp) {
                $item->assemblyComponents()->create([
                    'component_item_id' => (int) $comp['component_item_id'],
                    'unit_id' => $comp['unit_id'] ?? null,
                    'qty' => (float) $comp['qty'],
                    'keterangan' => $comp['keterangan'] ?? null,
                ]);
            }
        }

        // Multi Serial
        $item->serials()->delete();
        if ($item->is_serial) {
            $seenSerials = [];
            foreach ($data['serials'] ?? [] as $sn) {
                $number = trim((string) $sn['serial_number']);
                if ($number === '' || in_array($number, $seenSerials, true)) {
                    continue;
                }
                $seenSerials[] = $number;

                $item->serials()->create([
                    'serial_number' => $number,
                    'warehouse_id' => $sn['warehouse_id'] ?? $item->warehouse_id,
                    'status' => $sn['status'] ?? 'available',
                    'notes' => $sn['notes'] ?? null,
                ]);
            }
        }
    }
}
