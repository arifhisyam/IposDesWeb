<?php

namespace App\Http\Controllers\Persediaan;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Brand;
use App\Models\InventoryDocument;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\JournalPostingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryDocumentController extends Controller
{
    private const META = [
        'MASUK' => [
            'title' => 'Daftar Item Masuk', 'form' => 'Item Masuk', 'warehouse_label' => 'Masuk ke',
            'base' => '/persediaan/item-masuk', 'perm' => 'persediaan.item_masuk',
        ],
        'KELUAR' => [
            'title' => 'Daftar Item Keluar', 'form' => 'Item Keluar', 'warehouse_label' => 'Keluar dari',
            'base' => '/persediaan/item-keluar', 'perm' => 'persediaan.item_keluar',
        ],
        'TRANSFER' => [
            'title' => 'Daftar Item Transfer', 'form' => 'Transfer Item', 'warehouse_label' => 'Keluar dari',
            'base' => '/persediaan/transfer', 'perm' => 'persediaan.transfer',
        ],
        'OPNAME' => [
            'title' => 'Daftar Opname Item', 'form' => 'Opname Item', 'warehouse_label' => 'Gudang',
            'base' => '/persediaan/opname', 'perm' => 'persediaan.opname',
        ],
        'SALDO_AWAL' => [
            'title' => 'Saldo Awal Item', 'form' => 'Saldo Awal Item', 'warehouse_label' => 'Gudang Default',
            'base' => '/persediaan/saldo-awal', 'perm' => 'persediaan.saldo_awal',
        ],
    ];

    /** Kunci Setting Perkiraan untuk akun lawan bawaan per tipe dokumen. */
    private const DEFAULT_LINK = ['MASUK' => 'item_masuk', 'KELUAR' => 'item_keluar'];

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly JournalPostingService $journal,
    ) {}

    private function meta(string $tipe): array
    {
        return self::META[$tipe] ?? abort(404);
    }

    /** Form Tambah/Edit untuk seluruh tipe dokumen persediaan. */
    private function formMeta(string $tipe): array
    {
        return $this->meta($tipe);
    }

    // ------------------------------------------------------------------ daftar

    public function index(Request $request, string $tipe): Response|RedirectResponse
    {
        $meta = $this->meta($tipe);

        // Saldo awal item hanya satu dokumen: langsung buka form-nya.
        if ($tipe === 'SALDO_AWAL') {
            $id = InventoryDocument::query()->where('tipe', 'SALDO_AWAL')->value('id');

            return redirect($id ? "{$meta['base']}/{$id}/edit" : "{$meta['base']}/baru");
        }
        $user = $request->user();

        $defaultWarehouse = Warehouse::query()->where('kode', $user?->location_code)->value('id');
        $gudang = $request->has('gudang') ? $request->query('gudang') : $defaultWarehouse;
        $hari = $request->has('hari') ? (int) $request->query('hari') : 7;
        $urut = in_array($request->query('urut'), ['tanggal', 'no_transaksi'], true) ? $request->query('urut') : 'tanggal';
        $arah = $request->query('arah') === 'asc' ? 'asc' : 'desc';
        $keyword = trim((string) $request->query('q'));

        $query = InventoryDocument::query()
            ->where('tipe', $tipe)
            ->with(['warehouse:id,kode', 'warehouseTo:id,kode', 'creator:id,username', 'updater:id,username']);

        if ($keyword !== '') {
            $query->where(function ($w) use ($keyword) {
                $w->where('no_transaksi', 'like', "%{$keyword}%")
                    ->orWhere('keterangan', 'like', "%{$keyword}%")
                    ->orWhereHas('lines.item', fn ($i) => $i->where('kode', 'like', "%{$keyword}%")->orWhere('nama', 'like', "%{$keyword}%"));
            });
        }

        if ($gudang !== null && $gudang !== '') {
            if ($tipe === 'TRANSFER') {
                $query->where(fn ($w) => $w->where('warehouse_id', $gudang)->orWhere('warehouse_to_id', $gudang));
            } else {
                $query->where('warehouse_id', $gudang);
            }
        }

        if ($hari > 0) {
            $query->whereDate('tanggal', '>=', now()->subDays($hari)->toDateString());
        }

        $rows = $query->orderBy($urut, $arah)->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (InventoryDocument $d) => [
                'id' => $d->id,
                'no_transaksi' => $d->no_transaksi,
                'tanggal' => $d->tanggal?->format('d/m/Y'),
                'dari' => $d->warehouse?->kode,
                'tujuan' => $d->warehouseTo?->kode,
                'keterangan' => $d->keterangan,
                'user_buat' => $d->creator?->username,
                'user_ubah' => $d->updater?->username,
            ]);

        return Inertia::render('Persediaan/Daftar', [
            'tipe' => $tipe,
            'title' => $meta['title'],
            'base' => $meta['base'],
            'rows' => $rows,
            'filters' => [
                'q' => $keyword,
                'gudang' => $gudang === null ? '' : (string) $gudang,
                'hari' => $hari,
                'urut' => $urut,
                'arah' => $arah,
            ],
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('kode')->get(['id', 'kode', 'fungsi']),
            'can' => [
                'create' => (bool) $user?->hasPermission($meta['perm'], 'create'),
                'edit' => (bool) $user?->hasPermission($meta['perm'], 'edit'),
                'delete' => (bool) $user?->hasPermission($meta['perm'], 'delete'),
            ],
        ]);
    }

    // ------------------------------------------------------------------ form

    public function create(Request $request, string $tipe): Response
    {
        $this->formMeta($tipe);

        return $this->renderForm($request, $tipe, null);
    }

    public function edit(Request $request, InventoryDocument $document, string $tipe): Response
    {
        $this->formMeta($tipe);
        abort_unless($document->tipe === $tipe, 404);

        return $this->renderForm($request, $tipe, $document);
    }

    public function store(Request $request, string $tipe): RedirectResponse
    {
        $meta = $this->formMeta($tipe);
        $doc = $this->inventory->save($tipe, $this->validated($request, $tipe), $request->user());

        // Opname model "Scan opname dan simpan" (iPos): setelah simpan kembali ke layar scan.
        $to = $request->boolean('scan') ? "{$meta['base']}/baru" : "{$meta['base']}/{$doc->id}/edit";

        return redirect($to)->with('success', "Transaksi {$doc->no_transaksi} berhasil disimpan.");
    }

    public function update(Request $request, InventoryDocument $document, string $tipe): RedirectResponse
    {
        $meta = $this->formMeta($tipe);
        abort_unless($document->tipe === $tipe, 404);

        $doc = $this->inventory->save($tipe, $this->validated($request, $tipe), $request->user(), $document);

        return redirect("{$meta['base']}/{$doc->id}/edit")
            ->with('success', "Transaksi {$doc->no_transaksi} berhasil diperbarui.");
    }

    public function destroy(Request $request, InventoryDocument $document, string $tipe): RedirectResponse
    {
        $meta = $this->formMeta($tipe);
        abort_unless($document->tipe === $tipe, 404);

        $no = $document->no_transaksi;
        $this->inventory->delete($document);

        // Dihapus dari form -> kembali ke form kosong; dihapus dari daftar -> kembali ke daftar.
        $target = $request->input('from') === 'form' ? "{$meta['base']}/baru" : $meta['base'];

        return redirect($target)->with('success', "Transaksi {$no} berhasil dihapus.");
    }

    public function print(Request $request, InventoryDocument $document, string $tipe): Response
    {
        $meta = $this->formMeta($tipe);
        abort_unless($document->tipe === $tipe, 404);

        $document->load(['lines.item:id,kode,nama', 'lines.unit:id,kode', 'lines.serials', 'warehouse:id,kode', 'creator:id,username']);

        return Inertia::render('Persediaan/Cetak', [
            'title' => $meta['form'],
            'warehouseLabel' => $meta['warehouse_label'],
            'document' => [
                'no_transaksi' => $document->no_transaksi,
                'tanggal' => $document->tanggal?->format('d/m/Y H:i'),
                'gudang' => $document->warehouse?->kode,
                'keterangan' => $document->keterangan,
                'akun' => $document->akun_kode ? $document->akun_kode.' - '.(Account::query()->where('kode', $document->akun_kode)->value('nama') ?? '') : null,
                'user' => $document->creator?->username,
                'lines' => $document->lines->map(fn ($l) => [
                    'kode' => $l->item?->kode,
                    'nama' => $l->item?->nama,
                    'qty' => (float) $l->qty,
                    'satuan' => $l->unit?->kode,
                    'harga' => (float) $l->harga,
                    'total' => (float) $l->total,
                    'serials' => $l->serials->pluck('serial_number')->values(),
                ])->values(),
            ],
        ]);
    }

    // ------------------------------------------------------------------ util

    private function renderForm(Request $request, string $tipe, ?InventoryDocument $document): Response
    {
        $meta = $this->meta($tipe);
        $user = $request->user();
        $kantor = $user?->location_code ?: 'UTM';

        $payload = null;
        if ($document) {
            $document->load(['lines.item:id,kode,nama,is_serial,base_unit_id,harga_pokok', 'lines.item.baseUnit:id,kode', 'lines.serials']);
            $payload = [
                'id' => $document->id,
                'no_transaksi' => $document->no_transaksi,
                'tanggal' => $document->tanggal?->format('Y-m-d\TH:i'),
                'warehouse_id' => $document->warehouse_id,
                'warehouse_to_id' => $document->warehouse_to_id,
                'akun_kode' => $document->akun_kode,
                'keterangan' => $document->keterangan,
                'lines' => $document->lines->map(fn ($l) => [
                    'item_id' => $l->item_id,
                    'kode' => $l->item?->kode,
                    'nama' => $l->item?->nama,
                    'is_serial' => (bool) $l->item?->is_serial,
                    'warehouse_id' => $l->warehouse_id,
                    'unit_id' => $l->unit_id,
                    'satuan' => $l->item?->baseUnit?->kode,
                    'qty' => (float) $l->qty,
                    'harga' => (float) $l->harga,
                    'buku' => $l->buku !== null ? (float) $l->buku : null,
                    'fisik' => $l->fisik !== null ? (float) $l->fisik : null,
                    'selisih' => $l->selisih !== null ? (float) $l->selisih : null,
                    'keterangan' => $l->keterangan,
                    'serials' => $l->serials->pluck('serial_number')->values(),
                ])->values(),
            ];
        }

        $defaultAccount = isset(self::DEFAULT_LINK[$tipe]) ? $this->journal->account(self::DEFAULT_LINK[$tipe]) : null;

        return Inertia::render($tipe === 'OPNAME' ? 'Persediaan/OpnameForm' : 'Persediaan/ItemForm', [
            'tipe' => $tipe,
            'modelOpname' => app(\App\Services\AppSettingService::class)->get('model_opname', 'scan_simpan'),
            'title' => $meta['form'],
            'warehouseLabel' => $meta['warehouse_label'],
            'base' => $meta['base'],
            'document' => $payload,
            'nextNumber' => $document ? null : $this->inventory->previewNumber($tipe, $kantor),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('kode')->get(['id', 'kode', 'fungsi']),
            'brands' => Brand::query()->orderBy('nama')->get(['id', 'kode', 'nama']),
            'accounts' => Account::options(),
            'defaultAccount' => $defaultAccount,
            'opnameAccounts' => $tipe === 'OPNAME' ? [
                'lebih' => $this->journal->account('selisih_opname_lebih'),
                'kurang' => $this->journal->account('selisih_opname_kurang'),
            ] : null,
            'defaultWarehouseId' => Warehouse::query()->where('kode', $kantor)->value('id'),
            'currentUser' => ['name' => $user?->name, 'dept' => $kantor],
            'can' => [
                'create' => (bool) $user?->hasPermission($meta['perm'], 'create'),
                'edit' => (bool) $user?->hasPermission($meta['perm'], 'edit'),
                'delete' => (bool) $user?->hasPermission($meta['perm'], 'delete'),
                'print' => (bool) $user?->hasPermission($meta['perm'], 'print'),
            ],
        ]);
    }

    private function validated(Request $request, string $tipe): array
    {
        $rules = [
            'tanggal' => ['required', 'date'],
            'warehouse_id' => [$tipe === 'SALDO_AWAL' ? 'nullable' : 'required', 'integer', 'exists:warehouses,id'],
            'warehouse_to_id' => [$tipe === 'TRANSFER' ? 'required' : 'nullable', 'integer', 'exists:warehouses,id'],
            'akun_kode' => ['nullable', 'string', 'max:30'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'lines.*.warehouse_id' => [$tipe === 'SALDO_AWAL' ? 'required' : 'nullable', 'integer', 'exists:warehouses,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.harga' => ['nullable', 'numeric', 'min:0'],
            'lines.*.keterangan' => ['nullable', 'string', 'max:255'],
            'lines.*.serials' => ['nullable', 'array'],
            'lines.*.serials.*' => ['nullable', 'string', 'max:120'],
        ];
        if ($tipe === 'OPNAME') {
            $rules['lines.*.fisik'] = ['required', 'numeric', 'min:0'];
        } else {
            $rules['lines.*.qty'] = ['required', 'numeric', 'gt:0'];
        }

        return $request->validate($rules, [
            'lines.required' => 'Detail item tidak boleh kosong.',
            'lines.min' => 'Detail item tidak boleh kosong.',
            'lines.*.warehouse_id.required' => 'Gudang tiap baris saldo awal wajib diisi.',
            'lines.*.fisik.required' => 'Stok fisik wajib diisi.',
            'warehouse_to_id.required' => 'Gudang tujuan wajib dipilih.',
        ]);
    }
}
