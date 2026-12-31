<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\Product\StoreProductRequest;
use App\Http\Requests\Master\Product\StoreProductVariantRequest;
use App\Http\Requests\Master\Product\UpdateProductRequest;
use App\Models\Master\Product;
use App\Services\Master\CategoryService;
use App\Services\Master\ProductService;
use App\Services\Master\UomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $productService,
        private readonly CategoryService $categoryService,
        private readonly UomService $uomService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Product::class);

        $filters = $request->only(['search', 'search_spec', 'category_id', 'tracking_type', 'status', 'sort', 'dir']);

        foreach (['search', 'search_spec'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = mb_substr($filters[$key], 0, 500);
            }
        }

        $products = $this->productService->search($filters);
        $totalCount = $this->productService->totalCount();
        $activeCount = $this->productService->activeCount();
        $allProducts = $this->productService->allRootActive();
        $categories = $this->categoryService->getActive();
        $categoriesAllIds = $this->categoryService->getAllIncludingInactive();
        $uoms = $this->uomService->getActive();
        $uomsAllIds = $this->uomService->getAllIncludingInactive();
        $locations = $this->productService->activeInternalLocations();

        return view('master.product.index', compact(
            'products', 'totalCount', 'activeCount', 'allProducts', 'categories', 'categoriesAllIds', 'uoms', 'uoms', 'uomsAllIds', 'locations'
        ));
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        Gate::authorize('create', Product::class);

        $data = $request->safe()->except(['image']);
        $image = $request->file('image');

        try {
            $product = $this->productService->create($data, $image);
        } catch (\RuntimeException $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.product.index')
            ->with('success', "Đã thêm vật tư \"{$product->name}\" thành công.");
    }

    public function storeVariant(StoreProductVariantRequest $request): RedirectResponse
    {
        Gate::authorize('create', Product::class);

        $data = $request->safe()->except(['image']);
        $image = $request->file('image');

        try {
            $product = $this->productService->createVariant($data, $image);
        } catch (\RuntimeException $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', $e->getMessage())
                ->with('product_form_action', 'variant');
        }

        return redirect()
            ->route('master.product.index')
            ->with('success', "Đã thêm biến thể \"{$product->name}\" thành công.");
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        Gate::authorize('update', $product);

        $data = $request->safe()->except(['image', 'remove_image']);
        $image = $request->file('image');
        $removeImage = $request->boolean('remove_image');

        try {
            $expectedVersion = $request->filled('lock_version') ? $request->integer('lock_version') : null;
            $this->productService->update($product, $data, $image, $removeImage, $expectedVersion);
        } catch (\RuntimeException $e) {
            return redirect()->back()
                ->with('error', $e->getMessage())
                ->with('product_form_action', 'update:'.$product->id);
        }

        return redirect()->route('master.product.index')
            ->with('success', "Đã cập nhật vật tư \"{$product->name}\" thành công.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        Gate::authorize('delete', $product);

        try {
            $this->productService->delete($product);
        } catch (\RuntimeException $e) {
            return redirect()->route('master.product.index')
                ->with('error', $e->getMessage());
        }

        return redirect()->route('master.product.index')
            ->with('success', "Đã xóa vật tư \"{$product->name}\" thành công.");
    }

    public function find(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $request->validate(['code' => 'required|string']);

        $product = $this->productService->findRootByCode(
            strtoupper(trim($request->code))
        );

        if (! $product) {
            return response()->json(['error' => 'Không tìm thấy vật tư gốc.'], 404);
        }

        return response()->json([
            'category_id' => $product->category_id,
            'uom_id' => $product->uom_id,

            'uom_name' => $product->uom?->name ?? '',
            'tracking_type' => $product->tracking_type->value,
            'stock_rotation' => $product->stock_rotation->value,
            'name' => $product->name,
            'specification' => $product->specification ?? '',
            'image_url' => $product->image_path ? Storage::url($product->image_path) : null,
        ]);
    }

    public function checkCode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $request->validate([
            'code' => 'required|string|max:50',
            'exclude_id' => 'nullable|integer',
        ]);

        $exists = $this->productService->codeExists(
            $request->string('code')->toString(),
            $request->integer('exclude_id') ?: null
        );

        return response()->json(['exists' => $exists]);
    }
}
