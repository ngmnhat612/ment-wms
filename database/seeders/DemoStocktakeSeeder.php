<?php

namespace Database\Seeders;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckType;
use App\Events\StockDocumentChanged;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\Stocktake\InventoryCheck;
use App\Services\Stocktake\InventoryCheckService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class DemoStocktakeSeeder extends Seeder
{
    public function run(InventoryCheckService $checks): void
    {
        if (app()->isProduction() && ! config('app.seed_demo', false)) {
            return;
        }

        $note = LotSerialSeeder::MARKER.' Kiểm kê Khu C có chênh lệch';

        if (InventoryCheck::where('note', $note)->exists()) {
            return;
        }

        $previousUser = Auth::user();
        Auth::setUser(Account::where('username', 'admin@warehouse.local')->firstOrFail());

        try {
            $differences = [
                Product::where('code', 'DEMO-KK1')->firstOrFail()->id => -3,
                Product::where('code', 'DEMO-KK2')->firstOrFail()->id => 2,
            ];

            Event::fakeFor(fn () => activity()->withoutLogs(fn () => DB::transaction(function () use ($checks, $note, $differences) {
                $warehouse = Warehouse::where('code', 'WH0001')->firstOrFail();
                $check = $checks->create([
                    'warehouse_id' => $warehouse->id,
                    'check_scope' => InventoryCheckScope::ByArea->value,
                    'check_type' => InventoryCheckType::Quantity->value,
                    'check_date' => now()->toDateString(),
                    'note' => $note,
                ], [Location::where('code', 'VT0003')->firstOrFail()->id]);

                $counterId = Employee::active()
                    ->whereHas('department', fn ($q) => $q->where('name', 'Kho'))
                    ->whereHas('warehouses', fn ($q) => $q->where('warehouses.id', $warehouse->id))
                    ->value('id');

                if ($counterId) {
                    $check->details()->update(['assignment_id' => $counterId]);
                }

                $checks->start($check);

                $checks->updateDetails($check, $check->details()->get()->map(fn ($detail) => [
                    'id' => $detail->id,
                    'actual_qty' => (float) $detail->system_qty + ($differences[$detail->product_id] ?? 0),
                ])->all());

                $checks->complete($check);
            })), [StockDocumentChanged::class]);
        } finally {
            if ($previousUser) {
                Auth::setUser($previousUser);
            } else {
                Auth::logout();
            }
        }
    }
}
