<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DatabaseConnectionController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Master\ItemController;
use App\Http\Controllers\Master\ItemToolsController;
use App\Http\Controllers\Master\RelationMasterController;
use App\Http\Controllers\Master\SupportingMasterController;
use App\Http\Controllers\Pengaturan\MasterNumberSettingController;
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

// Authenticated Application Shell (wajib sudah memilih database)
Route::middleware(['db.selected', 'auth'])->group(function () {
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

    // Fase 2A: Pengaturan Nomor Master
    Route::prefix('pengaturan')->name('pengaturan.')->group(function () {
        Route::get('/nomor-master', [MasterNumberSettingController::class, 'index'])
            ->middleware('permission:pengaturan.umum,view')
            ->name('nomor-master.index');
        Route::put('/nomor-master', [MasterNumberSettingController::class, 'update'])
            ->middleware('permission:pengaturan.umum,edit')
            ->name('nomor-master.update');
    });
});
