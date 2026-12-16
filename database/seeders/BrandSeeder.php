<?php

namespace Database\Seeders;

use App\Enums\ActiveStatus;
use App\Models\Master\Brand;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Database\Seeder;

class BrandSeeder extends Seeder
{
    public function run(CodeGeneratorService $codes): void
    {
        foreach (['Schneider Electric', 'Omron', 'Mitsubishi Electric', 'Airtac', 'LM'] as $name) {
            if (Brand::where('name', $name)->exists()) {
                continue;
            }

            Brand::create([
                'code'   => $codes->generateCode('brands', 'code', 'TH', 4),
                'name'   => $name,
                'status' => ActiveStatus::Active->value,
            ]);
        }
    }
}
