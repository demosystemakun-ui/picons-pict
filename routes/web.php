<?php

use App\Http\Controllers\Api\ItemLookupController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CashAdvanceController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ConsumableRequestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseBackupController;
use App\Http\Controllers\DebugInspectorController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\HandoverController;
use App\Http\Controllers\InventoryStockController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\LiquidationController;
use App\Http\Controllers\ProcurementRequestController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReimbursementController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SignerController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VendorComparisonController;
use App\Http\Controllers\VendorController;
use App\Http\Middleware\ScanProgressRedirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/* ═══════════════════════════════════════════════════════════════════
   AUTHENTICATION
═══════════════════════════════════════════════════════════════════ */
Route::middleware('guest')->group(function () {
    Route::get('/login',  [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

/* ═══════════════════════════════════════════════════════════════════
   SCAN QR LEMARI (TANPA LOGIN)
═══════════════════════════════════════════════════════════════════ */
Route::middleware(['throttle:60,1'])->group(function () {
    Route::get('/inventory/scan-dept/{department_id}', [InventoryStockController::class, 'scanDepartment'])->name('inventory.scan.dept');
    Route::post('/inventory/scan-item/{stock_id}', [InventoryStockController::class, 'processScanDepartment'])->name('inventory.scan.item');
});

/* ── GAMBAR BARANG ── */
Route::get('/item-image/{item}', function (\App\Models\Item $item) {
    $path = $item->imagePath();
    $disk = \Illuminate\Support\Facades\Storage::disk('r2');

    abort_unless($path && $disk->exists($path), 404);

    return $disk->response($path, null, ['Cache-Control' => 'public, max-age=86400']);
})->name('items.image');

/* ═══════════════════════════════════════════════════════════════════
   AUTHENTICATED ROUTES
═══════════════════════════════════════════════════════════════════ */
Route::middleware(['auth'])->group(function () {

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    /* ── NOTIFICATIONS ── */
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.readAll');

    Route::get('/notifications/test', [NotificationController::class, 'test'])->middleware('role:Super Admin'); // temporary

    /* ── MASTER DATA ── */
    Route::resource('items', ItemController::class);
    Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('units', UnitController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('vendors', VendorController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('departments', DepartmentController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::middleware(['role:Super Admin'])->group(function () {
        Route::resource('signers', SignerController::class)->except(['show', 'create']);
        Route::get('/users/nonaktif', [UserController::class, 'nonaktifIndex'])->name('users.nonaktif.index');
        Route::get('/users/{user}/nonaktif', [UserController::class, 'nonaktif'])->name('users.nonaktif');
        Route::resource('users', UserController::class)->except(['show']);
        Route::get('/system/backup-sql', [DatabaseBackupController::class, 'download'])->name('system.backup.sql');
    });

    /* ── TRACKING & SERAH TERIMA ── */
    Route::middleware(['role:Super Admin|Admin'])->group(function () {
        Route::get('/tracking', [TrackingController::class, 'index'])->name('tracking.index');
        Route::post('/tracking/{id}', [TrackingController::class, 'update'])->name('tracking.update');

        Route::get('/handover', [HandoverController::class, 'index'])->name('handover.index');
        Route::post('/handover/{id}', [HandoverController::class, 'store'])->name('handover.store');
        Route::delete('/handover/{id}', [HandoverController::class, 'destroy'])->name('handover.destroy');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile', [ProfileController::class, 'update']);

    /* ── CASH ADVANCE ── */
    Route::resource('cash-advances', CashAdvanceController::class);
    Route::post('cash-advances/{cashAdvance}/approve', [CashAdvanceController::class, 'approve'])->name('cash-advances.approve');
    Route::get('cash-advances/{cashAdvance}/print', [CashAdvanceController::class, 'print'])->name('cash-advances.print');
    Route::get('cash-advances/{cashAdvance}/pdf', [CashAdvanceController::class, 'pdf'])->name('cash-advances.pdf');

    /* ── LIQUIDATION ── */
    Route::resource('liquidations', LiquidationController::class);
    Route::post('liquidations/{liquidation}/approve', [LiquidationController::class, 'approve'])->name('liquidations.approve');
    Route::get('liquidations/{liquidation}/print', [LiquidationController::class, 'print'])->name('liquidations.print');
    Route::get('liquidations/{liquidation}/pdf', [LiquidationController::class, 'pdf'])->name('liquidations.pdf');

    /* ── INVENTORY STOCK ── */
    Route::middleware(['role:Super Admin|Admin|Admin Departemen'])->group(function () {
        Route::get('/inventory/stock', [InventoryStockController::class, 'index'])->name('inventory.stock.index');
        Route::get('/inventory/stock/export-usage', [InventoryStockController::class, 'exportUsage'])->name('inventory.stock.export-usage');
        Route::get('/inventory/stock/use', [InventoryStockController::class, 'useStockForm'])->name('inventory.stock.use');
        Route::get('/inventory/stock/items-by-department', [InventoryStockController::class, 'getItemsByDepartment'])->name('inventory.stock.items-by-department');

        Route::get('/inventory/stock/{id}/usage-detail', [InventoryStockController::class, 'usageDetail'])->name('inventory.stock.usage-detail');
        Route::get('/inventory/stock/{id}/use', [InventoryStockController::class, 'useItemForm'])->name('inventory.stock.use.item');
        Route::post('/inventory/stock/{id}/use', [InventoryStockController::class, 'processUseItem'])->name('inventory.stock.process-use');

        Route::get('/inventory/department/{id}/print-qr', [InventoryStockController::class, 'printDepartmentQr'])->name('inventory.department.print-qr');

        Route::patch('/inventory/stock/{id}/allocation', [InventoryStockController::class, 'updateAllocation'])
            ->name('inventory.stock.update-allocation')
            ->middleware('role:Super Admin|Admin');

        Route::delete('/inventory/stock/{id}', [InventoryStockController::class, 'destroy'])
            ->name('inventory.stock.destroy')
            ->middleware('role:Super Admin|Admin');

        Route::post('/inventory/stock/quick-store-item', [InventoryStockController::class, 'quickStoreItem'])
            ->name('inventory.stock.quick-store-item');

        Route::post('/inventory/stock/{id}/in', [InventoryStockController::class, 'storeIn'])
            ->name('inventory.stock.in')
            ->middleware('role:Super Admin|Admin');
    });

    Route::middleware(['role:Super Admin|Admin'])->group(function () {
        Route::get('/inventory/stock/create', [InventoryStockController::class, 'create'])->name('inventory.stock.create');
        Route::post('/inventory/stock', [InventoryStockController::class, 'store'])->name('inventory.stock.store');
        Route::post('/inventory/stock/import-analyze', [InventoryStockController::class, 'importAnalyze'])->name('inventory.stock.import-analyze');
        Route::post('/inventory/stock/import-process', [InventoryStockController::class, 'importProcess'])->name('inventory.stock.import-process');
    });

    /* ── SCAN PER BARANG ── */
    Route::get('/inventory/scan/{id}', [InventoryStockController::class, 'scanForm'])->name('inventory.scan.form');
    Route::post('/inventory/scan/{id}', [InventoryStockController::class, 'processScan'])->name('inventory.scan.submit');

    /* ── CONSUMABLE REQUEST ── */
    Route::get('/my-consumable-requests', [ConsumableRequestController::class, 'myRequests'])->name('consumable-requests.my-index');
    Route::get('/consumable-requests/create-form', [ConsumableRequestController::class, 'createForm'])->name('consumable-requests.create-form');
    Route::get('/consumable-requests/create', [ConsumableRequestController::class, 'create'])->name('consumable-requests.create');
    Route::post('/consumable-requests', [ConsumableRequestController::class, 'store'])->name('consumable-requests.store');

    Route::middleware(['role:Super Admin|Admin'])->group(function () {
        Route::get('/consumable-requests', [ConsumableRequestController::class, 'index'])->name('consumable-requests.index');
        Route::get('/consumable-requests/consolidation', [ConsumableRequestController::class, 'consolidationIndex'])->name('consumable-requests.consolidation');
        Route::post('/consumable-requests/consolidation/process', [ConsumableRequestController::class, 'processConsolidation'])->name('consumable-requests.consolidation.process');
        Route::patch('/consumable-requests/{consumableRequest}/status', [ConsumableRequestController::class, 'updateStatus'])->name('consumable-requests.update-status');
        Route::delete('/consumable-requests/{consumableRequest}', [ConsumableRequestController::class, 'destroy'])->name('consumable-requests.destroy');
        Route::post('/consumable-requests/{consumableRequest}/approve', [ConsumableRequestController::class, 'approve'])->name('consumable-requests.approve');
        Route::post('/consumable-requests/{consumableRequest}/reject', [ConsumableRequestController::class, 'reject'])->name('consumable-requests.reject');
    });

    Route::get('/consumable-requests/{consumableRequest}', [ConsumableRequestController::class, 'show'])->name('consumable-requests.show');
    Route::get('/consumable-requests/{consumableRequest}/edit', [ConsumableRequestController::class, 'edit'])->name('consumable-requests.edit');
    Route::put('/consumable-requests/{consumableRequest}', [ConsumableRequestController::class, 'update'])->name('consumable-requests.update');
    Route::get('/consumable-requests/{consumableRequest}/print', [ConsumableRequestController::class, 'print'])->name('consumable-requests.print');
    Route::get('/consumable-requests/{consumableRequest}/pdf', [ConsumableRequestController::class, 'pdf'])->name('consumable-requests.pdf');

    /* ── API ── */
    Route::get('/api/items/lookup/{barcode}', [ItemLookupController::class, 'byBarcode'])->name('items.lookup');
    Route::get('/api/items/search', function (Request $request) {
        $q = $request->query('q');

        return \App\Models\Item::with('unit')
            ->where(function ($w) use ($q) {
                $w->where('item_name', 'like', "%{$q}%")
                  ->orWhere('item_code', 'like', "%{$q}%");
            })
            ->limit(10)
            ->get()
            ->map(fn ($item) => [
                'id'            => $item->id,
                'name'          => $item->item_name,
                'unit'          => $item->unit->code ?? '-',
                'current_stock' => $item->current_stock,
            ]);
    })->name('items.search');

    /* ── PROCUREMENT & VENDOR COMPARISON ── */
    Route::prefix('procurement')->name('procurement.')->group(function () {
        Route::get('/', [ProcurementRequestController::class, 'index'])->name('index');
        Route::get('/comparisons-list', [VendorComparisonController::class, 'globalIndex'])->name('comparisons.global');
        Route::get('/create', [ProcurementRequestController::class, 'create'])->name('create');
        Route::post('/', [ProcurementRequestController::class, 'store'])->name('store');

        Route::middleware('role:Super Admin|Admin')->group(function () {
            Route::patch('/{procurementRequest}/update-number', [ProcurementRequestController::class, 'updateNumber'])
                ->name('update-number');
            Route::patch('/{procurementRequest}/approve-all-final-signatures', [ProcurementRequestController::class, 'approveAllFinalSignatures'])
                ->name('approve-all-final-signatures');
            Route::patch('/{procurementRequest}/approve-final-format', [ProcurementRequestController::class, 'approveFinalFormat'])
                ->name('approve-final-format');
            Route::patch('/{procurementRequest}/validate-final-signature', [ProcurementRequestController::class, 'validateFinalSignature'])
                ->name('validate-final-signature');
        });

        Route::prefix('/{procurement}/comparisons')->name('comparisons.')->group(function () {
            Route::get('/',  [VendorComparisonController::class, 'index'])->name('index');
            Route::get('/print-evidence', [VendorComparisonController::class, 'printEvidence'])->name('print-evidence');
            Route::post('/evidence-order', [VendorComparisonController::class, 'reorderEvidence'])->name('evidence-order');

            Route::middleware(ScanProgressRedirect::class)->group(function () {
                Route::post('/', [VendorComparisonController::class, 'store'])->name('store');
                Route::post('/scan',          [VendorComparisonController::class, 'scanImage'])->name('scan');
                Route::post('/scan-monotaro', [VendorComparisonController::class, 'scanMonotaro'])->name('scan.monotaro');
                Route::post('/scan-others',   [VendorComparisonController::class, 'scanOthers'])->name('scan.others');
            });

            Route::patch('/{vendor}/select', [VendorComparisonController::class, 'selectVendor'])->name('select');
            Route::delete('/{vendor}', [VendorComparisonController::class, 'destroy'])->name('destroy');

            Route::get('/final-pr/create', [VendorComparisonController::class, 'createFinalPr'])->name('final-pr.create');
            Route::post('/final-pr/store', [VendorComparisonController::class, 'storeFinalPr'])->name('final-pr.store');
            Route::post('/final-pr/decision', [VendorComparisonController::class, 'decideFinalPr'])->name('final-pr.decision');

            Route::get('/final-pr/daily-recap', [ProcurementRequestController::class, 'dailyRecap'])
                ->name('final-pr.daily-recap');

            Route::middleware('role:Super Admin|Admin')->group(function () {
                Route::patch('/{vendor}/override-saw', [VendorComparisonController::class, 'overrideSawCandidate'])->name('override-saw');
                Route::patch('/update-final-number', [VendorComparisonController::class, 'updateFinalNumber'])->name('update-final-number');
                Route::patch('/fix-numbers', [VendorComparisonController::class, 'setFixNumbers'])->name('fix-numbers');
            });
        });

        Route::get('/{procurementRequest}/pdf-final',    [ProcurementRequestController::class, 'pdfFinal'])->name('pdf.final');
        Route::get('/{procurementRequest}/pdf',          [ProcurementRequestController::class, 'pdf'])->name('pdf');
        Route::get('/{procurementRequest}/print',        [ProcurementRequestController::class, 'print'])->name('print');
        Route::get('/{procurementRequest}/print-final',  [ProcurementRequestController::class, 'printFinal'])->name('print.final');
        Route::get('/{procurementRequest}/print-bundle', [ProcurementRequestController::class, 'printBundle'])->name('print.bundle');

        Route::patch('/{procurementRequest}/status', [ProcurementRequestController::class, 'updateStatus'])
            ->name('status')
            ->middleware('role:Super Admin|Admin');

        Route::get('/purchases',                       [PurchaseController::class, 'index'])->name('purchases.index');
        Route::get('/purchases/{purchase}',            [PurchaseController::class, 'show'])->name('purchases.show');
        Route::post('/purchases/{purchase}/receive',   [PurchaseController::class, 'receive'])->name('purchases.receive');
        Route::get('/{procurement}/purchases/create',  [PurchaseController::class, 'create'])->name('purchases.create');
        Route::post('/{procurement}/purchases',        [PurchaseController::class, 'store'])->name('purchases.store');

        Route::get('/{procurementRequest}',      [ProcurementRequestController::class, 'show'])->name('show');
        Route::get('/{procurementRequest}/edit', [ProcurementRequestController::class, 'edit'])->name('edit');
        Route::put('/{procurementRequest}',      [ProcurementRequestController::class, 'update'])->name('update');
        Route::delete('/{procurementRequest}',   [ProcurementRequestController::class, 'destroy'])->name('destroy');
    });

    /* ── REIMBURSEMENT ── */
    Route::get('reimbursement/{reimbursement}/print', [ReimbursementController::class, 'print'])->name('reimbursement.print');
    Route::get('reimbursement/{reimbursement}/pdf', [ReimbursementController::class, 'pdf'])->name('reimbursement.pdf');
    Route::resource('reimbursement', ReimbursementController::class);
    Route::post('reimbursement/{reimbursement}/approve', [ReimbursementController::class, 'approve'])->name('reimbursement.approve');

    /* ── REPORTS ── */
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/consumable-summary', [ReportController::class, 'consumableSummary'])
        ->name('reports.consumable-summary')
        ->middleware('role:Super Admin|Admin');
    Route::get('/reports/inventory-stock', [ReportController::class, 'inventoryStock'])
        ->name('reports.inventory-stock')
        ->middleware('role:Super Admin|Admin');

    Route::middleware(['role:Super Admin|Admin'])->group(function () {
        Route::post('/reports/consumable-summary/manual', [ReportController::class, 'storeManualConsumableSummary'])
            ->name('reports.consumable-summary.manual.store');
        Route::put('/reports/consumable-summary/manual/{manual}', [ReportController::class, 'updateManualConsumableSummary'])
            ->name('reports.consumable-summary.manual.update');
        Route::delete('/reports/consumable-summary/manual/{manual}', [ReportController::class, 'destroyManualConsumableSummary'])
            ->name('reports.consumable-summary.manual.destroy');
    });

    Route::get('/reports/outgoing-consumable', [ReportController::class, 'outgoingConsumable'])
        ->name('reports.outgoing-consumable');

    /* ── ALAT BANTU ── */
    Route::middleware(['role:Super Admin'])->group(function () {
        Route::prefix('debug-inspector')->name('debug.')->group(function () {
            Route::get('/', [DebugInspectorController::class, 'index'])->name('inspector');
            Route::post('/run', [DebugInspectorController::class, 'runRequest'])->name('run');
            Route::post('/clear-log', [DebugInspectorController::class, 'clearLog'])->name('clear-log');
        });

        Route::get('/clear-cache', function () {
            \Illuminate\Support\Facades\Artisan::call('route:clear');
            \Illuminate\Support\Facades\Artisan::call('config:clear');
            \Illuminate\Support\Facades\Artisan::call('view:clear');

            return 'Cache cleared successfully!';
        });
    });
});