<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Category;
use App\Models\Master\Product;
use App\Repositories\Contracts\Master\ProductRepositoryInterface;
use App\Repositories\Contracts\Master\UomRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProductService
{
    use ChecksForeignKeyUsage;
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        protected ProductRepositoryInterface $productRepository,
        protected UomRepositoryInterface $uomRepository,
        protected CodeGeneratorService $codeGeneratorService,
        protected ReorderRuleService $reorderRuleService,
        protected PutawayRuleService $putawayRuleService,
        protected ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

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
        $storedImagePath = null;

        try {
            return $this->runMasterTransaction(function () use ($data, $image, &$storedImagePath) {
                if ($this->hasDatabase() && ! empty($data['category_id'])) {
                    $this->locks()->lockCategories([(int) $data['category_id']]);
                }

                $data = $this->resolveUom($data);

                if (empty($data['code'])) {
                    $category = Category::findOrFail($data['category_id']);
                    $prefix = strtoupper(substr($category->code, 0, 2));
                    $data['code'] = $this->codeGeneratorService->generateCode('products', 'code', $prefix);
                } else {
                    $data['code'] = strtoupper(trim($data['code']));
                }

                if ($image) {
                    $storedImagePath = $this->storeImage($image, $data['name'], $data['code']);
                    $data['image_path'] = $storedImagePath;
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
            });
        } catch (Throwable $e) {
            if ($storedImagePath !== null) {
                $this->deleteImageFile($storedImagePath);
            }
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã vật tư đã tồn tại.');
            }
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException('Danh mục hoặc đơn vị tính không còn tồn tại.');
            }

            throw $e;
        }
    }

    public function createVariant(array $data, ?UploadedFile $image = null): Product
    {
        $storedImagePath = null;

        try {
            return $this->runMasterTransaction(function () use ($data, $image, &$storedImagePath) {
                $parent = Product::where('code', strtoupper(trim($data['parent_code'])))->firstOrFail();

                // Find root product and lock it FIRST to serialize concurrent variant creation (fixes RC-15!)
                $root = $this->findRootProduct($parent);
                $this->locks()->lockProducts([$root->id]);

                $parent->refresh();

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
                    $storedImagePath = $this->storeImage($image, $data['name'], $data['code']);
                    $data['image_path'] = $storedImagePath;
                } else {
                    $data['image_path'] = $parent->image_path;
                }

                unset($data['parent_code']);

                $variant = $this->productRepository->create($data);

                $this->deactivateFamily($root, $variant->id);

                $this->reorderRuleService->syncForNewProduct(
                    $variant->id,
                    $this->reorderRuleService->defaultWarehouseId(),
                    (int) ($data['min_qty'] ?? 0),
                    (int) ($data['max_qty'] ?? 0),
                );

                $this->putawayRuleService->syncForNewProduct(
                    $variant->id,
                    $data['category_id'] !== null ? (int) $data['category_id'] : null,
                    $this->reorderRuleService->defaultWarehouseId(),
                    isset($data['location_id']) ? (int) $data['location_id'] : null,
                );

                return $variant;
            });
        } catch (Throwable $e) {
            if ($storedImagePath !== null) {
                $this->deleteImageFile($storedImagePath);
            }
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã biến thể đã tồn tại.');
            }

            throw $e;
        }
    }

    public function update(Product $product, array $data, ?UploadedFile $image = null, bool $removeImage = false, ?int $expectedVersion = null): void
    {
        $storedImagePath = null;
        $oldImageToDelete = null;

        try {
            $this->runMasterTransaction(function () use ($product, $data, $image, $removeImage, $expectedVersion, &$storedImagePath, &$oldImageToDelete) {
                if ($this->hasDatabase() && $product->exists) {
                    $this->locks()->lockProducts([$product->id]);
                }
                $locked = $this->lockAndAssertVersion(
                    $product,
                    $expectedVersion,
                    'Vật tư vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );
                $target = $locked ?? $product;

                $data = $this->resolveUom($data);
                unset($data['code'], $data['barcode']);

                if ($image) {
                    $oldImageToDelete = $target->image_path;
                    $storedImagePath = $this->storeImage($image, $data['name'], $target->code);
                    $data['image_path'] = $storedImagePath;
                } elseif ($removeImage) {
                    $oldImageToDelete = $target->image_path;
                    $data['image_path'] = null;
                }

                $this->productRepository->update($product, $data);
                $this->bumpLockVersion($locked);

                $this->reorderRuleService->syncForProduct(
                    $target->id,
                    $this->reorderRuleService->defaultWarehouseId(),
                    (int) ($data['min_qty'] ?? 0),
                    (int) ($data['max_qty'] ?? 0),
                );

                $this->putawayRuleService->syncForProduct(
                    $target->id,
                    $this->reorderRuleService->defaultWarehouseId(),
                    isset($data['location_id']) ? (int) $data['location_id'] : null,
                );
            });
        } catch (Throwable $e) {
            if ($storedImagePath !== null) {
                $this->deleteImageFile($storedImagePath);
            }
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException('Danh mục hoặc đơn vị tính không còn tồn tại.');
            }

            throw $e;
        }

        // Delete old image ONLY after DB commit AND only if no other product shares the file (RC-15)
        if ($oldImageToDelete && $oldImageToDelete !== $storedImagePath) {
            $this->deleteImageIfUnshared($oldImageToDelete);
        }
    }

    public function delete(Product $product): void
    {
        $imageToDelete = null;

        try {
            $this->runMasterTransaction(function () use ($product, &$imageToDelete) {
                if ($this->hasDatabase() && $product->exists) {
                    $this->locks()->lockProducts([$product->id]);
                }
                $locked = ($this->hasDatabase() && $product->exists)
                    ? Product::query()->whereKey($product->id)->first()
                    : null;
                if ($this->hasDatabase() && $product->exists && ! $locked) {
                    return;
                }
                $target = $locked ?? $product;

                $this->guardNotInUse(
                    'products',
                    'id',
                    $target->id,
                    'Vật tư',
                    $target->name,
                    ignoreTables: ['reorder_rules', 'putaway_rules'],
                );

                $imageToDelete = $target->image_path;

                $this->reorderRuleService->deleteForProduct($target->id);
                $this->putawayRuleService->deleteForProduct($target->id);
                $this->productRepository->delete($product);
            });
        } catch (Throwable $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException(
                    "Không thể xóa Vật tư \"{$product->name}\" vì đang được sử dụng. Vui lòng chuyển sang trạng thái Ngưng hoạt động thay vì xóa."
                );
            }

            throw $e;
        }

        // Only delete image on disk AFTER transaction commits and if no other product uses it (RC-06 / RC-15)
        if ($imageToDelete) {
            $this->deleteImageIfUnshared($imageToDelete);
        }
    }

    public function generateUniqueBarcode(): string
    {
        do {
            $twelveDigits = '200'.str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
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
        $extension = $file->extension() ?: $file->getClientOriginalExtension();
        $slug = Str::slug($productName) ?: 'product';
        $suffix = Str::lower(Str::random(8));
        $filename = $slug.'_'.strtoupper($productCode).'_'.$suffix.'.'.$extension;

        return $file->storeAs('products', $filename, 'public');
    }

    private function deleteImageFile(?string $imagePath): void
    {
        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }
    }

    private function deleteImageIfUnshared(?string $imagePath): void
    {
        if (! $imagePath) {
            return;
        }

        if (! Product::query()->where('image_path', $imagePath)->exists()) {
            $this->deleteImageFile($imagePath);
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

    private function findRootProduct(Product $product): Product
    {
        $root = $product;
        $visited = [$root->id => true];
        while ($root->parent_id && ! isset($visited[$root->parent_id])) {
            $parent = Product::find($root->parent_id);
            if (! $parent) {
                break;
            }
            $visited[$parent->id] = true;
            $root = $parent;
        }

        return $root;
    }

    private function deactivateFamily(Product $root, int $excludeId): void
    {
        $familyIds = Product::where(function ($q) use ($root) {
            $q->where('id', $root->id)
                ->orWhere('code', 'like', $root->code.'.%');
        })
            ->where('id', '!=', $excludeId)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($familyIds->isNotEmpty()) {
            Product::whereIn('id', $familyIds)
                ->update(['status' => ActiveStatus::Inactive->value]);
        }
    }
}
