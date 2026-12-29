<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Category;
use App\Models\Master\Product;
use App\Repositories\Contracts\Master\ProductRepositoryInterface;
use App\Repositories\Contracts\Master\UomRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductService
{
    use ChecksForeignKeyUsage;

    public function __construct(
        protected ProductRepositoryInterface $productRepository,
        protected UomRepositoryInterface $uomRepository,
        protected CodeGeneratorService $codeGeneratorService,
        protected ReorderRuleService $reorderRuleService,
        protected PutawayRuleService $putawayRuleService,
    ) {}

    public function search(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->productRepository->search($filters, $perPage);
    }

    public function totalCount(): int
    {
        return $this->productRepository->totalCount();
    }

    public function activeCount(): int
    {
        return $this->productRepository->activeCount();
    }

    public function activeInternalLocations(): Collection
    {
        return $this->putawayRuleService->activeInternalLocations();
    }

    public function create(array $data, ?UploadedFile $image = null): Product
    {
        $data = $this->resolveUom($data);

        if (empty($data['code'])) {
            $category = Category::findOrFail($data['category_id']);
            $prefix = strtoupper(substr($category->code, 0, 2));
            $data['code'] = $this->codeGeneratorService->generateCode('products', 'code', $prefix);
        } else {
            $data['code'] = strtoupper(trim($data['code']));
        }

        if ($image) {
            $data['image_path'] = $this->storeImage($image, $data['name'], $data['code']);
        }

        $product = $this->productRepository->create($data);

        $this->reorderRuleService->syncForNewProduct(
            $product->id,
            $this->reorderRuleService->defaultWarehouseId(),
            (int) ($data['min_qty'] ?? 0),
            (int) ($data['max_qty'] ?? 0),
        );

        $this->putawayRuleService->syncForNewProduct(
            $product->id,
            isset($data['category_id']) ? (int) $data['category_id'] : null,
            $this->reorderRuleService->defaultWarehouseId(),
            isset($data['location_id']) ? (int) $data['location_id'] : null,
        );

        return $product;
    }

    public function createVariant(array $data, ?UploadedFile $image = null): Product
    {
        $parent = Product::where('code', strtoupper(trim($data['parent_code'])))->firstOrFail();

        $data['code'] = empty($data['code'])
            ? $this->codeGeneratorService->generateVariantCode($parent->code)
            : strtoupper(trim($data['code']));

        $data['parent_id'] = $parent->id;
        $data['category_id'] = $parent->category_id;
        $data['uom_id'] = $parent->uom_id;
        $data['tracking_type'] = $parent->tracking_type->value;
        $data['stock_rotation'] = $parent->stock_rotation->value;
        $data['alert_before_expiry'] = $parent->alert_before_expiry;

        if ($image) {
            $data['image_path'] = $this->storeImage($image, $data['name'], $data['code']);
        } else {

            $data['image_path'] = $parent->image_path;
        }

        unset($data['parent_code']);

        $variant = $this->productRepository->create($data);

        $this->deactivateFamily($parent, $variant->id);

        $this->reorderRuleService->syncForNewProduct(
            $variant->id,
            $this->reorderRuleService->defaultWarehouseId(),
            (int) ($data['min_qty'] ?? 0),
            (int) ($data['max_qty'] ?? 0),
        );

        $this->putawayRuleService->syncForNewProduct(
            $variant->id,
            (int) $data['category_id'],
            $this->reorderRuleService->defaultWarehouseId(),
            isset($data['location_id']) ? (int) $data['location_id'] : null,
        );

        return $variant;
    }

    public function update(Product $product, array $data, ?UploadedFile $image = null, bool $removeImage = false): void
    {
        $data = $this->resolveUom($data);

        unset($data['code'], $data['barcode']);

        if ($image) {
            $this->deleteImage($product->image_path);
            $data['image_path'] = $this->storeImage($image, $data['name'], $product->code);
        }

        if ($removeImage) {
            $this->deleteImage($product->image_path);
            $data['image_path'] = null;
        }

        $this->productRepository->update($product, $data);

        $this->reorderRuleService->syncForProduct(
            $product->id,
            $this->reorderRuleService->defaultWarehouseId(),
            (int) ($data['min_qty'] ?? 0),
            (int) ($data['max_qty'] ?? 0),
        );

        $this->putawayRuleService->syncForProduct(
            $product->id,
            $this->reorderRuleService->defaultWarehouseId(),
            isset($data['location_id']) ? (int) $data['location_id'] : null,
        );
    }

    public function delete(Product $product): void
    {
        $this->guardNotInUse(
            'products',
            'id',
            $product->id,
            'Vật tư',
            $product->name,
            ignoreTables: ['reorder_rules', 'putaway_rules'],
        );

        $this->reorderRuleService->deleteForProduct($product->id);
        $this->putawayRuleService->deleteForProduct($product->id);

        $this->deleteImage($product->image_path);

        $this->productRepository->delete($product);
    }

    public function generateUniqueBarcode(): string
    {
        do {
            $twelveDigits = '200'.str_pad(random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
            $barcode = $this->appendEan13Check($twelveDigits);
        } while ($this->productRepository->barcodeExists($barcode));

        return $barcode;
    }

    private function resolveUom(array $data): array
    {
        if (array_key_exists('uom_name', $data)) {
            $uomName = trim((string) $data['uom_name']);
            unset($data['uom_name']);

            if ($uomName !== '') {
                $data['uom_id'] = $this->uomRepository->findOrCreateByName($uomName)->id;
            }
        }

        return $data;
    }

    private function storeImage(UploadedFile $file, string $productName, string $productCode): string
    {
        $extension = $file->getClientOriginalExtension();
        $slug = Str::slug($productName);
        $filename = $slug.'_'.strtoupper($productCode).'.'.$extension;

        return $file->storeAs('products', $filename, 'public');
    }

    private function deleteImage(?string $imagePath): void
    {
        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }
    }

    private function appendEan13Check(string $twelveDigits): string
    {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $digit = (int) $twelveDigits[$i];
            $sum += ($i % 2 === 0) ? $digit * 1 : $digit * 3;
        }
        $check = (10 - ($sum % 10)) % 10;

        return $twelveDigits.$check;
    }

    public function allRootActive(): Collection
    {
        return $this->productRepository->allRootActive();
    }

    public function findRootByCode(string $code): ?Product
    {
        return $this->productRepository->findRootByCode($code);
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->productRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }

    private function deactivateFamily(Product $parent, int $excludeId): void
    {

        $root = $parent;
        while ($root->parent_id) {
            $root = Product::find($root->parent_id);
        }

        $familyIds = Product::where(function ($q) use ($root) {
            $q->where('id', $root->id)
                ->orWhere('code', 'like', $root->code.'.%');
        })
            ->where('id', '!=', $excludeId)
            ->pluck('id');

        if ($familyIds->isNotEmpty()) {
            Product::whereIn('id', $familyIds)
                ->update(['status' => ActiveStatus::Inactive->value]);
        }
    }
}
