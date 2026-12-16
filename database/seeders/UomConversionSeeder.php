<?php

namespace Database\Seeders;

use App\Enums\ActiveStatus;
use App\Models\Master\Uom;
use App\Models\Master\UomConversion;
use Illuminate\Database\Seeder;

class UomConversionSeeder extends Seeder
{
    public function run(): void
    {
        // [nguồn, đích, hệ số]: 1 nguồn = hệ số đích
        $conversions = [
            ['HOP', 'PCS', 100],
            ['THUNG', 'HOP', 10],
            ['M', 'CM', 100],
            ['KG', 'G', 1000],
        ];

        foreach ($conversions as [$fromCode, $toCode, $factor]) {
            $from = Uom::where('code', $fromCode)->firstOrFail()->id;
            $to   = Uom::where('code', $toCode)->firstOrFail()->id;

            // Bỏ qua nếu đã có cặp này hoặc chiều ngược (cùng quy tắc với UomConversionService)
            $exists = UomConversion::whereIn('from_uom_id', [$from, $to])
                ->whereIn('to_uom_id', [$from, $to])
                ->exists();

            if ($exists) {
                continue;
            }

            UomConversion::create([
                'from_uom_id' => $from,
                'to_uom_id'   => $to,
                'factor'      => $factor,
                'status'      => ActiveStatus::Active->value,
            ]);
        }
    }
}
