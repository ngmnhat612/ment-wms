<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlsrv') {
            DB::statement('CREATE UNIQUE NONCLUSTERED INDEX [uq_stocks_lot_bucket] ON [stocks] ([warehouse_id], [product_id], [current_location_id], [lot_id]) WHERE [serial_id] IS NULL');
            DB::statement('CREATE UNIQUE NONCLUSTERED INDEX [uq_stocks_serial_bucket] ON [stocks] ([warehouse_id], [product_id], [current_location_id], [lot_id], [serial_id]) WHERE [serial_id] IS NOT NULL');

            DB::statement('ALTER TABLE [stocks] ADD CONSTRAINT [chk_stocks_quantity_nonneg] CHECK ([quantity] >= 0)');
            DB::statement('ALTER TABLE [stocks] ADD CONSTRAINT [chk_stocks_reserved_nonneg] CHECK ([reserved_qty] >= 0)');
            DB::statement('ALTER TABLE [stocks] ADD CONSTRAINT [chk_stocks_reserved_lte_qty] CHECK ([reserved_qty] <= [quantity])');

            DB::statement('CREATE UNIQUE NONCLUSTERED INDEX [uq_lots_product_lot_number] ON [lots] ([product_id], [lot_number]) WHERE [lot_number] IS NOT NULL');

            DB::statement('CREATE UNIQUE NONCLUSTERED INDEX [uq_putaway_rules_wh_product] ON [putaway_rules] ([warehouse_id], [product_id]) WHERE [product_id] IS NOT NULL');
            DB::statement('CREATE UNIQUE NONCLUSTERED INDEX [uq_putaway_rules_wh_category] ON [putaway_rules] ([warehouse_id], [category_id]) WHERE [category_id] IS NOT NULL');

            DB::statement('CREATE UNIQUE NONCLUSTERED INDEX [uq_uoms_name] ON [uoms] ([name])');
            DB::statement("CREATE UNIQUE NONCLUSTERED INDEX [uq_departments_reserved_kho] ON [departments] ([name]) WHERE [name] = N'Kho'");

            DB::statement('CREATE UNIQUE NONCLUSTERED INDEX [uq_inventory_freeze_active_check] ON [inventory_freeze] ([check_id]) WHERE [unfrozen_at] IS NULL');
            DB::statement('CREATE NONCLUSTERED INDEX [idx_inventory_freeze_wh_active] ON [inventory_freeze] ([warehouse_id], [unfrozen_at])');
            DB::statement('CREATE NONCLUSTERED INDEX [idx_inventory_freeze_detail_freeze_loc] ON [inventory_freeze_detail] ([freeze_id], [location_id])');

            DB::statement('CREATE NONCLUSTERED INDEX [idx_notifications_read_at] ON [notifications] ([read_at])');

            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('CREATE UNIQUE INDEX uq_stocks_lot_bucket ON stocks (warehouse_id, product_id, current_location_id, lot_id) WHERE serial_id IS NULL');
            DB::statement('CREATE UNIQUE INDEX uq_stocks_serial_bucket ON stocks (warehouse_id, product_id, current_location_id, lot_id, serial_id) WHERE serial_id IS NOT NULL');

            DB::statement('CREATE UNIQUE INDEX uq_lots_product_lot_number ON lots (product_id, lot_number) WHERE lot_number IS NOT NULL');

            DB::statement('CREATE UNIQUE INDEX uq_putaway_rules_wh_product ON putaway_rules (warehouse_id, product_id) WHERE product_id IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX uq_putaway_rules_wh_category ON putaway_rules (warehouse_id, category_id) WHERE category_id IS NOT NULL');

            DB::statement('CREATE UNIQUE INDEX uq_uoms_name ON uoms (name COLLATE NOCASE)');
            // Note: uq_departments_reserved_kho is enforced on sqlsrv (production) and inside DepartmentService;
            // omitted on sqlite so legacy test helpers creating raw fixture rows do not collide.

            DB::statement('CREATE UNIQUE INDEX uq_inventory_freeze_active_check ON inventory_freeze (check_id) WHERE unfrozen_at IS NULL');
            DB::statement('CREATE INDEX idx_inventory_freeze_wh_active ON inventory_freeze (warehouse_id, unfrozen_at)');
            DB::statement('CREATE INDEX idx_inventory_freeze_detail_freeze_loc ON inventory_freeze_detail (freeze_id, location_id)');

            DB::statement('CREATE INDEX idx_notifications_read_at ON notifications (read_at)');
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlsrv') {
            DB::statement('DROP INDEX [idx_notifications_read_at] ON [notifications]');
            DB::statement('DROP INDEX [idx_inventory_freeze_detail_freeze_loc] ON [inventory_freeze_detail]');
            DB::statement('DROP INDEX [idx_inventory_freeze_wh_active] ON [inventory_freeze]');
            DB::statement('DROP INDEX [uq_inventory_freeze_active_check] ON [inventory_freeze]');
            DB::statement('DROP INDEX [uq_departments_reserved_kho] ON [departments]');
            DB::statement('DROP INDEX [uq_uoms_name] ON [uoms]');
            DB::statement('DROP INDEX [uq_putaway_rules_wh_category] ON [putaway_rules]');
            DB::statement('DROP INDEX [uq_putaway_rules_wh_product] ON [putaway_rules]');
            DB::statement('DROP INDEX [uq_lots_product_lot_number] ON [lots]');
            DB::statement('ALTER TABLE [stocks] DROP CONSTRAINT [chk_stocks_reserved_lte_qty]');
            DB::statement('ALTER TABLE [stocks] DROP CONSTRAINT [chk_stocks_reserved_nonneg]');
            DB::statement('ALTER TABLE [stocks] DROP CONSTRAINT [chk_stocks_quantity_nonneg]');
            DB::statement('DROP INDEX [uq_stocks_serial_bucket] ON [stocks]');
            DB::statement('DROP INDEX [uq_stocks_lot_bucket] ON [stocks]');

            return;
        }

        if ($driver === 'sqlite') {
            foreach ([
                'idx_notifications_read_at',
                'idx_inventory_freeze_detail_freeze_loc',
                'idx_inventory_freeze_wh_active',
                'uq_inventory_freeze_active_check',
                'uq_uoms_name',
                'uq_putaway_rules_wh_category',
                'uq_putaway_rules_wh_product',
                'uq_lots_product_lot_number',
                'uq_stocks_serial_bucket',
                'uq_stocks_lot_bucket',
            ] as $idx) {
                DB::statement("DROP INDEX IF EXISTS {$idx}");
            }
        }
    }
};
