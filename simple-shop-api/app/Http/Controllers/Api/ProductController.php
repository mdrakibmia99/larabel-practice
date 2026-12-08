<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\IndexProductRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\MediaStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function __construct(private readonly MediaStorageService $mediaStorage) {}

    /**
     * Display a listing of the resource.
     */
    public function index(IndexProductRequest $request): AnonymousResourceCollection
    {
        $query = Product::query()
            ->with(['category', 'media'])
            ->active()
            ->search($request->string('search')->toString() ?: null)
            ->when($request->filled('category'), fn ($query) => $query->whereHas(
                'category',
                fn ($query) => $query->where('slug', $request->string('category'))->where('is_active', true),
            ))
            ->when($request->filled('min_price'), fn ($query) => $query->where('price', '>=', $request->input('min_price')))
            ->when($request->filled('max_price'), fn ($query) => $query->where('price', '<=', $request->input('max_price')));

        match ($request->input('sort', 'latest')) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'name_asc' => $query->orderBy('name'),
            default => $query->latest(),
        };

        return ProductResource::collection(
            $query->paginate($request->integer('per_page', 12))->withQueryString(),
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = DB::transaction(function () use ($request): Product {
            $data = $request->safe()->except('files');
            $data['slug'] = $this->uniqueSlug($data['name']);
            $product = Product::query()->create($data);
            $this->mediaStorage->storeMany($product, $request->file('files', []), 'products/'.$product->id);

            return $product->load(['category', 'media']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Product created successfully.',
            'data' => new ProductResource($product),
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Product $product): ProductResource
    {
        abort_unless($product->is_active && $product->category()->where('is_active', true)->exists(), 404);

        return new ProductResource($product->load(['category', 'media']));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $product = DB::transaction(function () use ($request, $product): Product {
            $data = $request->safe()->except('files');
            if (isset($data['name']) && $data['name'] !== $product->name) {
                $data['slug'] = $this->uniqueSlug($data['name'], $product);
            }
            $product->update($data);
            $this->mediaStorage->storeMany($product, $request->file('files', []), 'products/'.$product->id);

            return $product->refresh()->load(['category', 'media']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Product updated successfully.',
            'data' => new ProductResource($product),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Product $product): JsonResponse
    {
        if (OrderItem::query()->where('product_id', $product->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Ordered products cannot be deleted.',
            ], 409);
        }

        DB::transaction(function () use ($product): void {
            $product->load('media')->media->each(fn ($media) => $this->mediaStorage->delete($media));
            $product->delete();
        });

        return response()->json(['success' => true, 'message' => 'Product deleted successfully.']);
    }

    private function uniqueSlug(string $name, ?Product $ignore = null): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $suffix = 2;

        while (Product::query()->when($ignore, fn ($query) => $query->whereKeyNot($ignore->getKey()))->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
