<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RecordStatus;
use App\Http\Api\ApiResponse;
use App\Http\Resources\Api\V1\ProductResource;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Product catalogue for the app. All queries are tenant-scoped automatically. */
class CatalogController
{
    private function authorize(Request $request): void
    {
        abort_unless($request->user()->can('products.view'), 403, 'You are not allowed to view products.');
    }

    public function categories(Request $request): JsonResponse
    {
        $this->authorize($request);

        return ApiResponse::ok(ProductCategory::query()->where('status', RecordStatus::Active)->orderBy('name')->get(['id', 'name']));
    }

    /** GET /products?search=&category_id=&sku=&page= — active products only. */
    public function products(Request $request): JsonResponse
    {
        $this->authorize($request);
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'sku' => ['nullable', 'string', 'max:64'],
            'category_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $products = Product::query()
            ->with(['category', 'taxRate', 'barcodes'])
            ->where('status', RecordStatus::Active)
            ->when($data['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($data['sku'] ?? null, fn ($q, $sku) => $q->where('sku', $sku))
            ->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")
                ->orWhere('sku', 'like', "%{$s}%")
                ->orWhereHas('barcodes', fn ($b) => $b->where('barcode', $s))))
            ->orderBy('name')
            ->paginate($data['per_page'] ?? 30);

        return ApiResponse::ok(ProductResource::collection($products));
    }

    /** GET /products/lookup?code= — exact barcode / QR / SKU match (scanner). */
    public function lookup(Request $request): JsonResponse
    {
        $this->authorize($request);
        $code = trim((string) $request->validate(['code' => ['required', 'string', 'max:100']])['code']);

        $product = Product::query()
            ->with(['category', 'taxRate', 'barcodes'])
            ->where('status', RecordStatus::Active)
            ->where(fn ($q) => $q->whereHas('barcodes', fn ($b) => $b->where('barcode', $code))->orWhere('sku', $code))
            ->first();

        return $product
            ? ApiResponse::ok(new ProductResource($product))
            : ApiResponse::error("No product found for code {$code}.", 'PRODUCT_NOT_FOUND', 404);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->authorize($request);

        return ApiResponse::ok(new ProductResource(Product::query()->with(['category', 'taxRate', 'barcodes'])->findOrFail($id)));
    }
}
