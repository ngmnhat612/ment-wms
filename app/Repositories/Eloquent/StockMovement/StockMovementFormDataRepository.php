<?php

namespace App\Repositories\Eloquent\StockMovement;

use App\Enums\DocumentStatus;
use App\Enums\LocationType;
use App\Models\Inventory\Lot;
use App\Models\Master\Account;
use App\Models\Master\Brand;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\PutawayRule;
use App\Models\Master\Sn;
use App\Models\Master\Supplier;
use App\Models\Master\Uom;
use App\Models\Master\Warehouse;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Repositories\Contracts\StockMovement\StockMovementFormDataRepositoryInterface;
use Illuminate\Support\Collection;

class StockMovementFormDataRepository implements StockMovementFormDataRepositoryInterface
{
    public function activeProducts(): Collection
    {
        return Product::with('uom')->where('status', 1)->orderBy('code')->get();
    }

    public function receivingLocations(): Collection
    {
        return Location::where('type', 1)->orderBy('code')->get();
    }

    public function issuingLocations(): Collection
    {

        return Location::where('type', LocationType::Internal->value)->orderBy('code')->get();
    }

    public function activeEmployees(): Collection
    {
        $adminEmployeeIds = Account::role('Admin')->pluck('employee_id')->filter();

        return Employee::active()
            ->whereNotIn('id', $adminEmployeeIds)
            ->orderBy('name')
            ->get();
    }

    public function suppliers(): Collection
    {
        return Supplier::orderBy('name')->get();
    }

    public function brands(): Collection
    {
        return Brand::orderBy('name')->get();
    }

    public function uoms(): Collection
    {
        return Uom::orderBy('name')->get();
    }

    public function warehouses(): Collection
    {
        return Warehouse::orderBy('name')->get();
    }

    public function sns(): Collection
    {
        return Sn::orderBy('code')->get();
    }

    public function stockInRequests(): Collection
    {
        return StockInRequest::where('status', '!=', DocumentStatus::Cancelled)
            ->orderByDesc('id')
            ->get();
    }

    public function stockOutRequests(): Collection
    {
        return StockOutRequest::where('status', '!=', DocumentStatus::Cancelled)
            ->orderByDesc('id')
            ->get();
    }

    public function lotsInStockGroupedByProduct(): Collection
    {
        return Lot::inStock()
            ->select('id', 'product_id', 'lot_number', 'expiry_date')
            ->orderBy('lot_number')
            ->get()
            ->groupBy('product_id');
    }

    public function putawaySuggestions(): array
    {
        $rules = PutawayRule::active()
            ->whereNotNull('location_id')
            ->get(['product_id', 'category_id', 'location_id']);

        $byProduct = [];
        $byCategory = [];

        foreach ($rules as $rule) {
            if ($rule->product_id !== null && ! isset($byProduct[$rule->product_id])) {
                $byProduct[(int) $rule->product_id] = (int) $rule->location_id;
            } elseif ($rule->category_id !== null && ! isset($byCategory[$rule->category_id])) {
                $byCategory[(int) $rule->category_id] = (int) $rule->location_id;
            }
        }

        return [
            'by_product' => $byProduct,
            'by_category' => $byCategory,
        ];
    }
}
