<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DatabaseConnectionController;
use App\Http\Controllers\HomeController;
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

// Guest Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

// Authenticated Application Shell
Route::middleware('auth')->group(function () {
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/modul/{slug}', [HomeController::class, 'modulePlaceholder'])->name('module.placeholder');
});
