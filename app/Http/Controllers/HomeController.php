<?php

namespace App\Http\Controllers;

use App\Services\DatabaseConnectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    private const MODULE_CATALOG = [
        'daftar-item' => ['title' => 'Daftar Item', 'module' => 'Master Data', 'permission' => 'master.item', 'phase' => 'Fase 2C'],
        'item-baru' => ['title' => 'Item Baru', 'module' => 'Master Data', 'permission' => 'master.item', 'phase' => 'Fase 2C'],
        'kartu-stok' => ['title' => 'Kartu Stok Barang', 'module' => 'Master Data', 'permission' => 'master.kartu_stok', 'phase' => 'Fase 2D'],
        'barcode' => ['title' => 'Cetak Barcode', 'module' => 'Master Data', 'permission' => 'master.barcode', 'phase' => 'Fase 2D'],
        'datasheet' => ['title' => 'Datasheet Harga Jual', 'module' => 'Master Data', 'permission' => 'master.datasheet', 'phase' => 'Fase 2D'],
        'diskon' => ['title' => 'Daftar Diskon Potongan', 'module' => 'Master Data', 'permission' => 'master.diskon', 'phase' => 'Fase 2D'],
        'supplier' => ['title' => 'Daftar Supplier', 'module' => 'Master Data', 'permission' => 'master.supplier', 'phase' => 'Fase 2B'],
        'pelanggan' => ['title' => 'Daftar Pelanggan', 'module' => 'Master Data', 'permission' => 'master.pelanggan', 'phase' => 'Fase 2B'],
        'sales' => ['title' => 'Daftar Sales', 'module' => 'Master Data', 'permission' => 'master.sales', 'phase' => 'Fase 2B'],
        'grup-pelanggan' => ['title' => 'Grup Pelanggan', 'module' => 'Master Data', 'permission' => 'master.grup_pelanggan', 'phase' => 'Fase 2B'],
        'point' => ['title' => 'Point Pelanggan', 'module' => 'Master Data', 'permission' => 'master.point_pelanggan', 'phase' => 'Fase 2B'],
        'wilayah' => ['title' => 'Daftar Wilayah', 'module' => 'Master Data', 'permission' => 'master.pendukung', 'phase' => 'Fase 2A'],
        'satuan' => ['title' => 'Satuan Item', 'module' => 'Master Data', 'permission' => 'master.pendukung', 'phase' => 'Fase 2A'],
        'jenis' => ['title' => 'Jenis Item', 'module' => 'Master Data', 'permission' => 'master.pendukung', 'phase' => 'Fase 2A'],
        'bank' => ['title' => 'Bank', 'module' => 'Master Data', 'permission' => 'master.pendukung', 'phase' => 'Fase 2A'],
        'gudang' => ['title' => 'Dept / Gudang', 'module' => 'Master Data', 'permission' => 'master.pendukung', 'phase' => 'Fase 2A'],
        'merek' => ['title' => 'Merek', 'module' => 'Master Data', 'permission' => 'master.pendukung', 'phase' => 'Fase 2A'],
        'emoney' => ['title' => 'E-Money', 'module' => 'Master Data', 'permission' => 'master.pendukung', 'phase' => 'Fase 2A'],
        'po' => ['title' => 'Pesanan Pembelian (PO)', 'module' => 'Pembelian', 'permission' => 'pembelian.po', 'phase' => 'Fase 4A'],
        'beli' => ['title' => 'Daftar Pembelian', 'module' => 'Pembelian', 'permission' => 'pembelian.transaksi', 'phase' => 'Fase 4A'],
        'retur-beli' => ['title' => 'Retur Pembelian', 'module' => 'Pembelian', 'permission' => 'pembelian.retur', 'phase' => 'Fase 4B'],
        'bayar-hutang' => ['title' => 'Pembayaran Hutang', 'module' => 'Pembelian', 'permission' => 'pembelian.bayar_hutang', 'phase' => 'Fase 4B'],
        'so' => ['title' => 'Pesanan Jual / Penawaran', 'module' => 'Penjualan', 'permission' => 'penjualan.so', 'phase' => 'Fase 5A'],
        'jual' => ['title' => 'Daftar Penjualan', 'module' => 'Penjualan', 'permission' => 'penjualan.transaksi', 'phase' => 'Fase 5A'],
        'kasir' => ['title' => 'Kasir (Point of Sale)', 'module' => 'Penjualan', 'permission' => 'penjualan.kasir', 'phase' => 'Fase 5B'],
        'retur-jual' => ['title' => 'Retur Penjualan', 'module' => 'Penjualan', 'permission' => 'penjualan.retur', 'phase' => 'Fase 5C'],
        'bayar-piutang' => ['title' => 'Pembayaran Piutang', 'module' => 'Penjualan', 'permission' => 'penjualan.bayar_piutang', 'phase' => 'Fase 5C'],
        'opname' => ['title' => 'Opname Stok', 'module' => 'Persediaan', 'permission' => 'persediaan.opname', 'phase' => 'Fase 3B'],
        'item-masuk' => ['title' => 'Item Masuk', 'module' => 'Persediaan', 'permission' => 'persediaan.item_masuk', 'phase' => 'Fase 3B'],
        'item-keluar' => ['title' => 'Item Keluar', 'module' => 'Persediaan', 'permission' => 'persediaan.item_keluar', 'phase' => 'Fase 3B'],
        'transfer' => ['title' => 'Transfer Gudang', 'module' => 'Persediaan', 'permission' => 'persediaan.transfer', 'phase' => 'Fase 3B'],
        'perkiraan' => ['title' => 'Daftar Rekening Perkiraan', 'module' => 'Akuntansi', 'permission' => 'akuntansi.perkiraan', 'phase' => 'Fase 3A'],
        'jurnal' => ['title' => 'Daftar Jurnal', 'module' => 'Akuntansi', 'permission' => 'akuntansi.jurnal', 'phase' => 'Fase 6'],
        'buku-besar' => ['title' => 'Buku Besar', 'module' => 'Akuntansi', 'permission' => 'laporan.keuangan', 'phase' => 'Fase 7C'],
        'proses-bulanan' => ['title' => 'Proses Bulanan', 'module' => 'Proses Data', 'permission' => 'proses.bulanan', 'phase' => 'Fase 6'],
        'proses-tahunan' => ['title' => 'Proses Tahunan', 'module' => 'Proses Data', 'permission' => 'proses.tahunan', 'phase' => 'Fase 6'],
        'pusat-laporan' => ['title' => 'Pusat Laporan', 'module' => 'Laporan', 'permission' => 'laporan.operasional', 'phase' => 'Fase 7A-7C'],
        'pengaturan-umum' => ['title' => 'Pengaturan Umum', 'module' => 'Pengaturan', 'permission' => 'pengaturan.umum', 'phase' => 'Fase 8A'],
        'user' => ['title' => 'Daftar User & Akses', 'module' => 'Pengaturan', 'permission' => 'pengaturan.user', 'phase' => 'Fase 8A'],
    ];

    public function __construct(private readonly DatabaseConnectionService $dbService)
    {
    }

    public function index(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has(DatabaseConnectionService::SESSION_KEY)) {
            return redirect()->route('db.index');
        }

        return Inertia::render('MenuUtama', [
            'activeConnection' => $this->dbService->activeProfile($request),
            'trialInfo' => [
                'opened_count' => 5,
                'max_trial' => 99,
                'is_activated' => false,
            ],
        ]);
    }

    public function modulePlaceholder(Request $request, string $slug): Response
    {
        $meta = self::MODULE_CATALOG[$slug] ?? [
            'title' => ucwords(str_replace('-', ' ', $slug)),
            'module' => 'Modul',
            'permission' => null,
            'phase' => 'Fase Berikutnya',
        ];

        $user = $request->user();
        $hasAccess = $meta['permission'] ? (bool) $user?->hasPermission($meta['permission'], 'view') : true;

        return Inertia::render('ModulePlaceholder', [
            'slug' => $slug,
            'moduleMeta' => $meta,
            'hasAccess' => $hasAccess,
        ]);
    }
}
