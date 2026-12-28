<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DatabaseMigrationController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'home'])->name('home');
Route::get('/q/{token}', [AuthController::class, 'qr'])->name('branch.qr');
Route::get('/giris', [AuthController::class, 'showLogin'])->name('login');
Route::post('/giris', [AuthController::class, 'login'])->middleware('throttle:30,1')->name('login.submit');
Route::get('/kayit', [AuthController::class, 'showRegister'])->name('register');
Route::post('/kayit', [AuthController::class, 'register'])->middleware(['guest', 'throttle:10,1'])->name('register.submit');
Route::get('/panel/giris', [AuthController::class, 'showLogin'])->name('panel.login');
Route::post('/panel/giris', [AuthController::class, 'login'])->middleware('throttle:30,1')->name('panel.login.submit');
Route::view('/kvkk', 'privacy')->name('privacy');
Route::get('/manifest.webmanifest', function () {
    return response()->json([
        'id' => url('/'),
        'name' => 'Mackbear Club',
        'short_name' => 'Mackbear Club',
        'description' => 'Mackbear Club dijital sadakat kartı',
        'lang' => 'tr',
        'start_url' => url('/'),
        'scope' => rtrim(url('/'), '/').'/',
        'display' => 'standalone',
        'display_override' => ['standalone'],
        'prefer_related_applications' => false,
        'orientation' => 'any',
        'background_color' => '#f8f0e5',
        'theme_color' => '#e8dfd0',
        'icons' => [
            ['src' => asset('assets/brand/icon-192.png').'?v=2', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ['src' => asset('assets/brand/icon-512.png').'?v=2', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
})->name('manifest');

Route::get('/panel/database-migration', [DatabaseMigrationController::class, 'index'])->name('panel.database-migration');

Route::middleware('auth')->group(function () {
    Route::post('/panel/database-migration', [DatabaseMigrationController::class, 'run'])->middleware(['role:admin', 'throttle:10,1'])->name('panel.database-migration.run');
    Route::post('/cikis', [AuthController::class, 'logout'])->name('logout');

    Route::middleware('role:customer')->group(function () {
        Route::get('/damgalarim', [CustomerController::class, 'stamps'])->name('customer.stamps');
        Route::get('/damgalarim/gecmis', [CustomerController::class, 'history'])->name('customer.history');
        Route::get('/profil', [ProfileController::class, 'show'])->name('customer.profile');
        Route::post('/profil/varsayilan-sube', [ProfileController::class, 'updateDefaultBranch'])->name('customer.profile.default-branch');

        Route::prefix('api/customer')->group(function () {
            Route::get('/state', [CustomerController::class, 'state'])->name('customer.state');
            Route::post('/scan', [CustomerController::class, 'scan'])->middleware('throttle:20,1')->name('customer.scan');
            Route::post('/test-request', [CustomerController::class, 'testRequest'])->middleware('throttle:20,1')->name('customer.test-request');
            Route::post('/requests/{id}/cancel', [CustomerController::class, 'cancel'])->whereNumber('id')->name('customer.cancel');
            Route::post('/requests/{id}/seen', [CustomerController::class, 'acknowledge'])->whereNumber('id')->name('customer.seen');
            Route::post('/persist', [AuthController::class, 'persist'])->name('customer.persist');
        });
    });

    Route::post('/profil', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profil/sifre', [ProfileController::class, 'password'])->middleware('throttle:10,1')->name('profile.password');

    Route::prefix('panel')->middleware('role:staff')->group(function () {
        Route::get('/', [PanelController::class, 'dashboard'])->name('panel.dashboard');
        Route::get('/profil', [ProfileController::class, 'show'])->name('panel.profile');
        Route::get('/islemler', [PanelController::class, 'transactions'])->name('panel.transactions');
        Route::get('/islemler/csv', [PanelController::class, 'export'])->name('panel.export');

        Route::middleware('role:admin')->group(function () {
            Route::post('/islemler/{id}/geri-al', [PanelController::class, 'reverse'])->whereNumber('id')->name('panel.reverse');
            Route::get('/subeler', [PanelController::class, 'branches'])->name('panel.branches');
            Route::get('/subeler/{id}/yazdir', [PanelController::class, 'printBranch'])->whereNumber('id')->name('panel.branches.print');
            Route::post('/subeler', [PanelController::class, 'saveBranch'])->name('panel.branches.store');
            Route::post('/subeler/{id}', [PanelController::class, 'saveBranch'])->whereNumber('id')->name('panel.branches.update');
            Route::post('/subeler/{id}/qr-yenile', [PanelController::class, 'regenerateQr'])->whereNumber('id')->name('panel.branches.qr');
            Route::get('/calisanlar', [PanelController::class, 'staff'])->name('panel.staff');
            Route::post('/calisanlar', [PanelController::class, 'saveStaff'])->name('panel.staff.store');
            Route::post('/calisanlar/{id}', [PanelController::class, 'saveStaff'])->whereNumber('id')->name('panel.staff.update');
            Route::get('/musteriler', [PanelController::class, 'customers'])->name('panel.customers');
            Route::post('/musteriler/ekle', [PanelController::class, 'addCustomerToBranch'])->middleware('throttle:20,1')->name('panel.customers.attach');
            Route::post('/musteriler/{id}', [PanelController::class, 'updateCustomer'])->whereNumber('id')->name('panel.customers.update');
            Route::post('/musteriler/{id}/damga', [PanelController::class, 'adjustCustomerStamps'])->whereNumber('id')->name('panel.customers.stamps');
            Route::get('/ayarlar', [PanelController::class, 'settings'])->name('panel.settings');
            Route::post('/ayarlar', [PanelController::class, 'saveSettings'])->name('panel.settings.save');
        });
    });

    Route::prefix('api/panel')->middleware('role:staff')->group(function () {
        Route::get('/pending', [PanelController::class, 'pending'])->name('panel.pending');
        Route::post('/requests/{id}', [PanelController::class, 'decide'])->whereNumber('id')->name('panel.decide');
    });
});
