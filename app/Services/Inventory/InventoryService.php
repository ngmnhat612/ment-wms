<?php

namespace App\Services\Inventory;

use App\Events\StockLocationUpdated;
use App\Repositories\Contracts\Inventory\StockRepositoryInterface;
use App\Repositories\Contracts\Master\CategoryRepositoryInterface;
use App\Repositories\Contracts\Master\LocationRepositoryInterface;
use App\Repositories\Contracts\Master\ProductRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(
        private readonly StockRepositoryInterface $stockRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly LocationRepositoryInterface $locationRepository,
        private readonly StockService $stockService,
    ) {}

    public function getStockList(array $filters): array
    {
        $showVirtual = (bool) ($filters['show_virtual'] ?? false);

        $kpi = $this->stockRepository->kpiSummary($showVirtual);
        $totals = $this->stockRepository->filteredTotals($filters);
        $stocks = $this->stockRepository->searchStockList($filters);

        return [
            'stocks' => $stocks,
            'totalSkuCount' => $kpi['totalSkuCount'],
            'totalQty' => $kpi['totalQty'],
            'reservedQty' => $kpi['reservedQty'],
            'quarantineCount' => $kpi['quarantineCount'],
            'filteredTotalQuantity' => $totals['quantity'],
            'filteredTotalReservedQty' => $totals['reserved_qty'],
            'filteredTotalAvailableQty' => $totals['available_qty'],
        ];
    }

    public function getFilterOptions(): array
    {
        return [
            'categories' => $this->categoryRepository->allOrdered(),
            'products' => $this->productRepository->allOrdered(),

            'locations' => $this->locationRepository->allInternalOrdered(),
        ];
    }

    public function getLotSerials(int $productId, int $locationId, ?int $lotId): Collection
    {
        return $this->stockRepository->lotSerialsAt($productId, $locationId, $lotId);
    }

    public function updateLocation(array $data): void
    {
        $productId = (int) $data['product_id'];
        $lotId = (int) $data['lot_id'];
        $fromLocationId = (int) $data['from_location_id'];
        $toLocationId = (int) $data['to_location_id'];

        try {
            $affected = $this->stockService->relocate([
                'product_id' => $productId,
                'lot_id' => $lotId,
                'from_location_id' => $fromLocationId,
                'to_location_id' => $toLocationId,
            ]);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages([
                'to_location_id' => $e->getMessage(),
            ]);
        }

        event(new StockLocationUpdated($productId, $lotId, $fromLocationId, $toLocationId, $affected));
    }
}
