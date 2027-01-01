<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Inventory\InventoryController;
use App\Http\Controllers\Inventory\StockLedgerController;
use App\Http\Controllers\Master\AccountController;
use App\Http\Controllers\Master\CategoryController;
use App\Http\Controllers\Master\DepartmentController;
use App\Http\Controllers\Master\EmployeeController;
use App\Http\Controllers\Master\LocationController;
use App\Http\Controllers\Master\ProductController;
use App\Http\Controllers\Master\PutawayRuleController;
use App\Http\Controllers\Master\ReorderRuleController;
use App\Http\Controllers\Master\SnController;
use App\Http\Controllers\Master\SupplierController;
use App\Http\Controllers\Master\UomController;
use App\Http\Controllers\Master\WarehouseController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportAlertController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StockMovement\StockIssueController;
use App\Http\Controllers\StockMovement\StockMovementController;
use App\Http\Controllers\StockMovement\StockReceiptController;
use App\Http\Controllers\StockRequest\StockInRequestController;
use App\Http\Controllers\StockRequest\StockOutRequestController;
use App\Http\Controllers\StockRequest\StockRequestController;
use App\Http\Controllers\Stocktake\InventoryCheckController;
use App\Http\Controllers\Stocktake\StockAdjustmentController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

Route::middleware('auth')->group(function () {

    Route::get('/home', [DashboardController::class, 'home'])->name('home');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('read-all', 'readAll')->name('read-all');

        Route::post('{id}/read', 'read')->whereUuid('id')->name('read');
    });

    Route::get('activity-log', [ActivityLogController::class, 'index'])->name('activity-log.index');
    Route::get('activity-log/{activity}', [ActivityLogController::class, 'show'])
        ->whereNumber('activity')->name('activity-log.show');

    Route::prefix('permissions')->name('permissions.')->controller(PermissionController::class)->group(function () {
        Route::get('/', 'defaults')->name('defaults');
        Route::put('/', 'saveDefaults')->name('defaults.save');
        Route::get('accounts', 'accounts')->name('accounts');
        Route::get('accounts/{account}', 'account')->name('account');
        Route::put('accounts/{account}', 'saveAccount')->name('account.save');
        Route::delete('accounts/{account}', 'restoreAccount')->name('account.restore');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::prefix('master')->name('master.')->group(function () {

        Route::get('uom/check-code', [UomController::class, 'checkCode'])
            ->name('uom.checkCode');
        Route::resource('uom', UomController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::get('category/check-code', [CategoryController::class, 'checkCode'])
            ->name('category.checkCode');
        Route::resource('category', CategoryController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::get('supplier/check-code', [SupplierController::class, 'checkCode'])
            ->name('supplier.checkCode');
        Route::resource('supplier', SupplierController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::get('employee/check-code', [EmployeeController::class, 'checkCode'])
            ->name('employee.checkCode');
        Route::resource('employee', EmployeeController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::get('employee/account/check-username', [AccountController::class, 'checkUsername'])
            ->name('employee.account.checkUsername');
        Route::post('employee/{employee}/account', [AccountController::class, 'store'])
            ->name('employee.account.store');
        Route::put('employee/{employee}/account', [AccountController::class, 'update'])
            ->name('employee.account.update');
        Route::delete('employee/{employee}/account', [AccountController::class, 'destroy'])
            ->name('employee.account.destroy');

        Route::get('location/check-code', [LocationController::class, 'checkCode'])
            ->name('location.checkCode');
        Route::resource('location', LocationController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::get('product/find', [ProductController::class, 'find'])
            ->name('product.find');
        Route::get('product/check-code', [ProductController::class, 'checkCode'])
            ->name('product.checkCode');
        Route::post('product/variant', [ProductController::class, 'storeVariant'])
            ->name('product.storeVariant');
        Route::resource('product', ProductController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::resource('reorder-rule', ReorderRuleController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::resource('putaway-rule', PutawayRuleController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::get('warehouse/check-code', [WarehouseController::class, 'checkCode'])
            ->name('warehouse.checkCode');
        Route::resource('warehouse', WarehouseController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::get('department/check-code', [DepartmentController::class, 'checkCode'])
            ->name('department.checkCode');
        Route::resource('department', DepartmentController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::get('sn/check-code', [SnController::class, 'checkCode'])
            ->name('sn.checkCode');
        Route::get('sn/{sn}/serials', [SnController::class, 'serials'])
            ->name('sn.serials');
        Route::resource('sn', SnController::class)
            ->only(['index', 'show', 'store', 'update', 'destroy']);
    });

    Route::get('stock-movements', [StockMovementController::class, 'index'])
        ->name('stock-movements.index');

    Route::resource('receipts', StockReceiptController::class)->except(['index', 'destroy']);
    Route::get('receipts/{receipt}/print', [StockReceiptController::class, 'print'])
        ->name('receipts.print');
    Route::post('receipts/{receipt}/approve', [StockReceiptController::class, 'approve'])
        ->name('receipts.approve');
    Route::post('receipts/{receipt}/cancel', [StockReceiptController::class, 'cancel'])
        ->name('receipts.cancel');

    Route::get('issues/stock-locations/{product}', [StockIssueController::class, 'stockLocations'])
        ->name('issues.stock-locations');
    Route::resource('issues', StockIssueController::class)->except(['index', 'destroy']);
    Route::get('issues/{issue}/print', [StockIssueController::class, 'print'])
        ->name('issues.print');
    Route::post('issues/{issue}/complete', [StockIssueController::class, 'complete'])
        ->name('issues.complete');
    Route::post('issues/{issue}/cancel', [StockIssueController::class, 'cancel'])
        ->name('issues.cancel');

    Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('inventory/lot-serials', [InventoryController::class, 'lotSerials'])->name('inventory.lotSerials');
    Route::post('inventory/update-location', [InventoryController::class, 'updateLocation'])->name('inventory.updateLocation');
    Route::get('inventory/ledger', [StockLedgerController::class, 'index'])->name('inventory.ledger');
    Route::get('inventory/ledger/export', [StockLedgerController::class, 'export'])
        ->middleware('throttle:60,1')
        ->name('inventory.ledger.export');
    Route::get('inventory/ledger/{ledger}/serials', [StockLedgerController::class, 'serials'])
        ->whereNumber('ledger')->name('inventory.ledger.serials');

    Route::get('stock-requests', [StockRequestController::class, 'index'])
        ->name('stock-requests.index');

    Route::get('stock-in-requests/template', [StockInRequestController::class, 'template'])
        ->name('stock-in-requests.template');
    Route::post('stock-in-requests/import', [StockInRequestController::class, 'import'])
        ->middleware('throttle:60,1')
        ->name('stock-in-requests.import');
    Route::resource('stock-in-requests', StockInRequestController::class)->except(['index', 'destroy']);
    Route::post('stock-in-requests/{stock_in_request}/complete', [StockInRequestController::class, 'complete'])
        ->name('stock-in-requests.complete');
    Route::post('stock-in-requests/{stock_in_request}/cancel', [StockInRequestController::class, 'cancel'])
        ->name('stock-in-requests.cancel');

    Route::get('stock-out-requests/stock-lots/{product}', [StockOutRequestController::class, 'stockLots'])
        ->name('stock-out-requests.stock-lots');
    Route::get('stock-out-requests/template', [StockOutRequestController::class, 'template'])
        ->name('stock-out-requests.template');
    Route::post('stock-out-requests/import', [StockOutRequestController::class, 'import'])
        ->middleware('throttle:60,1')
        ->name('stock-out-requests.import');
    Route::resource('stock-out-requests', StockOutRequestController::class)->except(['index', 'destroy']);
    Route::post('stock-out-requests/{stock_out_request}/complete', [StockOutRequestController::class, 'complete'])
        ->name('stock-out-requests.complete');
    Route::post('stock-out-requests/{stock_out_request}/cancel', [StockOutRequestController::class, 'cancel'])
        ->name('stock-out-requests.cancel');

    Route::resource('stocktakes', InventoryCheckController::class)->except(['destroy']);

    Route::post('stocktakes/{stocktake}/start', [InventoryCheckController::class, 'start'])
        ->name('stocktakes.start');
    Route::post('stocktakes/{stocktake}/complete', [InventoryCheckController::class, 'complete'])
        ->name('stocktakes.complete');
    Route::post('stocktakes/{stocktake}/cancel', [InventoryCheckController::class, 'cancel'])
        ->name('stocktakes.cancel');
    Route::put('stocktakes/{stocktake}/details', [InventoryCheckController::class, 'updateDetails'])
        ->name('stocktakes.details.update');
    Route::post('stocktakes/{stocktake}/assign-counter', [InventoryCheckController::class, 'assignCounter'])
        ->name('stocktakes.assign-counter');

    Route::get('stocktakes/{stocktake}/print', [InventoryCheckController::class, 'printSheet'])
        ->name('stocktakes.print');
    Route::get('stocktakes/{stocktake}/export-discrepancy', [InventoryCheckController::class, 'exportDiscrepancy'])
        ->middleware('throttle:60,1')
        ->name('stocktakes.export-discrepancy');

    Route::scopeBindings()->group(function () {
        Route::get('stocktakes/{stocktake}/adjustment/create', [StockAdjustmentController::class, 'create'])
            ->name('stocktakes.adjustment.create');
        Route::post('stocktakes/{stocktake}/adjustment', [StockAdjustmentController::class, 'store'])
            ->name('stocktakes.adjustment.store');
        Route::get('stocktakes/{stocktake}/adjustment/{adjustment}/edit', [StockAdjustmentController::class, 'edit'])
            ->name('stocktakes.adjustment.edit');
        Route::put('stocktakes/{stocktake}/adjustment/{adjustment}', [StockAdjustmentController::class, 'update'])
            ->name('stocktakes.adjustment.update');
        Route::get('stocktakes/{stocktake}/adjustment/{adjustment}', [StockAdjustmentController::class, 'show'])
            ->name('stocktakes.adjustment.show');
        Route::post('stocktakes/{stocktake}/adjustment/{adjustment}/complete', [StockAdjustmentController::class, 'complete'])
            ->name('stocktakes.adjustment.complete');
        Route::post('stocktakes/{stocktake}/adjustment/{adjustment}/cancel', [StockAdjustmentController::class, 'cancel'])
            ->name('stocktakes.adjustment.cancel');
    });

    Route::prefix('reports/alerts')->name('reports.alerts.')->controller(ReportAlertController::class)->group(function () {
        Route::get('below-min', 'belowMin')->name('below_min');
        Route::get('below-min/export', 'exportBelowMin')->middleware('throttle:60,1')->name('below_min.export');
        Route::get('below-min/pdf', 'pdfBelowMin')->middleware('throttle:60,1')->name('below_min.pdf');
        Route::get('slow-moving', 'slowMoving')->name('slow_moving');
        Route::get('slow-moving/export', 'exportSlowMoving')->middleware('throttle:60,1')->name('slow_moving.export');
        Route::get('slow-moving/pdf', 'pdfSlowMoving')->middleware('throttle:60,1')->name('slow_moving.pdf');
        Route::get('near-expiry', 'nearExpiry')->name('near_expiry');
        Route::get('near-expiry/export', 'exportNearExpiry')->middleware('throttle:60,1')->name('near_expiry.export');
        Route::get('near-expiry/pdf', 'pdfNearExpiry')->middleware('throttle:60,1')->name('near_expiry.pdf');
    });

    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [ReportController::class, 'exportExcel'])->middleware('throttle:60,1')->name('reports.export');
    Route::get('reports/pdf', [ReportController::class, 'exportPdf'])->middleware('throttle:60,1')->name('reports.pdf');

    if (app()->isLocal()) {
        Route::get('dev/design-system', fn () => view('dev.design-system'))
            ->name('dev.design-system');
    }
});

require __DIR__.'/auth.php';
