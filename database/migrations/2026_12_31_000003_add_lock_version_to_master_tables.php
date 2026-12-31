<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'uoms',
        'categories',
        'brands',
        'products',
        'suppliers',
        'departments',
        'employees',
        'accounts',
        'warehouses',
        'locations',
        'warehouse_employees',
        'reorder_rules',
        'putaway_rules',
        'sns',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedInteger('lock_version')->default(1);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('lock_version');
            });
        }
    }
};
