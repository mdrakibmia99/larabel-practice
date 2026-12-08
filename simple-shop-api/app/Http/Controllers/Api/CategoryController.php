<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class CategoryController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): AnonymousResourceCollection
    {
        return CategoryResource::collection(Category::query()->active()->orderBy('name')->get());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $data = $request->safe()->except('image');
        $data['slug'] = $this->uniqueSlug($data['name']);
        [$disk, $path] = $this->storeImage($request->file('image'));
        $data['image_disk'] = $disk;
        $data['image_path'] = $path;

        try {
            $category = Category::query()->create($data);
        } catch (Throwable $exception) {
            if ($disk && $path) {
                Storage::disk($disk)->delete($path);
            }
            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Category created successfully.',
            'data' => new CategoryResource($category),
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Category $category): CategoryResource
    {
        abort_unless($category->is_active, 404);

        return new CategoryResource($category);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $data = $request->safe()->except('image');
        if (isset($data['name']) && $data['name'] !== $category->name) {
            $data['slug'] = $this->uniqueSlug($data['name'], $category);
        }

        $oldDisk = $category->image_disk;
        $oldPath = $category->image_path;
        [$newDisk, $newPath] = $this->storeImage($request->file('image'));
        if ($newPath) {
            $data['image_disk'] = $newDisk;
            $data['image_path'] = $newPath;
        }

        try {
            $category->update($data);
        } catch (Throwable $exception) {
            if ($newDisk && $newPath) {
                Storage::disk($newDisk)->delete($newPath);
            }
            throw $exception;
        }

        if ($newPath && $oldDisk && $oldPath) {
            Storage::disk($oldDisk)->delete($oldPath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Category updated successfully.',
            'data' => new CategoryResource($category->refresh()),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Category $category): JsonResponse
    {
        if ($category->products()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Category cannot be deleted while it has products.',
            ], 409);
        }

        $category->delete();
        if ($category->image_disk && $category->image_path) {
            Storage::disk($category->image_disk)->delete($category->image_path);
        }

        return response()->json(['success' => true, 'message' => 'Category deleted successfully.']);
    }

    private function uniqueSlug(string $name, ?Category $ignore = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $suffix = 2;

        while (Category::query()->when($ignore, fn ($query) => $query->whereKeyNot($ignore->getKey()))->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    private function storeImage($image): array
    {
        if (! $image) {
            return [null, null];
        }

        $disk = config('filesystems.default');
        $path = Storage::disk($disk)->putFileAs(
            'categories',
            $image,
            Str::uuid().'.'.($image->guessExtension() ?: 'bin'),
        );

        return [$disk, $path];
    }
}
