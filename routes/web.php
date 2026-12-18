<?php

use App\Http\Controllers\Akuntansi\AccountController;
use App\Http\Controllers\Akuntansi\AccountSettingController;
use App\Http\Controllers\Akuntansi\CashTransactionController;
use App\Http\Controllers\Akuntansi\ManualJournalController;
use App\Http\Controllers\Akuntansi\PeriodClosingController;
use App\Http\Controllers\Akuntansi\OpeningBalanceController;
use App\Http\Controllers\Akuntansi\OpeningReceivableController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DatabaseConnectionController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Laporan\ReportController;
use App\Http\Controllers\Master\ItemController;
use App\Http\Controllers\Master\ItemToolsController;
use App\Http\Controllers\Master\RelationMasterController;
use App\Http\Controllers\Master\SupportingMasterController;
use App\Http\Controllers\Pengaturan\AccessGroupController;
use App\Http\Controllers\Pengaturan\CompanyController;
use App\Http\Controllers\Pengaturan\DataPurgeController;
use App\Http\Controllers\Pengaturan\BackupController;
use App\Http\Controllers\Pengaturan\DatabaseMaintenanceController;
use App\Http\Controllers\Pengaturan\ExportController;
use App\Http\Controllers\Pengaturan\GeneralSettingController;
use App\Http\Controllers\Pengaturan\HardwareController;
use App\Http\Controllers\Pengaturan\ImportController;
use App\Http\Controllers\Pengaturan\MasterNumberSettingController;
use App\Http\Controllers\Pengaturan\NumberFormatController;
use App\Http\Controllers\Pengaturan\UserController;
use App\Http\Controllers\Persediaan\InventoryDocumentController;
use App\Http\Controllers\Persediaan\InventoryLookupController;
use App\Http\Controllers\Persediaan\InventoryReportController;
use App\Http\Controllers\Pembelian\DebtPaymentController;
use App\Http\Controllers\Pembelian\LookupController;
use App\Http\Controllers\Pembelian\OpeningDebtController;
use App\Http\Controllers\Pembelian\PriceHistoryController;
use App\Http\Controllers\Pembelian\PurchaseController;
use App\Http\Controllers\Pembelian\PurchaseOrderController;
use App\Http\Controllers\Pembelian\PurchaseReturnController;
use App\Http\Controllers\Penjualan\PosController;
use App\Http\Controllers\Penjualan\ReceivablePaymentController;
use App\Http\Controllers\Penjualan\SaleController;
use App\Http\Controllers\Penjualan\SaleReturnController;
use App\Http\Controllers\Penjualan\SalesExtraController;
use App\Http\Controllers\Penjualan\SalesLookupController;
use App\Http\Controllers\Penjualan\SalesOrderController;
use Illuminate\Support\Facades\Route;

// Koneksi Database (dapat diakses sebelum maupun sesudah login)
Route::prefix('database-connection')->name('db.')->group(function () {
    Route::get('/', [DatabaseConnectionController::class, 'index'])->name('index');
    Route::post('/test', [DatabaseConnectionController::class, 'test'])->name('test');
    Route::post('/scan', [DatabaseConnectionController::class, 'scan'])->name('scan');
    Route::post('/create-db', [DatabaseConnectionController::class, 'createDatabase'])->name('create-db');
    Route::post('/', [DatabaseConnectionController::class, 'store'])->name('store');
    Route::post('/select', [DatabaseConnectionController::class, 'select'])->name('select');
});

// Guest Authentication Routes (wajib sudah memilih database)
Route::middleware(['db.selected', 'guest'])->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

// Hapus database (Fase 8B): hanya user berizin, dikonfirmasi dengan mengetik nama database
Route::delete('/database-connection/{profile}', [DatabaseConnectionController::class, 'destroy'])
    ->middleware(['db.selected', 'auth', 'active', 'permission:pengaturan.database,delete'])->name('db.destroy');

// Authenticated Application Shell (wajib sudah memilih database)
Route::middleware(['db.selected', 'auth', 'active'])->group(function () {
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/modul/{slug}', [HomeController::class, 'modulePlaceholder'])->name('module.placeholder');

    // Fase 2A: Master Data Pendukung
    Route::prefix('master')->name('master.')->group(function () {
        Route::middleware('permission:master.pendukung,view')->group(function () {
            Route::get('/satuan', [SupportingMasterController::class, 'units'])->name('satuan.index');
            Route::get('/jenis', [SupportingMasterController::class, 'itemTypes'])->name('jenis.index');
            Route::get('/merek', [SupportingMasterController::class, 'brands'])->name('merek.index');
            Route::get('/gudang', [SupportingMasterController::class, 'warehouses'])->name('gudang.index');
            Route::get('/bank', [SupportingMasterController::class, 'banks'])->name('bank.index');
            Route::get('/emoney', [SupportingMasterController::class, 'eMoneys'])->name('emoney.index');
            Route::get('/wilayah', [SupportingMasterController::class, 'regions'])->name('wilayah.index');
            Route::get('/sandi', [SupportingMasterController::class, 'ciphers'])->name('sandi.index');
        });

        Route::middleware('permission:master.pendukung,create')->group(function () {
            Route::post('/satuan', [SupportingMasterController::class, 'storeUnit'])->name('satuan.store');
            Route::post('/jenis', [SupportingMasterController::class, 'storeItemType'])->name('jenis.store');
            Route::post('/merek', [SupportingMasterController::class, 'storeBrand'])->name('merek.store');
            Route::post('/gudang', [SupportingMasterController::class, 'storeWarehouse'])->name('gudang.store');
            Route::post('/bank', [SupportingMasterController::class, 'storeBank'])->name('bank.store');
            Route::post('/emoney', [SupportingMasterController::class, 'storeEMoney'])->name('emoney.store');
            Route::post('/wilayah', [SupportingMasterController::class, 'storeRegion'])->name('wilayah.store');
        });

        Route::middleware('permission:master.pendukung,edit')->group(function () {
            Route::put('/satuan/{unit}', [SupportingMasterController::class, 'updateUnit'])->name('satuan.update');
            Route::put('/jenis/{itemType}', [SupportingMasterController::class, 'updateItemType'])->name('jenis.update');
            Route::put('/merek/{brand}', [SupportingMasterController::class, 'updateBrand'])->name('merek.update');
            Route::put('/gudang/{warehouse}', [SupportingMasterController::class, 'updateWarehouse'])->name('gudang.update');
            Route::put('/bank/{bank}', [SupportingMasterController::class, 'updateBank'])->name('bank.update');
            Route::put('/emoney/{eMoney}', [SupportingMasterController::class, 'updateEMoney'])->name('emoney.update');
            Route::put('/wilayah/{region}', [SupportingMasterController::class, 'updateRegion'])->name('wilayah.update');
            Route::put('/sandi', [SupportingMasterController::class, 'updateCiphers'])->name('sandi.update');
        });

        Route::middleware('permission:master.pendukung,delete')->group(function () {
            Route::delete('/satuan/{unit}', [SupportingMasterController::class, 'destroyUnit'])->name('satuan.destroy');
            Route::delete('/jenis/{itemType}', [SupportingMasterController::class, 'destroyItemType'])->name('jenis.destroy');
            Route::delete('/merek/{brand}', [SupportingMasterController::class, 'destroyBrand'])->name('merek.destroy');
            Route::delete('/gudang/{warehouse}', [SupportingMasterController::class, 'destroyWarehouse'])->name('gudang.destroy');
            Route::delete('/bank/{bank}', [SupportingMasterController::class, 'destroyBank'])->name('bank.destroy');
            Route::delete('/emoney/{eMoney}', [SupportingMasterController::class, 'destroyEMoney'])->name('emoney.destroy');
            Route::delete('/wilayah/{region}', [SupportingMasterController::class, 'destroyRegion'])->name('wilayah.destroy');
        });

        // Fase 2B: Master Relasi
        Route::get('/grup-pelanggan', [RelationMasterController::class, 'customerGroups'])
            ->middleware('permission:master.grup_pelanggan,view')->name('grup-pelanggan.index');
        Route::post('/grup-pelanggan', [RelationMasterController::class, 'storeCustomerGroup'])
            ->middleware('permission:master.grup_pelanggan,create')->name('grup-pelanggan.store');
        Route::put('/grup-pelanggan/{customerGroup}', [RelationMasterController::class, 'updateCustomerGroup'])
            ->middleware('permission:master.grup_pelanggan,edit')->name('grup-pelanggan.update');
        Route::delete('/grup-pelanggan/{customerGroup}', [RelationMasterController::class, 'destroyCustomerGroup'])
            ->middleware('permission:master.grup_pelanggan,delete')->name('grup-pelanggan.destroy');

        Route::get('/supplier', [RelationMasterController::class, 'suppliers'])
            ->middleware('permission:master.supplier,view')->name('supplier.index');
        Route::post('/supplier', [RelationMasterController::class, 'storeSupplier'])
            ->middleware('permission:master.supplier,create')->name('supplier.store');
        Route::put('/supplier/{supplier}', [RelationMasterController::class, 'updateSupplier'])
            ->middleware('permission:master.supplier,edit')->name('supplier.update');
        Route::delete('/supplier/{supplier}', [RelationMasterController::class, 'destroySupplier'])
            ->middleware('permission:master.supplier,delete')->name('supplier.destroy');

        Route::get('/pelanggan', [RelationMasterController::class, 'customers'])
            ->middleware('permission:master.pelanggan,view')->name('pelanggan.index');
        Route::post('/pelanggan', [RelationMasterController::class, 'storeCustomer'])
            ->middleware('permission:master.pelanggan,create')->name('pelanggan.store');
        Route::put('/pelanggan/{customer}', [RelationMasterController::class, 'updateCustomer'])
            ->middleware('permission:master.pelanggan,edit')->name('pelanggan.update');
        Route::delete('/pelanggan/{customer}', [RelationMasterController::class, 'destroyCustomer'])
            ->middleware('permission:master.pelanggan,delete')->name('pelanggan.destroy');

        Route::get('/sales', [RelationMasterController::class, 'salespeople'])
            ->middleware('permission:master.sales,view')->name('sales.index');
        Route::post('/sales', [RelationMasterController::class, 'storeSalesperson'])
            ->middleware('permission:master.sales,create')->name('sales.store');
        Route::put('/sales/{salesperson}', [RelationMasterController::class, 'updateSalesperson'])
            ->middleware('permission:master.sales,edit')->name('sales.update');
        Route::delete('/sales/{salesperson}', [RelationMasterController::class, 'destroySalesperson'])
            ->middleware('permission:master.sales,delete')->name('sales.destroy');

        Route::get('/point-pelanggan', [RelationMasterController::class, 'pointSettings'])
            ->middleware('permission:master.point_pelanggan,view')->name('point-pelanggan.index');
        Route::post('/point-pelanggan/tutup', [RelationMasterController::class, 'closePoints'])
            ->middleware('permission:master.point_pelanggan,edit')->name('point-pelanggan.tutup');
        Route::put('/point-pelanggan', [RelationMasterController::class, 'updatePointSettings'])
            ->middleware('permission:master.point_pelanggan,edit')->name('point-pelanggan.update');

        // Fase 2C: Master Item Lengkap
        Route::get('/item', [ItemController::class, 'index'])
            ->middleware('permission:master.item,view')->name('item.index');
        Route::get('/item/baru', [ItemController::class, 'create'])
            ->middleware('permission:master.item,create')->name('item.create');
        Route::post('/item', [ItemController::class, 'store'])
            ->middleware('permission:master.item,create')->name('item.store');
        Route::get('/item/{item}/edit', [ItemController::class, 'edit'])
            ->middleware('permission:master.item,view')->name('item.edit');
        Route::put('/item/{item}', [ItemController::class, 'update'])
            ->middleware('permission:master.item,edit')->name('item.update');
        Route::post('/item/satuan-salah/hapus', [ItemController::class, 'hapusSatuanSalah'])
            ->middleware('permission:master.item,delete')->name('item.satuan-salah.hapus');
        Route::post('/item/{item}/duplicate', [ItemController::class, 'duplicate'])
            ->middleware('permission:master.item,create')->name('item.duplicate');
        Route::delete('/item/{item}', [ItemController::class, 'destroy'])
            ->middleware('permission:master.item,delete')->name('item.destroy');

        // Fase 2D: Kartu Stok, Barcode, Datasheet, Diskon Periode
        Route::get('/kartu-stok', [ItemToolsController::class, 'stockCard'])
            ->middleware('permission:master.kartu_stok,view')->name('kartu-stok.index');

        Route::get('/barcode', [ItemToolsController::class, 'barcode'])
            ->middleware('permission:master.barcode,view')->name('barcode.index');
        Route::post('/barcode/templates', [ItemToolsController::class, 'storeBarcodeTemplate'])
            ->middleware('permission:master.barcode,create')->name('barcode.templates.store');
        Route::delete('/barcode/templates/{barcodeTemplate}', [ItemToolsController::class, 'destroyBarcodeTemplate'])
            ->middleware('permission:master.barcode,delete')->name('barcode.templates.destroy');

        Route::get('/datasheet', [ItemToolsController::class, 'datasheet'])
            ->middleware('permission:master.datasheet,view')->name('datasheet.index');
        Route::put('/datasheet', [ItemToolsController::class, 'updateDatasheet'])
            ->middleware('permission:master.datasheet,edit')->name('datasheet.update');
        Route::get('/datasheet/export', [ItemToolsController::class, 'exportDatasheet'])
            ->middleware('permission:master.datasheet,view')->name('datasheet.export');

        Route::get('/diskon', [ItemToolsController::class, 'discounts'])
            ->middleware('permission:master.diskon,view')->name('diskon.index');
        Route::post('/diskon', [ItemToolsController::class, 'storeDiscount'])
            ->middleware('permission:master.diskon,create')->name('diskon.store');
        Route::put('/diskon/{periodDiscount}', [ItemToolsController::class, 'updateDiscount'])
            ->middleware('permission:master.diskon,edit')->name('diskon.update');
        Route::delete('/diskon/{periodDiscount}', [ItemToolsController::class, 'destroyDiscount'])
            ->middleware('permission:master.diskon,delete')->name('diskon.destroy');
    });

    // Fase 3A: Modul Pembelian
    Route::prefix('pembelian')->name('pembelian.')->group(function () {
        Route::prefix('lookup')->name('lookup.')->group(function () {
            Route::get('/item', [LookupController::class, 'item'])->name('item');
            Route::get('/po', [LookupController::class, 'poList'])->name('po');
            Route::get('/po/{po}', [LookupController::class, 'poDetail'])->name('po.detail');
            Route::get('/faktur', [LookupController::class, 'purchaseList'])->name('faktur');
            Route::get('/faktur/{purchase}', [LookupController::class, 'purchaseDetail'])->name('faktur.detail');
            Route::get('/serial', [LookupController::class, 'serials'])->name('serial');
            Route::get('/item/{item}/detail', [LookupController::class, 'itemDetail'])->name('item.detail');
            Route::put('/item/{item}/harga-jual', [LookupController::class, 'updateSellingPrice'])
                ->middleware('permission:pembelian.transaksi,edit')->name('item.harga-jual');
        });

        // Pesanan Pembelian
        Route::get('/po', [PurchaseOrderController::class, 'index'])->middleware('permission:pembelian.po,view')->name('po.index');
        Route::get('/po/baru', [PurchaseOrderController::class, 'create'])->middleware('permission:pembelian.po,create')->name('po.create');
        Route::post('/po', [PurchaseOrderController::class, 'store'])->middleware('permission:pembelian.po,create')->name('po.store');
        Route::get('/po/{po}/edit', [PurchaseOrderController::class, 'edit'])->middleware('permission:pembelian.po,view')->name('po.edit');
        Route::put('/po/{po}', [PurchaseOrderController::class, 'update'])->middleware('permission:pembelian.po,edit')->name('po.update');
        Route::delete('/po/{po}', [PurchaseOrderController::class, 'destroy'])->middleware('permission:pembelian.po,delete')->name('po.destroy');
        Route::get('/po/{po}/cetak', [PurchaseOrderController::class, 'print'])->middleware('permission:pembelian.po,print')->name('po.print');

        // Transaksi Pembelian
        Route::get('/beli', [PurchaseController::class, 'index'])->middleware('permission:pembelian.transaksi,view')->name('beli.index');
        Route::get('/beli/baru', [PurchaseController::class, 'create'])->middleware('permission:pembelian.transaksi,create')->name('beli.create');
        Route::post('/beli', [PurchaseController::class, 'store'])->middleware('permission:pembelian.transaksi,create')->name('beli.store');
        Route::get('/beli/{purchase}/edit', [PurchaseController::class, 'edit'])->middleware('permission:pembelian.transaksi,view')->name('beli.edit');
        Route::put('/beli/{purchase}', [PurchaseController::class, 'update'])->middleware('permission:pembelian.transaksi,edit')->name('beli.update');
        Route::delete('/beli/{purchase}', [PurchaseController::class, 'destroy'])->middleware('permission:pembelian.transaksi,delete')->name('beli.destroy');
        Route::get('/beli/{purchase}/cetak', [PurchaseController::class, 'print'])->middleware('permission:pembelian.transaksi,print')->name('beli.print');

        // Retur Pembelian
        Route::get('/retur', [PurchaseReturnController::class, 'index'])->middleware('permission:pembelian.retur,view')->name('retur.index');
        Route::get('/retur/baru', [PurchaseReturnController::class, 'create'])->middleware('permission:pembelian.retur,create')->name('retur.create');
        Route::post('/retur', [PurchaseReturnController::class, 'store'])->middleware('permission:pembelian.retur,create')->name('retur.store');
        Route::get('/retur/{retur}/edit', [PurchaseReturnController::class, 'edit'])->middleware('permission:pembelian.retur,view')->name('retur.edit');
        Route::put('/retur/{retur}', [PurchaseReturnController::class, 'update'])->middleware('permission:pembelian.retur,edit')->name('retur.update');
        Route::delete('/retur/{retur}', [PurchaseReturnController::class, 'destroy'])->middleware('permission:pembelian.retur,delete')->name('retur.destroy');
        Route::get('/retur/{retur}/cetak', [PurchaseReturnController::class, 'print'])->middleware('permission:pembelian.retur,print')->name('retur.print');

        // History Harga Beli
        Route::get('/history-harga', [PriceHistoryController::class, 'index'])->middleware('permission:pembelian.history_harga,view')->name('history.index');

        // Pembayaran Hutang & Status BG/Cek
        Route::get('/hutang', [DebtPaymentController::class, 'index'])->middleware('permission:pembelian.bayar_hutang,view')->name('hutang.index');
        Route::get('/hutang/baru', [DebtPaymentController::class, 'create'])->middleware('permission:pembelian.bayar_hutang,create')->name('hutang.create');
        Route::post('/hutang', [DebtPaymentController::class, 'store'])->middleware('permission:pembelian.bayar_hutang,create')->name('hutang.store');
        Route::get('/hutang/{payment}/edit', [DebtPaymentController::class, 'edit'])->middleware('permission:pembelian.bayar_hutang,view')->name('hutang.edit');
        Route::put('/hutang/{payment}', [DebtPaymentController::class, 'update'])->middleware('permission:pembelian.bayar_hutang,edit')->name('hutang.update');
        Route::delete('/hutang/{payment}', [DebtPaymentController::class, 'destroy'])->middleware('permission:pembelian.bayar_hutang,delete')->name('hutang.destroy');
        Route::get('/hutang/{payment}/cetak', [DebtPaymentController::class, 'print'])->middleware('permission:pembelian.bayar_hutang,print')->name('hutang.print');
        Route::get('/status-bg', [DebtPaymentController::class, 'bgStatus'])->middleware('permission:pembelian.bayar_hutang,view')->name('bg.index');
        Route::put('/status-bg', [DebtPaymentController::class, 'updateBgBatch'])->middleware('permission:pembelian.bayar_hutang,edit')->name('bg.batch');
        Route::put('/status-bg/{payment}', [DebtPaymentController::class, 'updateBgStatus'])->middleware('permission:pembelian.bayar_hutang,edit')->name('bg.update');

        // Saldo Awal Hutang
        Route::get('/saldo-awal-hutang', [OpeningDebtController::class, 'index'])->middleware('permission:pembelian.bayar_hutang,view')->name('saldo-hutang.index');
        Route::post('/saldo-awal-hutang', [OpeningDebtController::class, 'store'])->middleware('permission:pembelian.bayar_hutang,create')->name('saldo-hutang.store');
        Route::put('/saldo-awal-hutang/{purchase}', [OpeningDebtController::class, 'update'])->middleware('permission:pembelian.bayar_hutang,edit')->name('saldo-hutang.update');
        Route::delete('/saldo-awal-hutang/{purchase}', [OpeningDebtController::class, 'destroy'])->middleware('permission:pembelian.bayar_hutang,delete')->name('saldo-hutang.destroy');
    });

    // Fase 3B: Modul Penjualan & Kasir POS
    Route::prefix('penjualan')->name('penjualan.')->group(function () {
        Route::prefix('lookup')->name('lookup.')->group(function () {
            Route::get('/item', [SalesLookupController::class, 'item'])->name('item');
            Route::get('/harga', [SalesLookupController::class, 'price'])->name('harga');
            Route::get('/serial', [SalesLookupController::class, 'serials'])->name('serial');
            Route::get('/so', [SalesLookupController::class, 'soList'])->name('so');
            Route::get('/so/{so}', [SalesLookupController::class, 'soDetail'])->name('so.detail');
            Route::get('/faktur', [SalesLookupController::class, 'saleList'])->name('faktur');
            Route::get('/faktur/{sale}', [SalesLookupController::class, 'saleDetail'])->name('faktur.detail');
        });

        // Pesanan Penjualan (SO)
        Route::get('/so', [SalesOrderController::class, 'index'])->middleware('permission:penjualan.so,view')->name('so.index');
        Route::get('/so/baru', [SalesOrderController::class, 'create'])->middleware('permission:penjualan.so,create')->name('so.create');
        Route::post('/so', [SalesOrderController::class, 'store'])->middleware('permission:penjualan.so,create')->name('so.store');
        Route::get('/so/{so}/edit', [SalesOrderController::class, 'edit'])->middleware('permission:penjualan.so,view')->name('so.edit');
        Route::put('/so/{so}', [SalesOrderController::class, 'update'])->middleware('permission:penjualan.so,edit')->name('so.update');
        Route::delete('/so/{so}', [SalesOrderController::class, 'destroy'])->middleware('permission:penjualan.so,delete')->name('so.destroy');
        Route::get('/so/{so}/cetak', [SalesOrderController::class, 'print'])->middleware('permission:penjualan.so,print')->name('so.print');

        // Penjualan Back Office
        Route::get('/jual', [SaleController::class, 'index'])->middleware('permission:penjualan.transaksi,view')->name('jual.index');
        Route::get('/jual/baru', [SaleController::class, 'create'])->middleware('permission:penjualan.transaksi,create')->name('jual.create');
        Route::post('/jual', [SaleController::class, 'store'])->middleware('permission:penjualan.transaksi,create')->name('jual.store');
        Route::get('/jual/{sale}/edit', [SaleController::class, 'edit'])->middleware('permission:penjualan.transaksi,view')->name('jual.edit');
        Route::put('/jual/{sale}', [SaleController::class, 'update'])->middleware('permission:penjualan.transaksi,edit')->name('jual.update');
        Route::delete('/jual/{sale}', [SaleController::class, 'destroy'])->middleware('permission:penjualan.transaksi,delete')->name('jual.destroy');
        Route::get('/jual/{sale}/cetak', [SaleController::class, 'print'])->middleware('permission:penjualan.transaksi,print')->name('jual.print');

        // Kasir POS
        Route::get('/kasir', [PosController::class, 'index'])->middleware('permission:penjualan.kasir,view')->name('kasir.index');
        Route::get('/kasir/terminal', [PosController::class, 'terminal'])->middleware('permission:penjualan.kasir,create')->name('kasir.terminal');
        Route::post('/kasir', [PosController::class, 'store'])->middleware('permission:penjualan.kasir,create')->name('kasir.store');
        Route::delete('/kasir/{sale}', [PosController::class, 'destroy'])->middleware('permission:penjualan.kasir,delete')->name('kasir.destroy');
        Route::get('/kasir/{sale}/struk', [PosController::class, 'receipt'])->middleware('permission:penjualan.kasir,print')->name('kasir.receipt');

        // Kasir: hold/recall (pending cart), point pelanggan
        Route::get('/kasir/hold', [PosController::class, 'holdIndex'])->middleware('permission:penjualan.kasir,view')->name('kasir.hold.index');
        Route::post('/kasir/hold', [PosController::class, 'holdStore'])->middleware('permission:penjualan.kasir,create')->name('kasir.hold.store');
        Route::post('/kasir/hold/{hold}/recall', [PosController::class, 'holdRecall'])->middleware('permission:penjualan.kasir,create')->name('kasir.hold.recall');
        Route::delete('/kasir/hold/{hold}', [PosController::class, 'holdDestroy'])->middleware('permission:penjualan.kasir,create')->name('kasir.hold.destroy');
        Route::get('/kasir/point/{customer}', [PosController::class, 'pointInfo'])->middleware('permission:penjualan.kasir,view')->name('kasir.point');

        // Retur Penjualan
        Route::get('/retur', [SaleReturnController::class, 'index'])->middleware('permission:penjualan.retur,view')->name('retur.index');
        Route::get('/retur/baru', [SaleReturnController::class, 'create'])->middleware('permission:penjualan.retur,create')->name('retur.create');
        Route::post('/retur', [SaleReturnController::class, 'store'])->middleware('permission:penjualan.retur,create')->name('retur.store');
        Route::get('/retur/{retur}/edit', [SaleReturnController::class, 'edit'])->middleware('permission:penjualan.retur,view')->name('retur.edit');
        Route::put('/retur/{retur}', [SaleReturnController::class, 'update'])->middleware('permission:penjualan.retur,edit')->name('retur.update');
        Route::delete('/retur/{retur}', [SaleReturnController::class, 'destroy'])->middleware('permission:penjualan.retur,delete')->name('retur.destroy');
        Route::get('/retur/{retur}/cetak', [SaleReturnController::class, 'print'])->middleware('permission:penjualan.retur,print')->name('retur.print');

        // Pembayaran Piutang & Status BG/Cek
        Route::get('/piutang', [ReceivablePaymentController::class, 'index'])->middleware('permission:penjualan.bayar_piutang,view')->name('piutang.index');
        Route::get('/piutang/baru', [ReceivablePaymentController::class, 'create'])->middleware('permission:penjualan.bayar_piutang,create')->name('piutang.create');
        Route::post('/piutang', [ReceivablePaymentController::class, 'store'])->middleware('permission:penjualan.bayar_piutang,create')->name('piutang.store');
        Route::get('/piutang/{payment}/edit', [ReceivablePaymentController::class, 'edit'])->middleware('permission:penjualan.bayar_piutang,view')->name('piutang.edit');
        Route::put('/piutang/{payment}', [ReceivablePaymentController::class, 'update'])->middleware('permission:penjualan.bayar_piutang,edit')->name('piutang.update');
        Route::delete('/piutang/{payment}', [ReceivablePaymentController::class, 'destroy'])->middleware('permission:penjualan.bayar_piutang,delete')->name('piutang.destroy');
        Route::get('/piutang/{payment}/cetak', [ReceivablePaymentController::class, 'print'])->middleware('permission:penjualan.bayar_piutang,print')->name('piutang.print');
        Route::get('/status-bg', [ReceivablePaymentController::class, 'bgStatus'])->middleware('permission:penjualan.bayar_piutang,view')->name('bg.index');
        Route::put('/status-bg/{payment}', [ReceivablePaymentController::class, 'updateBgStatus'])->middleware('permission:penjualan.bayar_piutang,edit')->name('bg.update');

        // History Harga Jual, Point Transaksi, Faktur Pajak Keluaran
        Route::get('/history-harga', [SalesExtraController::class, 'priceHistory'])->middleware('permission:penjualan.history_harga,view')->name('history.index');
        Route::get('/point', [SalesExtraController::class, 'points'])->middleware('permission:penjualan.point,view')->name('point.index');
        Route::post('/point/ambil', [SalesExtraController::class, 'takePoints'])->middleware('permission:penjualan.point,create')->name('point.take');
        Route::delete('/point/{trx}', [SalesExtraController::class, 'deleteTakePoints'])->middleware('permission:penjualan.point,delete')->name('point.take.destroy');
        Route::get('/faktur-pajak', [SalesExtraController::class, 'taxExport'])->middleware('permission:penjualan.transaksi,view')->name('tax.index');
        Route::get('/faktur-pajak/xml', [SalesExtraController::class, 'downloadTaxXml'])->middleware('permission:penjualan.transaksi,view')->name('tax.xml');
        Route::get('/faktur-pajak/csv', [SalesExtraController::class, 'downloadTaxCsv'])->middleware('permission:penjualan.transaksi,view')->name('tax.csv');
    });

    // Fase 5B: Customer Display (layar kedua kasir)
    Route::prefix('pos')->name('pos.')->group(function () {
        Route::get('/customer-display', [PosController::class, 'customerDisplay'])->middleware('permission:penjualan.kasir,view')->name('customer-display');
        Route::get('/customer-display/state', [PosController::class, 'displayState'])->middleware('permission:penjualan.kasir,view')->name('customer-display.state');
        Route::post('/customer-display/state', [PosController::class, 'displayPush'])->middleware('permission:penjualan.kasir,create')->name('customer-display.push');
    });

    // Fase 4: Modul Persediaan
    Route::prefix('persediaan')->name('persediaan.')->group(function () {
        Route::prefix('lookup')->name('lookup.')->group(function () {
            Route::get('/item', [InventoryLookupController::class, 'item'])->name('item');
            Route::get('/daftar-item', [InventoryLookupController::class, 'itemList'])->name('daftar-item');
            Route::get('/serial', [InventoryLookupController::class, 'serials'])->name('serial');
            Route::get('/gudang', [InventoryLookupController::class, 'warehouses'])->name('gudang');
            Route::get('/stok-gudang', [InventoryLookupController::class, 'warehouseStock'])->name('stok-gudang');
        });

        // Item Masuk & Item Keluar: daftar + form Tambah/Edit/Hapus/Cetak
        foreach ([
            ['MASUK', 'item-masuk', 'persediaan.item_masuk'],
            ['KELUAR', 'item-keluar', 'persediaan.item_keluar'],
            ['TRANSFER', 'transfer', 'persediaan.transfer'],
            ['OPNAME', 'opname', 'persediaan.opname'],
            ['SALDO_AWAL', 'saldo-awal', 'persediaan.saldo_awal'],
        ] as [$tipe, $slug, $perm]) {
            Route::get("/{$slug}", [InventoryDocumentController::class, 'index'])
                ->defaults('tipe', $tipe)->middleware("permission:{$perm},view")->name("{$slug}.index");
            Route::get("/{$slug}/baru", [InventoryDocumentController::class, 'create'])
                ->defaults('tipe', $tipe)->middleware("permission:{$perm},create")->name("{$slug}.create");
            Route::post("/{$slug}", [InventoryDocumentController::class, 'store'])
                ->defaults('tipe', $tipe)->middleware("permission:{$perm},create")->name("{$slug}.store");
            Route::get("/{$slug}/{document}/edit", [InventoryDocumentController::class, 'edit'])
                ->defaults('tipe', $tipe)->middleware("permission:{$perm},view")->name("{$slug}.edit");
            Route::put("/{$slug}/{document}", [InventoryDocumentController::class, 'update'])
                ->defaults('tipe', $tipe)->middleware("permission:{$perm},edit")->name("{$slug}.update");
            Route::delete("/{$slug}/{document}", [InventoryDocumentController::class, 'destroy'])
                ->defaults('tipe', $tipe)->middleware("permission:{$perm},delete")->name("{$slug}.destroy");
            Route::get("/{$slug}/{document}/cetak", [InventoryDocumentController::class, 'print'])
                ->defaults('tipe', $tipe)->middleware("permission:{$perm},print")->name("{$slug}.print");
        }

        // Monitoring Stok Minimum & Kontrol Mutasi Barang
        Route::get('/stok-minimum', [InventoryReportController::class, 'minimumStock'])->middleware('permission:persediaan.stok_minimum,view')->name('stok-minimum.index');
        Route::get('/stok-minimum/csv', [InventoryReportController::class, 'minimumStockCsv'])->middleware('permission:persediaan.stok_minimum,print')->name('stok-minimum.csv');
        Route::get('/mutasi', [InventoryReportController::class, 'mutation'])->middleware('permission:persediaan.mutasi,view')->name('mutasi.index');
        Route::get('/mutasi/csv', [InventoryReportController::class, 'mutationCsv'])->middleware('permission:persediaan.mutasi,print')->name('mutasi.csv');
    });

    // Fase 6: Proses Data (tutup periode). Operasi berbahaya dibatasi permission dan wajib konfirmasi.
    Route::prefix('proses')->name('proses.')->group(function () {
        Route::get('/bulanan', [PeriodClosingController::class, 'monthly'])->middleware('permission:proses.bulanan,view')->name('bulanan');
        Route::post('/bulanan', [PeriodClosingController::class, 'processMonth'])->middleware('permission:proses.bulanan,edit')->name('bulanan.proses');
        Route::post('/bulanan/buka-kunci', [PeriodClosingController::class, 'unlockMonth'])->middleware('permission:proses.buka_kunci,edit')->name('bulanan.buka');
        Route::get('/tahunan', [PeriodClosingController::class, 'yearly'])->middleware('permission:proses.tahunan,view')->name('tahunan');
        Route::post('/tahunan', [PeriodClosingController::class, 'processYear'])->middleware('permission:proses.tahunan,edit')->name('tahunan.proses');
        Route::post('/tahunan/buka', [PeriodClosingController::class, 'reopenYear'])->middleware('permission:proses.buka_kunci,edit')->name('tahunan.buka');
    });

    // Fase 3A: Fondasi Akuntansi
    Route::prefix('akuntansi')->name('akuntansi.')->group(function () {
        Route::get('/perkiraan', [AccountController::class, 'index'])->middleware('permission:akuntansi.perkiraan,view')->name('perkiraan.index');
        Route::post('/perkiraan', [AccountController::class, 'store'])->middleware('permission:akuntansi.perkiraan,create')->name('perkiraan.store');
        Route::put('/perkiraan/{account}', [AccountController::class, 'update'])->middleware('permission:akuntansi.perkiraan,edit')->name('perkiraan.update');
        Route::delete('/perkiraan/{account}', [AccountController::class, 'destroy'])->middleware('permission:akuntansi.perkiraan,delete')->name('perkiraan.destroy');

        Route::get('/setting-perkiraan', [AccountSettingController::class, 'index'])->middleware('permission:akuntansi.setting,view')->name('setting.index');
        Route::put('/setting-perkiraan', [AccountSettingController::class, 'update'])->middleware('permission:akuntansi.setting,edit')->name('setting.update');

        Route::get('/saldo-awal-perkiraan', [OpeningBalanceController::class, 'index'])->middleware('permission:akuntansi.saldo_awal,view')->name('saldo-awal.index');
        Route::put('/saldo-awal-perkiraan', [OpeningBalanceController::class, 'update'])->middleware('permission:akuntansi.saldo_awal,edit')->name('saldo-awal.update');

        Route::get('/saldo-awal-piutang', [OpeningReceivableController::class, 'index'])->middleware('permission:akuntansi.saldo_awal,view')->name('saldo-piutang.index');
        Route::post('/saldo-awal-piutang', [OpeningReceivableController::class, 'store'])->middleware('permission:akuntansi.saldo_awal,create')->name('saldo-piutang.store');
        Route::put('/saldo-awal-piutang/{sale}', [OpeningReceivableController::class, 'update'])->middleware('permission:akuntansi.saldo_awal,edit')->name('saldo-piutang.update');
        Route::delete('/saldo-awal-piutang/{sale}', [OpeningReceivableController::class, 'destroy'])->middleware('permission:akuntansi.saldo_awal,delete')->name('saldo-piutang.destroy');

        // Fase 6: Kas Masuk / Kas Keluar / Kas Transfer
        foreach (['masuk' => 'MASUK', 'keluar' => 'KELUAR', 'transfer' => 'TRANSFER'] as $slug => $jenis) {
            $b = "/kas-{$slug}";
            Route::get($b, [CashTransactionController::class, 'index'])->defaults('jenis', $jenis)->middleware('permission:akuntansi.kas,view')->name("kas.{$slug}.index");
            Route::get("{$b}/baru", [CashTransactionController::class, 'create'])->defaults('jenis', $jenis)->middleware('permission:akuntansi.kas,create')->name("kas.{$slug}.create");
            Route::post($b, [CashTransactionController::class, 'store'])->defaults('jenis', $jenis)->middleware('permission:akuntansi.kas,create')->name("kas.{$slug}.store");
            Route::get("{$b}/{transaction}/edit", [CashTransactionController::class, 'edit'])->defaults('jenis', $jenis)->whereNumber('transaction')->middleware('permission:akuntansi.kas,view')->name("kas.{$slug}.edit");
            Route::put("{$b}/{transaction}", [CashTransactionController::class, 'update'])->defaults('jenis', $jenis)->whereNumber('transaction')->middleware('permission:akuntansi.kas,edit')->name("kas.{$slug}.update");
            Route::delete("{$b}/{transaction}", [CashTransactionController::class, 'destroy'])->defaults('jenis', $jenis)->whereNumber('transaction')->middleware('permission:akuntansi.kas,delete')->name("kas.{$slug}.destroy");
        }

        // Fase 6: Daftar Jurnal & Jurnal Umum (manual)
        Route::get('/jurnal', [ManualJournalController::class, 'index'])->middleware('permission:akuntansi.jurnal,view')->name('jurnal.index');
        Route::get('/jurnal/baru', [ManualJournalController::class, 'create'])->middleware('permission:akuntansi.jurnal,create')->name('jurnal.create');
        Route::post('/jurnal', [ManualJournalController::class, 'store'])->middleware('permission:akuntansi.jurnal,create')->name('jurnal.store');
        Route::get('/jurnal/{journal}/edit', [ManualJournalController::class, 'edit'])->whereNumber('journal')->middleware('permission:akuntansi.jurnal,edit')->name('jurnal.edit');
        Route::put('/jurnal/{journal}', [ManualJournalController::class, 'update'])->whereNumber('journal')->middleware('permission:akuntansi.jurnal,edit')->name('jurnal.update');
        Route::delete('/jurnal/{journal}', [ManualJournalController::class, 'destroy'])->whereNumber('journal')->middleware('permission:akuntansi.jurnal,delete')->name('jurnal.destroy');
    });

    // Fase 7: Layanan Laporan (satu pintu untuk semua laporan; izin diperiksa per definisi laporan di controller)
    Route::prefix('laporan')->name('laporan.')->group(function () {
        Route::get('/{key}', [ReportController::class, 'show'])->name('show');
        Route::get('/{key}/cetak', [ReportController::class, 'print'])->name('cetak');
        Route::get('/{key}/csv', [ReportController::class, 'csv'])->name('csv');
    });

    // Fase 2A: Pengaturan Nomor Master
    Route::prefix('pengaturan')->name('pengaturan.')->group(function () {
        Route::get('/nomor-master', [MasterNumberSettingController::class, 'index'])
            ->middleware('permission:pengaturan.umum,view')
            ->name('nomor-master.index');
        Route::put('/nomor-master', [MasterNumberSettingController::class, 'update'])
            ->middleware('permission:pengaturan.umum,edit')
            ->name('nomor-master.update');

        // Fase 8A: Kelompok Akses User (matrix permission + Akses Akun Buku Besar)
        Route::get('/kelompok-akses', [AccessGroupController::class, 'index'])->middleware('permission:pengaturan.user,view')->name('kelompok.index');
        Route::post('/kelompok-akses', [AccessGroupController::class, 'store'])->middleware('permission:pengaturan.user,create')->name('kelompok.store');
        Route::put('/kelompok-akses/{group}', [AccessGroupController::class, 'update'])->middleware('permission:pengaturan.user,edit')->name('kelompok.update');
        Route::delete('/kelompok-akses/{group}', [AccessGroupController::class, 'destroy'])->middleware('permission:pengaturan.user,delete')->name('kelompok.destroy');

        // Fase 8A: Daftar User
        Route::get('/user', [UserController::class, 'index'])->middleware('permission:pengaturan.user,view')->name('user.index');
        Route::post('/user', [UserController::class, 'store'])->middleware('permission:pengaturan.user,create')->name('user.store');
        Route::put('/user/{user}', [UserController::class, 'update'])->middleware('permission:pengaturan.user,edit')->name('user.update');
        Route::put('/user/{user}/reset-password', [UserController::class, 'resetPassword'])->middleware('permission:pengaturan.user,edit')->name('user.reset-password');
        Route::delete('/user/{user}', [UserController::class, 'destroy'])->middleware('permission:pengaturan.user,delete')->name('user.destroy');

        // Fase 8A: Data Perusahaan, Pengaturan Umum, Periode Akuntansi
        Route::get('/perusahaan', [CompanyController::class, 'edit'])->middleware('permission:pengaturan.perusahaan,view')->name('perusahaan.edit');
        Route::post('/perusahaan', [CompanyController::class, 'update'])->middleware('permission:pengaturan.perusahaan,edit')->name('perusahaan.update');
        Route::get('/umum', [GeneralSettingController::class, 'edit'])->middleware('permission:pengaturan.umum,view')->name('umum.edit');
        Route::post('/umum', [GeneralSettingController::class, 'update'])->middleware('permission:pengaturan.umum,edit')->name('umum.update');
        Route::get('/periode', [GeneralSettingController::class, 'period'])->middleware('permission:pengaturan.periode,view')->name('periode.show');

        // Fase 8A: Pengaturan Nomor Transaksi
        Route::get('/nomor-transaksi', [NumberFormatController::class, 'index'])->middleware('permission:pengaturan.nomor,view')->name('nomor-transaksi.index');
        Route::put('/nomor-transaksi', [NumberFormatController::class, 'update'])->middleware('permission:pengaturan.nomor,edit')->name('nomor-transaksi.update');
        Route::post('/nomor-transaksi/reset', [NumberFormatController::class, 'reset'])->middleware('permission:pengaturan.nomor,edit')->name('nomor-transaksi.reset');

        // Fase 8B: Mini Printer & Kasir, Customer Display
        Route::get('/mini-printer', [HardwareController::class, 'printer'])->middleware('permission:pengaturan.hardware,view')->name('printer.edit');
        Route::post('/mini-printer', [HardwareController::class, 'savePrinter'])->middleware('permission:pengaturan.hardware,edit')->name('printer.update');
        Route::get('/customer-display', [HardwareController::class, 'display'])->middleware('permission:pengaturan.hardware,view')->name('display.index');
        Route::post('/customer-display', [HardwareController::class, 'storeDisplay'])->middleware('permission:pengaturan.hardware,create')->name('display.store');
        Route::post('/customer-display/pesan', [HardwareController::class, 'saveMessages'])->middleware('permission:pengaturan.hardware,edit')->name('display.messages');
        Route::put('/customer-display/{display}', [HardwareController::class, 'updateDisplay'])->middleware('permission:pengaturan.hardware,edit')->name('display.update');
        Route::post('/customer-display/{display}/aktif', [HardwareController::class, 'activateDisplay'])->middleware('permission:pengaturan.hardware,edit')->name('display.activate');
        Route::delete('/customer-display/{display}', [HardwareController::class, 'destroyDisplay'])->middleware('permission:pengaturan.hardware,delete')->name('display.destroy');

        // Fase 8B: Tema (tema pribadi untuk semua user; tema sistem butuh izin hardware) dan Informasi
        Route::get('/tema', [HardwareController::class, 'theme'])->name('tema.index');
        Route::post('/tema', [HardwareController::class, 'saveUserTheme'])->name('tema.user');
        Route::post('/tema/sistem', [HardwareController::class, 'saveSystemTheme'])->middleware('permission:pengaturan.hardware,edit')->name('tema.sistem');
        Route::get('/tentang', [HardwareController::class, 'about'])->name('tentang');

        // Fase 8B: Import / Export
        Route::middleware('permission:pengaturan.import,view')->group(function () {
            Route::get('/import-lama', [ImportController::class, 'legacy'])->name('import.lama');
            Route::get('/import/{entity}', [ImportController::class, 'show'])->where('entity', 'item|supplier|pelanggan|saldo_item')->name('import.show');
            Route::get('/import/{entity}/contoh', [ImportController::class, 'template'])->where('entity', 'item|supplier|pelanggan|saldo_hutang|saldo_piutang|saldo_item')->name('import.template');
            Route::post('/import-preview', [ImportController::class, 'preview'])->name('import.preview');
            Route::post('/import-batal', [ImportController::class, 'cancel'])->name('import.cancel');
        });
        Route::post('/import-commit', [ImportController::class, 'commit'])->middleware('permission:pengaturan.import,create')->name('import.commit');
        Route::get('/export/item', [ExportController::class, 'item'])->middleware('permission:pengaturan.export,view')->name('export.item');
        Route::get('/export/mitra/{jenis}', [ExportController::class, 'partner'])->middleware('permission:pengaturan.export,view')->name('export.partner');
        Route::get('/export/mitra/{jenis}/unduh', [ExportController::class, 'partnerDownload'])->middleware('permission:pengaturan.export,view')->name('export.partner.download');
        Route::get('/export/item/unduh', [ExportController::class, 'download'])->middleware('permission:pengaturan.export,view')->name('export.download');

        Route::get('/database', [DatabaseMaintenanceController::class, 'index'])->middleware('permission:pengaturan.database,view')->name('database.index');
        Route::post('/database', [DatabaseMaintenanceController::class, 'run'])->middleware('permission:pengaturan.database,edit')->name('database.run');

        // Fase 8B: Backup & Restore
        Route::get('/backup', [BackupController::class, 'backup'])->middleware('permission:pengaturan.backup,view')->name('backup.index');
        Route::get('/backup/unduh', [BackupController::class, 'download'])->middleware('permission:pengaturan.backup,view')->name('backup.download');
        Route::get('/restore', [BackupController::class, 'restorePage'])->middleware('permission:pengaturan.restore,view')->name('restore.index');
        Route::post('/restore', [BackupController::class, 'restore'])->middleware('permission:pengaturan.restore,edit')->name('restore.run');

        // Kosongkan Data Transaksi (backup wajib sebelum menghapus)
        Route::get('/kosongkan-data', [DataPurgeController::class, 'index'])->middleware('permission:pengaturan.kosongkan,view')->name('kosongkan.index');
        Route::post('/kosongkan-data', [DataPurgeController::class, 'run'])->middleware('permission:pengaturan.kosongkan,delete')->name('kosongkan.run');
        Route::get('/kosongkan-data/unduh', [DataPurgeController::class, 'download'])->middleware('permission:pengaturan.kosongkan,view')->name('kosongkan.download');
    });
});
