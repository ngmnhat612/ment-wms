<?php

use Illuminate\Support\Facades\Route;

// ── AUTH ──────────────────────────────────────────────────────────────────────
use App\Http\Controllers\Auth\AuthenticatedSessionController;

// ── CORE ──────────────────────────────────────────────────────────────────────
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportAlertController;

// ── MASTER DATA ───────────────────────────────────────────────────────────────
use App\Http\Controllers\Master\UomController;
use App\Http\Controllers\Master\CategoryController;
use App\Http\Controllers\Master\BrandController;
use App\Http\Controllers\Master\SupplierController;
use App\Http\Controllers\Master\EmployeeController;
use App\Http\Controllers\Master\AccountController;
use App\Http\Controllers\Master\WarehouseController;
use App\Http\Controllers\Master\WarehouseEmployeeController;
use App\Http\Controllers\Master\LocationController;
use App\Http\Controllers\Master\ProductController;
use App\Http\Controllers\Master\ReorderRuleController;
use App\Http\Controllers\Master\PutawayRuleController;
use App\Http\Controllers\Master\DepartmentController;
use App\Http\Controllers\Master\SnController;

// ── STOCK-MOVEMENT ────────────────────────────────────────────────────────────
use App\Http\Controllers\StockMovement\StockMovementController;
use App\Http\Controllers\StockMovement\StockReceiptController;
use App\Http\Controllers\StockMovement\StockIssueController;

// ── STOCK-REQUEST ─────────────────────────────────────────────────────────────
use App\Http\Controllers\StockRequest\StockRequestController;
use App\Http\Controllers\StockRequest\StockInRequestController;
use App\Http\Controllers\StockRequest\StockOutRequestController;

// ── STOCKTAKE ─────────────────────────────────────────────────────────────────
use App\Http\Controllers\Stocktake\InventoryCheckController;
use App\Http\Controllers\Stocktake\InventoryFreezeController;
use App\Http\Controllers\Stocktake\StockAdjustmentController;

// ── INVENTORY ─────────────────────────────────────────────────────────────────
use App\Http\Controllers\Inventory\InventoryController;
use App\Http\Controllers\Inventory\StockLedgerController;

// ─────────────────────────────────────────────────────────────────────────────

Route::get('/', fn() => redirect()->route('dashboard'));

Route::middleware('auth')->group(function () {

    // ── TRANG CHỦ & DASHBOARD ─────────────────────────────────────────────────
    Route::get('/home', [DashboardController::class, 'home'])->name('home');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ── Thông báo của chính mình ──
    Route::prefix('notifications')->name('notifications.')->controller(\App\Http\Controllers\NotificationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('read-all', 'readAll')->name('read-all');
        // whereUuid: cột id là uniqueidentifier trên SQL Server, chuỗi lạ sẽ lỗi 500.
        Route::post('{id}/read', 'read')->whereUuid('id')->name('read');
    });

    // ── A: Nhật ký hệ thống ──
    Route::get('activity-log', [ActivityLogController::class, 'index'])->name('activity-log.index');
    Route::get('activity-log/{activity}', [ActivityLogController::class, 'show'])
        ->whereNumber('activity')->name('activity-log.show');
    // ── /A ──

    // ── A: Phân quyền (chỉ Admin) ──
    Route::prefix('permissions')->name('permissions.')->controller(\App\Http\Controllers\PermissionController::class)->group(function () {
        Route::get('/', 'defaults')->name('defaults');
        Route::put('/', 'saveDefaults')->name('defaults.save');
        Route::get('accounts', 'accounts')->name('accounts');
        Route::get('accounts/{account}', 'account')->name('account');
        Route::put('accounts/{account}', 'saveAccount')->name('account.save');
        Route::delete('accounts/{account}', 'restoreAccount')->name('account.restore');
    });
    // ── /A ──

    // ── A: Profile routes ──
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // ── /A ──

    // ── MASTER DATA ───────────────────────────────────────────────────────────
    Route::prefix('master')->name('master.')->group(function () {

        // Đơn vị tính
        Route::get('uom/check-code', [UomController::class, 'checkCode'])
            ->name('uom.checkCode');
        Route::resource('uom', UomController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Danh mục vật tư
        Route::get('category/check-code', [CategoryController::class, 'checkCode'])
            ->name('category.checkCode');
        Route::resource('category', CategoryController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Nhà cung cấp
        Route::get('supplier/check-code', [SupplierController::class, 'checkCode'])
            ->name('supplier.checkCode');
        Route::resource('supplier', SupplierController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Nhân viên
        Route::get('employee/check-code', [EmployeeController::class, 'checkCode'])
            ->name('employee.checkCode');
        Route::resource('employee', EmployeeController::class)
            ->only(['index', 'store', 'update', 'destroy']);
        // Tài khoản đăng nhập của nhân viên
        Route::get('employee/account/check-username', [AccountController::class, 'checkUsername'])
            ->name('employee.account.checkUsername');
        Route::post('employee/{employee}/account', [AccountController::class, 'store'])
            ->name('employee.account.store');
        Route::put('employee/{employee}/account', [AccountController::class, 'update'])
            ->name('employee.account.update');
        Route::delete('employee/{employee}/account', [AccountController::class, 'destroy'])
            ->name('employee.account.destroy');

        // Vị trí
        Route::get('location/check-code', [LocationController::class, 'checkCode'])
            ->name('location.checkCode');
        Route::resource('location', LocationController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Vật tư
        Route::get('product/find', [ProductController::class, 'find'])
            ->name('product.find');
        Route::get('product/check-code', [ProductController::class, 'checkCode'])
            ->name('product.checkCode');
        Route::post('product/variant', [ProductController::class, 'storeVariant'])
            ->name('product.storeVariant');
        Route::resource('product', ProductController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Quy tắc tái đặt hàng
        Route::resource('reorder-rule', ReorderRuleController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Quy tắc tái đặt hàng
        Route::resource('putaway-rule', PutawayRuleController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Thương hiệu: tạm ẩn vì chưa sử dụng. Khi dùng lại thì bỏ comment ở đây
        // và mục menu "Thương hiệu" trong layouts/partials/sidebar.blade.php.
        // Route::get('brand/check-code', [BrandController::class, 'checkCode'])
        //     ->name('brand.checkCode');
        // Route::resource('brand', BrandController::class)
        //     ->only(['index', 'store', 'update', 'destroy']);

        // Kho
        Route::get('warehouse/check-code', [WarehouseController::class, 'checkCode'])
            ->name('warehouse.checkCode');
        Route::resource('warehouse', WarehouseController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Bộ phận
        Route::get('department/check-code', [DepartmentController::class, 'checkCode'])
            ->name('department.checkCode');
        Route::resource('department', DepartmentController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Dự án
        Route::get('sn/check-code', [SnController::class, 'checkCode'])
            ->name('sn.checkCode');
        Route::get('sn/{sn}/serials', [SnController::class, 'serials'])
            ->name('sn.serials');
        Route::resource('sn', SnController::class)
            ->only(['index', 'show', 'store', 'update', 'destroy']);
    });

    // ── NHẬP / XUẤT KHO (trang gộp) ─────────────────────────────────────────────
    Route::get('stock-movements', [StockMovementController::class, 'index'])
        ->name('stock-movements.index');

    // ── NHẬP KHO ─────────────────────────────────────────────────────────────
    Route::resource('receipts', StockReceiptController::class)->except(['index', 'destroy']);
    Route::get('receipts/{receipt}/print', [StockReceiptController::class, 'print'])
        ->name('receipts.print');
    Route::post('receipts/{receipt}/approve', [StockReceiptController::class, 'approve'])
        ->name('receipts.approve');
    Route::post('receipts/{receipt}/cancel', [StockReceiptController::class, 'cancel'])
        ->name('receipts.cancel');

    // ── XUẤT KHO ─────────────────────────────────────────────────────────────
    Route::get('issues/stock-locations/{product}', [StockIssueController::class, 'stockLocations'])
        ->name('issues.stock-locations');
    Route::resource('issues', StockIssueController::class)->except(['index', 'destroy']);
    Route::get('issues/{issue}/print', [StockIssueController::class, 'print'])
        ->name('issues.print');
    Route::post('issues/{issue}/complete', [StockIssueController::class, 'complete'])
        ->name('issues.complete');
    Route::post('issues/{issue}/cancel', [StockIssueController::class, 'cancel'])
        ->name('issues.cancel');

    // ── TỒN KHO ──────────────────────────────────────────────────────────────
    Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('inventory/lot-serials', [InventoryController::class, 'lotSerials'])->name('inventory.lotSerials');
    Route::post('inventory/update-location', [InventoryController::class, 'updateLocation'])->name('inventory.updateLocation');
    Route::get('inventory/ledger', [StockLedgerController::class, 'index'])->name('inventory.ledger');
    Route::get('inventory/ledger/export', [StockLedgerController::class, 'export'])->name('inventory.ledger.export');
    Route::get('inventory/ledger/{ledger}/serials', [StockLedgerController::class, 'serials'])
        ->whereNumber('ledger')->name('inventory.ledger.serials');

    // ── YÊU CẦU NHẬP / XUẤT KHO ──────────────────────────────────────────────
    Route::get('stock-requests', [StockRequestController::class, 'index'])
        ->name('stock-requests.index');

    // ── YÊU CẦU NHẬP KHO ─────────────────────────────────────────────────────
    Route::get('stock-in-requests/template', [StockInRequestController::class, 'template'])
        ->name('stock-in-requests.template');
    Route::post('stock-in-requests/import', [StockInRequestController::class, 'import'])
        ->name('stock-in-requests.import');
    Route::resource('stock-in-requests', StockInRequestController::class)->except(['index', 'destroy']);
    Route::post('stock-in-requests/{stock_in_request}/complete', [StockInRequestController::class, 'complete'])
        ->name('stock-in-requests.complete');
    Route::post('stock-in-requests/{stock_in_request}/cancel', [StockInRequestController::class, 'cancel'])
        ->name('stock-in-requests.cancel');

    // ── YÊU CẦU XUẤT KHO ─────────────────────────────────────────────────────
    Route::get('stock-out-requests/template', [StockOutRequestController::class, 'template'])
        ->name('stock-out-requests.template');
    Route::post('stock-out-requests/import', [StockOutRequestController::class, 'import'])
        ->name('stock-out-requests.import');
    Route::resource('stock-out-requests', StockOutRequestController::class)->except(['index', 'destroy']);
    Route::post('stock-out-requests/{stock_out_request}/complete', [StockOutRequestController::class, 'complete'])
        ->name('stock-out-requests.complete');
    Route::post('stock-out-requests/{stock_out_request}/cancel', [StockOutRequestController::class, 'cancel'])
        ->name('stock-out-requests.cancel');

    // ── KIỂM KÊ KHO ──────────────────────────────────────────────────────────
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

    // ── A: kiểm kê vận hành (A10) ──
    Route::get('stocktakes/{stocktake}/print', [InventoryCheckController::class, 'printSheet'])
        ->name('stocktakes.print');
    Route::get('stocktakes/{stocktake}/export-discrepancy', [InventoryCheckController::class, 'exportDiscrepancy'])
        ->name('stocktakes.export-discrepancy');
    // ── /A ──

    // ── PHIẾU ĐIỀU CHỈNH ──────────────────────────────────────────────────────
    // scopeBindings: phiếu điều chỉnh phải thuộc đúng kiểm kê trên URL, nếu không trả 404.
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

    // ── B: báo cáo cảnh báo ──
    Route::prefix('reports/alerts')->name('reports.alerts.')->controller(ReportAlertController::class)->group(function () {
        Route::get('below-min', 'belowMin')->name('below_min');
        Route::get('below-min/export', 'exportBelowMin')->name('below_min.export');
        Route::get('slow-moving', 'slowMoving')->name('slow_moving');
        Route::get('slow-moving/export', 'exportSlowMoving')->name('slow_moving.export');
        Route::get('near-expiry', 'nearExpiry')->name('near_expiry');
        Route::get('near-expiry/export', 'exportNearExpiry')->name('near_expiry.export');
    });
    // ── /B ──

    // ── B: báo cáo tổng hợp Nhập–Xuất–Tồn ──
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [ReportController::class, 'exportExcel'])->name('reports.export');
    Route::get('reports/pdf', [ReportController::class, 'exportPdf'])->name('reports.pdf');
    // ── /B ──

    Route::get('under-construction', fn() => view('under-construction'))
        ->name('under-construction');

    // Trang Design System sống — chỉ bật trong môi trường local
    if (app()->isLocal()) {
        Route::get('dev/design-system', fn () => view('dev.design-system'))
            ->name('dev.design-system');
    }

    // ── PENDING — trỏ tạm về under-construction ───────────────────────────────
    $pending = [
        // Nghiệp vụ kho
        // 'stocktakes.index'      => 'stocktakes',

        // Tồn kho


        // Báo cáo

        // Nhật ký
        // 'transaction-log.index' => 'transaction-log',
        // 'activity-log.index'    => 'activity-log',
    ];

    foreach ($pending as $name => $uri) {
        Route::get($uri, fn() => view('under-construction', ['feature' => $name]))
            ->name($name);
    }

});

require __DIR__ . '/auth.php';
