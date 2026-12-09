<?php

use App\Http\Controllers\Admin\BulkGenerateBarcodeController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\GenerateBarcodeController;
use App\Http\Controllers\Admin\MasterController;
use App\Http\Controllers\Admin\MaterialDoubleController;
use App\Http\Controllers\Admin\RackConfirmationController;
use App\Http\Controllers\BarcodeDeleteHistoryController;
use App\Http\Controllers\BarcodeRequestController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\ScanController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| System & Authentication Routes
|--------------------------------------------------------------------------
| Menangani check status server, redirector halaman utama,
| serta proses login/logout.
*/
Route::get('/health', HealthController::class)->name('health');

Route::get('/', function () {
    if (! Auth::check()) {
        return redirect()->to(route('login'));
    }

    return Auth::user()->isAdmin()
        ? redirect()->to(route('admin.dashboard'))
        : redirect()->to(route('scan.setup'));
});

Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => view('auth.login'))->name('login');

    Route::post('/login', function (Request $request) {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors([
                'username' => 'Username atau password salah.',
            ])->onlyInput('username');
        }

        if (! Auth::user()->is_active) {
            Auth::logout();

            return back()->withErrors([
                'username' => 'User tidak aktif.',
            ])->onlyInput('username');
        }

        $request->session()->regenerate();

        return Auth::user()->isAdmin()
            ? redirect()->intended(route('admin.dashboard'))
            : redirect()->intended(route('scan.setup'));
    })->middleware('throttle:login')->name('login.store');
});

Route::get('/logout', function () {
    return redirect()->route('login');
})->name('logout.redirect');

Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->to(route('login'));
})->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Operator Shared Routes (Raw Material Scanner & Finished Good Operator)
|--------------------------------------------------------------------------
| Rute-rute inti operasional untuk 'scanner' (RM) dan 'scanner_fg' (FG):
| Overview, Setup STO, Scanner, Scan History, Material Summary, Location API, dan Scan API.
| Isolasi kategori (raw_material vs finished_good) ditentukan oleh role user.
*/
Route::middleware(['auth', 'role:scanner,scanner_fg'])->group(function () {
    Route::get('/scan/overview', [ScanController::class, 'overview'])->name('scan.overview');
    Route::get('/api/scan/overview', [ScanController::class, 'overviewData'])->middleware('throttle:datatable')->name('api.scan.overview');

    Route::get('/scan/setup', [ScanController::class, 'setup'])->name('scan.setup');
    Route::post('/scan/setup', [ScanController::class, 'storeSetup'])->name('scan.setup.store');

    Route::get('/scan/scanner', [ScanController::class, 'scanner'])->name('scan.scanner');
    Route::get('/scan/history', [ScanController::class, 'historyPage'])->name('scan.history');

    // Location API (scoped per operator category)
    Route::get('/api/locations', [ScanController::class, 'locations'])->middleware('throttle:datatable')->name('api.locations');
    Route::post('/api/locations', [ScanController::class, 'storeLocation'])->middleware('throttle:scan-write')->name('api.locations.store');
    Route::delete('/api/locations/{id}', [ScanController::class, 'destroyLocation'])->middleware('throttle:scan-write')->name('api.locations.destroy');

    // Scan Processing API
    Route::post('/api/scan/preview', [ScanController::class, 'preview'])->middleware('throttle:scan-write')->name('api.scan.preview');
    Route::post('/api/scan/check-duplicate', [ScanController::class, 'checkDuplicate'])->middleware('throttle:scan-write')->name('api.scan.check-duplicate');
    Route::post('/api/scan/store', [ScanController::class, 'store'])->middleware('throttle:scan-write')->name('api.scan.store');

    // Scan Tables & Delete API
    Route::get('/api/scan/recent', [ScanController::class, 'recent'])->middleware('throttle:datatable')->name('api.scan.recent');
    Route::get('/api/scan/history', [ScanController::class, 'history'])->middleware('throttle:datatable')->name('api.scan.history');
    Route::delete('/api/scan/{id}', [ScanController::class, 'destroy'])->middleware('throttle:scan-write')->name('api.scan.destroy');

    // Material Summary: scanner validator RM melihat data global kategorinya;
    // scanner biasa dan Operator FG hanya data miliknya.
    Route::get('/scan/material-summary', [ScanController::class, 'materialSummary'])->name('scan.material-summary');
    Route::get('/scan/material-summary/export/excel', [ScanController::class, 'exportMaterialSummaryExcel'])
        ->middleware('throttle:export')
        ->name('scan.material-summary.export.excel');
    Route::get('/api/scan/material-summary', [ScanController::class, 'materialSummaryData'])->middleware('throttle:datatable')->name('api.scan.material-summary');
});

/*
|--------------------------------------------------------------------------
| Raw Material Scanner-Only Routes
|--------------------------------------------------------------------------
| Request QR/Barcode hanya untuk role 'scanner'.
| Operator FG ('scanner_fg') menerima HTTP 403 pada seluruh rute ini.
*/
Route::middleware(['auth', 'role:scanner'])->group(function () {
    Route::get('/scan/barcode-request', [BarcodeRequestController::class, 'index'])->name('scan.barcode-request');
    Route::get('/api/barcode-request/suggestions', [BarcodeRequestController::class, 'suggestions'])->middleware('throttle:datatable')->name('api.barcode-request.suggestions');
    Route::get('/api/barcode-request', [BarcodeRequestController::class, 'datatable'])->middleware('throttle:datatable')->name('api.barcode-request');
    Route::post('/api/barcode-request', [BarcodeRequestController::class, 'store'])->middleware('throttle:scan-write')->name('api.barcode-request.store');
    Route::delete('/api/barcode-request/{id}', [BarcodeRequestController::class, 'destroy'])->middleware('throttle:scan-write')->name('api.barcode-request.destroy');
});

/*
|--------------------------------------------------------------------------
| History Delete Barcode (Raw Material)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:admin,scanner', 'sto-category:raw_material'])
    ->group(function () {
        Route::get('/history/delete-barcode', [BarcodeDeleteHistoryController::class, 'index'])
            ->name('history.delete-barcode');
        Route::get('/history/delete-barcode/export/excel', [BarcodeDeleteHistoryController::class, 'exportExcel'])
            ->middleware('throttle:export')
            ->name('history.delete-barcode.export.excel');
        Route::get('/api/history/delete-barcode', [BarcodeDeleteHistoryController::class, 'datatable'])
            ->middleware('throttle:datatable')
            ->name('api.history.delete-barcode');
        Route::get('/api/history/delete-barcode/{history}', [BarcodeDeleteHistoryController::class, 'show'])
            ->middleware('throttle:datatable')
            ->name('api.history.delete-barcode.show');
    });

/*
|--------------------------------------------------------------------------
| Material Double Validation Routes (Raw Material)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'material-double-access', 'sto-category:raw_material'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/material-double', [MaterialDoubleController::class, 'index'])->name('material-double');
        Route::get('/api/material-double', [MaterialDoubleController::class, 'datatable'])->middleware('throttle:datatable')->name('api.material-double');
        Route::get('/api/material-double/detail', [MaterialDoubleController::class, 'showDuplicateDetail'])->middleware('throttle:datatable')->name('api.material-double.detail');
        Route::get('/api/material-double/locations', [MaterialDoubleController::class, 'locations'])
            ->middleware('throttle:datatable')->name('api.material-double.locations');
        Route::post('/api/material-double/validate', [MaterialDoubleController::class, 'validateDuplicate'])->name('api.material-double.validate');
        Route::post('/api/material-double/scan', [MaterialDoubleController::class, 'scan'])
            ->middleware('throttle:scan-write')
            ->name('api.material-double.scan');
        Route::delete('/api/material-double/delete-selected', [MaterialDoubleController::class, 'deleteSelected'])->name('api.material-double.delete-selected');
        Route::get('/api/material-double/export/excel', [MaterialDoubleController::class, 'exportExcel'])
            ->middleware('throttle:export')
            ->name('api.material-double.export.excel');
    });

/*
|--------------------------------------------------------------------------
| Generate Barcode Routes (Raw Material Only)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'generate-barcode-access'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/generate-barcode', [GenerateBarcodeController::class, 'index'])->name('generate-barcode');
        Route::get('/api/generate-barcode', [GenerateBarcodeController::class, 'datatable'])
            ->middleware('throttle:datatable')->name('api.generate-barcode');
        Route::get('/api/generate-barcode/locations', [GenerateBarcodeController::class, 'locations'])
            ->middleware('throttle:datatable')->name('api.generate-barcode.locations');
        Route::post('/api/generate-barcode', [GenerateBarcodeController::class, 'store'])
            ->middleware(['role:admin', 'throttle:scan-write'])->name('api.generate-barcode.store');
        Route::post('/api/generate-barcode/{barcodeRequest}/validate', [GenerateBarcodeController::class, 'validateData'])
            ->name('api.generate-barcode.validate');
        Route::post('/api/generate-barcode/{barcodeRequest}/generate', [GenerateBarcodeController::class, 'generate'])
            ->middleware('throttle:scan-write')->name('api.generate-barcode.generate');
        Route::post('/api/generate-barcode/{barcodeRequest}/reject', [GenerateBarcodeController::class, 'reject'])
            ->middleware('throttle:scan-write')->name('api.generate-barcode.reject');
        Route::post('/api/generate-barcode/batch-generate', [BulkGenerateBarcodeController::class, 'batchGenerate'])
            ->middleware('throttle:scan-write')->name('api.generate-barcode.batch-generate');
        Route::get('/generate-barcode/{barcodeRequest}/label', [GenerateBarcodeController::class, 'label'])
            ->middleware('throttle:export')->name('generate-barcode.label');
        Route::post('/generate-barcode/label-bulk', [GenerateBarcodeController::class, 'labelBulk'])
            ->middleware('throttle:export')->name('generate-barcode.label-bulk');
    });

/*
|--------------------------------------------------------------------------
| Rack Confirmation Routes (Raw Material)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'rack-confirmation-access', 'sto-category:raw_material'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/rack-confirmation', [RackConfirmationController::class, 'index'])->name('rack-confirmation');
        Route::get('/rack-confirmation/export', [RackConfirmationController::class, 'export'])
            ->middleware(['role:admin', 'throttle:export'])->name('rack-confirmation.export');
        Route::get('/api/rack-confirmation', [RackConfirmationController::class, 'datatable'])
            ->middleware('throttle:datatable')->name('api.rack-confirmation');
        Route::post('/api/rack-confirmation/{location}/finish', [RackConfirmationController::class, 'finish'])
            ->middleware('throttle:scan-write')->name('api.rack-confirmation.finish');
        Route::post('/api/rack-confirmation/{location}/validate', [RackConfirmationController::class, 'validateRack'])
            ->middleware('throttle:scan-write')->name('api.rack-confirmation.validate');
        Route::post('/api/rack-confirmation/{location}/confirm', [RackConfirmationController::class, 'confirm'])
            ->middleware('throttle:scan-write')->name('api.rack-confirmation.confirm');
        Route::post('/api/rack-confirmation/{location}/cancel', [RackConfirmationController::class, 'cancel'])
            ->middleware('throttle:scan-write')->name('api.rack-confirmation.cancel');
    });

/*
|--------------------------------------------------------------------------
| Admin Finished Good Routes (Admin-Only): All Scan Results, History Delete
| Barcode, dan Material Summary. Tanpa Generate Barcode, Material Double,
| maupun Konfirmasi Rak (keduanya khusus Raw Material).
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:admin', 'sto-category:finished_good'])
    ->prefix('admin/finished-good')
    ->name('admin.fg.')
    ->group(function () {
        // 1. All Scan Results (FG)
        Route::get('/scan-results', [DashboardController::class, 'scanResults'])->name('scan-results');
        Route::get('/api/scan-results', [DashboardController::class, 'datatable'])->middleware('throttle:datatable')->name('api.scan-results');
        Route::post('/api/scan-results', [DashboardController::class, 'store'])->name('api.scan-results.store');
        Route::put('/api/scan-results/{id}', [DashboardController::class, 'update'])->name('api.scan-results.update');
        Route::delete('/api/scan-results/{id}', [DashboardController::class, 'destroy'])->name('api.scan-results.destroy');
        Route::get('/export/scan-results/excel', [DashboardController::class, 'exportExcel'])->middleware('throttle:export')->name('export.scan-results.excel');
        Route::get('/export/scan-results/pdf', [DashboardController::class, 'exportPdf'])->middleware('throttle:export')->name('export.scan-results.pdf');

        // 2. History Delete Barcode (FG) — path unik 'delete-history' mencegah Tab ID collision
        Route::get('/delete-history', [BarcodeDeleteHistoryController::class, 'index'])->name('history.delete-barcode');
        Route::get('/delete-history/export/excel', [BarcodeDeleteHistoryController::class, 'exportExcel'])->middleware('throttle:export')->name('history.delete-barcode.export.excel');
        Route::get('/api/delete-history', [BarcodeDeleteHistoryController::class, 'datatable'])->middleware('throttle:datatable')->name('api.history.delete-barcode');
        Route::get('/api/delete-history/{history}', [BarcodeDeleteHistoryController::class, 'show'])->middleware('throttle:datatable')->name('api.history.delete-barcode.show');

        // 3. Material Summary (FG)
        Route::get('/material-summary', [DashboardController::class, 'materialSummary'])->name('material-summary');
        Route::get('/api/material-summary', [DashboardController::class, 'materialSummaryData'])->middleware('throttle:datatable')->name('api.material-summary');
        Route::get('/material-summary/export/excel', [DashboardController::class, 'exportMaterialSummaryExcel'])->middleware('throttle:export')->name('export.material-summary.excel');
    });

/*
|--------------------------------------------------------------------------
| Admin Portal Routes (Dashboard, STO Result RM, & Master Data)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // --- DASHBOARD ADMIN ---
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/api/dashboard/latest-scan', [DashboardController::class, 'latestScanData'])->middleware('throttle:datatable')->name('api.dashboard.latest-scan');

        // --- MANAJEMEN HASIL SCAN (RAW MATERIAL) ---
        Route::middleware('sto-category:raw_material')->group(function () {
            Route::get('/scan-results', [DashboardController::class, 'scanResults'])->name('scan-results');
            Route::get('/api/scan-results', [DashboardController::class, 'datatable'])->middleware('throttle:datatable')->name('api.scan-results');
            Route::post('/api/scan-results', [DashboardController::class, 'store'])->name('api.scan-results.store');
            Route::put('/api/scan-results/{id}', [DashboardController::class, 'update'])->name('api.scan-results.update');
            Route::delete('/api/scan-results/{id}', [DashboardController::class, 'destroy'])->name('api.scan-results.destroy');

            Route::get('/material-summary', [DashboardController::class, 'materialSummary'])->name('material-summary');
            Route::get('/api/material-summary', [DashboardController::class, 'materialSummaryData'])->middleware('throttle:datatable')->name('api.material-summary');
            Route::get('/material-summary/export/excel', [DashboardController::class, 'exportMaterialSummaryExcel'])
                ->middleware('throttle:export')
                ->name('export.material-summary.excel');

            Route::get('/export/scan-results/excel', [DashboardController::class, 'exportExcel'])
                ->middleware('throttle:export')
                ->name('export.scan-results.excel');
            Route::get('/export/scan-results/pdf', [DashboardController::class, 'exportPdf'])
                ->middleware('throttle:export')
                ->name('export.scan-results.pdf');
        });

        // --- MANAJEMEN DATA MASTER ---
        Route::get('/master-sto', [MasterController::class, 'sto'])->name('master-sto');
        Route::get('/api/master-sto', [MasterController::class, 'stoData'])->middleware('throttle:datatable')->name('api.master-sto');
        Route::post('/api/master-sto', [MasterController::class, 'storeSto'])->name('api.master-sto.store');
        Route::put('/api/master-sto/{id}', [MasterController::class, 'updateSto'])->name('api.master-sto.update');
        Route::post('/api/master-sto/{id}/activate', [MasterController::class, 'activateSto'])->name('api.master-sto.activate');
        Route::post('/api/master-sto/{id}/deactivate', [MasterController::class, 'deactivateSto'])->name('api.master-sto.deactivate');
        Route::delete('/api/master-sto/{id}', [MasterController::class, 'destroySto'])->name('api.master-sto.destroy');

        Route::get('/master-plant', [MasterController::class, 'plants'])->name('master-plant');
        Route::get('/api/master-plant', [MasterController::class, 'plantData'])->middleware('throttle:datatable')->name('api.master-plant');
        Route::post('/api/master-plant', [MasterController::class, 'storePlant'])->name('api.master-plant.store');
        Route::put('/api/master-plant/{id}', [MasterController::class, 'updatePlant'])->name('api.master-plant.update');
        Route::delete('/api/master-plant/{id}', [MasterController::class, 'destroyPlant'])->name('api.master-plant.destroy');

        Route::get('/master-material', [MasterController::class, 'materials'])->name('master-material');
        Route::get('/api/master-material', [MasterController::class, 'materialData'])->middleware('throttle:datatable')->name('api.master-material');
        Route::post('/api/master-material', [MasterController::class, 'storeMaterial'])->name('api.master-material.store');
        Route::put('/api/master-material/{id}', [MasterController::class, 'updateMaterial'])->name('api.master-material.update');
        Route::delete('/api/master-material/{id}', [MasterController::class, 'destroyMaterial'])->name('api.master-material.destroy');

        Route::get('/master-keterangan', [MasterController::class, 'keterangan'])->name('master-keterangan');
        Route::get('/api/master-keterangan', [MasterController::class, 'keteranganData'])->middleware('throttle:datatable')->name('api.master-keterangan');
        Route::post('/api/master-keterangan', [MasterController::class, 'storeKeterangan'])->name('api.master-keterangan.store');
        Route::put('/api/master-keterangan/{id}', [MasterController::class, 'updateKeterangan'])->name('api.master-keterangan.update');
        Route::delete('/api/master-keterangan/{id}', [MasterController::class, 'destroyKeterangan'])->name('api.master-keterangan.destroy');

        Route::get('/master-location', [MasterController::class, 'locations'])->name('master-location');
        Route::get('/api/master-location', [MasterController::class, 'locationData'])->middleware('throttle:datatable')->name('api.master-location');
        Route::post('/api/master-location', [MasterController::class, 'storeLocation'])->name('api.master-location.store');
        Route::put('/api/master-location/{id}', [MasterController::class, 'updateLocation'])->name('api.master-location.update');
        Route::delete('/api/master-location/{id}', [MasterController::class, 'destroyLocation'])->name('api.master-location.destroy');

        Route::get('/users', [MasterController::class, 'users'])->name('users');
        Route::get('/api/users', [MasterController::class, 'userData'])->middleware('throttle:datatable')->name('api.users');
        Route::post('/api/users', [MasterController::class, 'storeUser'])->name('api.users.store');
        Route::put('/api/users/{id}', [MasterController::class, 'updateUser'])->name('api.users.update');
        Route::delete('/api/users/{id}', [MasterController::class, 'destroyUser'])->name('api.users.destroy');
    });
