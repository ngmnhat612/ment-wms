<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * FormRequest kiểm dữ liệu trước khi Controller gọi Gate, nên người không có
 * quyền gửi dữ liệu sai sẽ nhận lỗi nhập liệu thay vì 403. Middleware này kiểm
 * quyền trước; Policy trong Controller vẫn là nơi kiểm đầy đủ.
 *
 * Thêm route dùng FormRequest thì khai báo ở đây (PermissionBeforeValidationTest nhắc).
 */
class AuthorizeBeforeValidation
{
    /** @var array<string, string[]> tên route => quyền phải có đủ */
    public const PERMISSIONS = [
        'activity-log.index' => ['activity_log.view'],

        'master.uom.store' => ['uom.create'],
        'master.uom.update' => ['uom.edit'],
        'master.category.store' => ['category.create'],
        'master.category.update' => ['category.edit'],
        'master.supplier.store' => ['supplier.create'],
        'master.supplier.update' => ['supplier.edit'],
        'master.employee.store' => ['employee.create'],
        'master.employee.update' => ['employee.edit'],
        'master.employee.account.store' => ['account.create'],
        'master.employee.account.update' => ['account.edit'],
        'master.location.store' => ['location.create'],
        'master.location.update' => ['location.edit'],
        'master.product.store' => ['product.create'],
        'master.product.storeVariant' => ['product.create'],
        'master.product.update' => ['product.edit'],
        'master.reorder-rule.store' => ['reorder_rule.create'],
        'master.reorder-rule.update' => ['reorder_rule.edit'],
        'master.putaway-rule.store' => ['putaway_rule.create'],
        'master.putaway-rule.update' => ['putaway_rule.edit'],
        'master.warehouse.store' => ['warehouse.create'],
        'master.warehouse.update' => ['warehouse.edit'],
        'master.department.store' => ['department.create'],
        'master.department.update' => ['department.edit'],
        'master.sn.store' => ['project.create'],
        'master.sn.update' => ['project.edit'],

        'receipts.store' => ['receipt.create'],
        'receipts.update' => ['receipt.edit'],
        'issues.store' => ['issue.create'],
        'issues.update' => ['issue.edit'],

        'stock-in-requests.store' => ['stock_request.create'],
        'stock-in-requests.update' => ['stock_request.edit'],
        'stock-out-requests.store' => ['stock_request.create'],
        'stock-out-requests.update' => ['stock_request.edit'],

        'stocktakes.store' => ['stocktake.create'],
        'stocktakes.update' => ['stocktake.edit'],
        'stocktakes.assign-counter' => ['stocktake.manage'],
        'stocktakes.adjustment.store' => ['adjustment.create'],
        'stocktakes.adjustment.update' => ['adjustment.edit'],

        'reports.index' => ['report.view'],
        'reports.export' => ['report.export'],
        'reports.pdf' => ['report.export'],
        'reports.alerts.below_min' => ['report.view'],
        'reports.alerts.below_min.export' => ['report.view', 'report.export'],
        'reports.alerts.slow_moving' => ['report.view'],
        'reports.alerts.slow_moving.export' => ['report.view', 'report.export'],
        'reports.alerts.near_expiry' => ['report.view'],
        'reports.alerts.near_expiry.export' => ['report.view', 'report.export'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        // Chưa đăng nhập: để middleware auth chuyển hướng.
        if ($user = $request->user()) {
            foreach (self::PERMISSIONS[$request->route()?->getName()] ?? [] as $permission) {
                abort_if($user->cannot($permission), 403);
            }
        }

        return $next($request);
    }
}
