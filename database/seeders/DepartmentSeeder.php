<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            ['code' => 'BP0001', 'name' => 'Kho'],
            ['code' => 'BP0002', 'name' => 'Cung ứng'],
            ['code' => 'BP0003', 'name' => 'Điện'],
        ];

        foreach ($departments as $dept) {
            $existingByName = DB::table('departments')->where('name', $dept['name'])->first();
            if ($existingByName && $existingByName->code !== $dept['code']) {
                DB::table('departments')->where('id', $existingByName->id)->update(['status' => 1]);

                continue;
            }

            DB::table('departments')->updateOrInsert(
                ['code' => $dept['code']],
                ['name' => $dept['name'], 'status' => 1],
            );
        }
    }
}
