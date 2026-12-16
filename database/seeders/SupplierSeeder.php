<?php

namespace Database\Seeders;

use App\Enums\ActiveStatus;
use App\Models\Master\Supplier;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    public function run(CodeGeneratorService $codes): void
    {
        // Dữ liệu giả, chỉ dùng để demo
        $suppliers = [
            ['name' => 'Công ty TNHH Thiết bị điện Minh Phát', 'email' => 'lienhe@minhphat.example', 'address' => 'Đà Nẵng'],
            ['name' => 'Công ty CP Cơ khí Tân Tiến',           'email' => 'lienhe@tantien.example',  'address' => 'TP. Hồ Chí Minh'],
            ['name' => 'Công ty TNHH Khí nén Việt',            'email' => 'lienhe@khinenviet.example', 'address' => 'Hà Nội'],
        ];

        foreach ($suppliers as $supplier) {
            if (Supplier::where('name', $supplier['name'])->exists()) {
                continue;
            }

            Supplier::create($supplier + [
                'code'   => $codes->generateCode('suppliers', 'code', 'NCC', 4),
                'status' => ActiveStatus::Active->value,
            ]);
        }
    }
}
