<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UomSeeder extends Seeder
{
    public function run(): void
    {
        $uoms = [
            'PCS'   => 'pcs',
            'HOP'   => 'Hộp',
            'THUNG' => 'Thùng',
            'M'     => 'Mét',
            'CM'    => 'Centimét',
            'KG'    => 'Kilôgam',
            'G'     => 'Gam',
        ];

        foreach ($uoms as $code => $name) {
            if (DB::table('uoms')->where('code', $code)->exists()) {
                continue;
            }

            DB::table('uoms')->insert(['code' => $code, 'name' => $name, 'status' => 1]);
        }
    }
}