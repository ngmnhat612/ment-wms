<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([

            RoleSeeder::class,

            DepartmentSeeder::class,

            PermissionCatalogSeeder::class,

            WarehouseSeeder::class,

            EmployeeSeeder::class,

            AccountSeeder::class,

            WarehouseEmployeeSeeder::class,

            CategorySeeder::class,

            UomSeeder::class,

            ProductSeeder::class,

            SnSeeder::class,

            LocationSeeder::class,

            BrandSeeder::class,
            SupplierSeeder::class,
        ]);

        if (! app()->isProduction() || config('app.seed_demo', false)) {
            $this->call([
                LotSerialSeeder::class,
                ReorderRuleSeeder::class,
                DemoStocktakeSeeder::class,
                DemoWorkflowSeeder::class,
            ]);
        }
    }
}
