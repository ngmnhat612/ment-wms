<?php

namespace App\Services\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait ChecksForeignKeyUsage
{
    protected function referencingTableLabels(): array
    {
        return [
            'products' => 'Vật tư',
            'stock_receipt_detail' => 'Chi tiết phiếu nhập kho',
            'stock_issue_detail' => 'Chi tiết phiếu xuất kho',
            'stock_in_request_detail' => 'Chi tiết yêu cầu nhập kho',
            'stock_out_request_detail' => 'Chi tiết yêu cầu xuất kho',
            'inventory_check_detail' => 'Chi tiết kiểm kê',
            'stock_adjustment_details' => 'Chi tiết điều chỉnh tồn kho',
            'putaway_rules' => 'Quy tắc gán vị trí',
            'reorder_rules' => 'Quy tắc tái đặt hàng',
            'warehouses' => 'Kho',
            'locations' => 'Vị trí',
            'employees' => 'Nhân viên',
            'accounts' => 'Tài khoản',
            'categories' => 'Danh mục',
            'stock_receipt' => 'Phiếu nhập kho',
            'stock_issue' => 'Phiếu xuất kho',
            'stocks' => 'Tồn kho',

        ];
    }

    protected function findUsages(string $table, string $column, int $id, array $ignoreTables = []): array
    {
        $foreignKeys = $this->referencingForeignKeys($table, $column);

        $labels = $this->referencingTableLabels();
        $usages = [];

        foreach ($foreignKeys as $fk) {
            if (in_array($fk->referencing_table, $ignoreTables, true)) {
                continue;
            }

            $exists = DB::table($fk->referencing_table)
                ->where($fk->referencing_column, $id)
                ->exists();

            if ($exists) {
                $usages[] = $labels[$fk->referencing_table] ?? $fk->referencing_table;
            }
        }

        return array_unique($usages);
    }

    private function referencingForeignKeys(string $table, string $column): array
    {
        if (DB::getDriverName() !== 'sqlite') {
            return DB::select('
                SELECT 
                    OBJECT_NAME(fk.parent_object_id) AS referencing_table,
                    COL_NAME(fc.parent_object_id, fc.parent_column_id) AS referencing_column
                FROM sys.foreign_keys fk
                INNER JOIN sys.foreign_key_columns fc 
                    ON fk.object_id = fc.constraint_object_id
                WHERE OBJECT_NAME(fk.referenced_object_id) = ?
                  AND COL_NAME(fc.referenced_object_id, fc.referenced_column_id) = ?
            ', [$table, $column]);
        }

        $foreignKeys = [];

        foreach (Schema::getTables() as $candidate) {
            foreach (Schema::getForeignKeys($candidate['name']) as $foreignKey) {
                if ($foreignKey['foreign_table'] === $table && $foreignKey['foreign_columns'] === [$column]) {
                    $foreignKeys[] = (object) [
                        'referencing_table' => $candidate['name'],
                        'referencing_column' => $foreignKey['columns'][0],
                    ];
                }
            }
        }

        return $foreignKeys;
    }

    protected function guardNotInUse(string $table, string $column, int $id, string $label, string $name, array $ignoreTables = []): void
    {
        $usages = $this->findUsages($table, $column, $id, $ignoreTables);

        if (! empty($usages)) {
            $places = implode(', ', $usages);
            throw new \RuntimeException(
                "Không thể xóa {$label} \"{$name}\" vì đang được sử dụng bởi: {$places}. ".
                'Vui lòng chuyển sang trạng thái Ngưng hoạt động thay vì xóa.'
            );
        }
    }
}
