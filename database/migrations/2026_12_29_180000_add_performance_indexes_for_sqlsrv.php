<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'stocks' => [
            'idx_stocks_lot_id' => ['lot_id'],
            'idx_stocks_serial_id' => ['serial_id'],
            'idx_stocks_prod_loc_lot' => ['product_id', 'current_location_id', 'lot_id'],
        ],
        'lots' => [
            'idx_lots_expiry_date' => ['expiry_date'],
            'idx_lots_prod_lot_num' => ['product_id', 'lot_number'],
        ],
        'products' => [
            'idx_products_status_cat' => ['status', 'category_id'],
        ],
        'putaway_rules' => [
            'idx_putaway_wh_status' => ['warehouse_id', 'status'],
            'idx_putaway_product_id' => ['product_id'],
            'idx_putaway_category_id' => ['category_id'],
        ],
        'stock_receipt' => [
            'idx_receipt_status_created' => ['status', 'created_at'],
            'idx_receipt_in_req_id' => ['stock_in_request_id'],
        ],
        'stock_receipt_line' => [
            'idx_receipt_line_receipt_id' => ['stock_receipt_id'],
            'idx_receipt_line_sn_id' => ['sn_id'],
            'idx_receipt_line_product_id' => ['product_id'],
        ],
        'stock_receipt_detail' => [
            'idx_receipt_detail_line_id' => ['stock_receipt_line_id'],
            'idx_receipt_detail_lot_id' => ['lot_id'],
            'idx_receipt_detail_location_id' => ['location_id'],
        ],
        'stock_issue' => [
            'idx_issue_status_created' => ['status', 'created_at'],
            'idx_issue_out_req_id' => ['stock_out_request_id'],
        ],
        'stock_issue_line' => [
            'idx_issue_line_issue_id' => ['stock_issue_id'],
            'idx_issue_line_sn_id' => ['sn_id'],
            'idx_issue_line_product_id' => ['product_id'],
        ],
        'stock_issue_detail' => [
            'idx_issue_detail_line_id' => ['stock_issue_line_id'],
            'idx_issue_detail_lot_id' => ['lot_id'],
            'idx_issue_detail_location_id' => ['location_id'],
        ],
        'stock_in_request' => [
            'idx_in_req_status_created' => ['status', 'created_at'],
        ],
        'stock_in_request_detail' => [
            'idx_in_req_detail_req_id' => ['stock_in_request_id'],
        ],
        'stock_out_request' => [
            'idx_out_req_status_created' => ['status', 'created_at'],
        ],
        'stock_out_request_detail' => [
            'idx_out_req_detail_req_id' => ['stock_out_request_id'],
        ],
        'inventory_check' => [
            'idx_check_status_created' => ['status', 'created_at'],
        ],
        'inventory_check_detail' => [
            'idx_check_detail_check_id' => ['inventory_check_id'],
            'idx_check_detail_assign_id' => ['assignment_id'],
            'idx_check_detail_lock_adj_id' => ['locked_by_adjustment_id'],
        ],
        'stock_adjustment' => [
            'idx_adj_check_status' => ['check_id', 'status'],
        ],
        'stock_adjustment_details' => [
            'idx_adj_detail_adj_id' => ['stock_adjustment_id'],
            'idx_adj_detail_check_det_id' => ['check_detail_id'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach ($indexes as $indexName => $columns) {
                if (Schema::hasIndex($tableName, $indexName)) {
                    continue;
                }

                Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
                    $table->index($columns, $indexName);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach (array_keys($indexes) as $indexName) {
                if (! Schema::hasIndex($tableName, $indexName)) {
                    continue;
                }

                Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                    $table->dropIndex($indexName);
                });
            }
        }
    }
};
