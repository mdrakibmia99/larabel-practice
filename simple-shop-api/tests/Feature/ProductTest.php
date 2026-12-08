<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_products_are_filtered_sorted_and_paginated_in_database(): void
    {
        $men = Category::factory()->create(['slug' => 'men']);
        $other = Category::factory()->create(['slug' => 'other']);
        Product::factory()->for($men)->create([
            'name' => 'Basic Shirt', 'description' => 'Cotton', 'price' => '450.00',
        ]);
        Product::factory()->for($men)->create([
            'name' => 'Premium Shirt', 'description' => 'Cotton', 'price' => '900.00',
        ]);
        Product::factory()->for($other)->create(['name' => 'Shoes', 'price' => '700.00']);
        Product::factory()->for($men)->create(['name' => 'Hidden Shirt', 'is_active' => false]);

        $this->getJson('/api/v1/products?search=shirt&category=men&min_price=400&max_price=950&sort=price_desc&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Premium Shirt')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure(['data', 'links', 'meta']);
    }

    public function test_invalid_sort_is_rejected_and_guest_can_view_product(): void
    {
        Product::factory()->create(['slug' => 'public-product']);

        $this->getJson('/api/v1/products?sort=drop_table')->assertUnprocessable();
        $this->getJson('/api/v1/products/public-product')->assertOk();
    }

    public function test_admin_can_upload_product_media_and_user_cannot_create_product(): void
    {
        Storage::fake('uploads');
        $category = Category::factory()->create();
        $user = User::factory()->create();
        $admin = User::factory()->superAdmin()->create();
        $payload = [
            'category_id' => $category->id,
            'name' => 'Media Product',
            'price' => '25.50',
            'stock' => 10,
            'files' => [UploadedFile::fake()->create('manual.pdf', 100, 'application/pdf')],
        ];

        $this->actingAs($user, 'sanctum')->post('/api/v1/admin/products', $payload)->assertForbidden();
        $this->actingAs($admin, 'sanctum')->post('/api/v1/admin/products', $payload)
            ->assertCreated()
            ->assertJsonPath('data.media.0.media_type', 'pdf');

        $product = Product::query()->where('name', 'Media Product')->firstOrFail();
        $media = $product->media()->firstOrFail();
        $this->assertSame('uploads', $media->disk);
        Storage::disk('uploads')->assertExists($media->path);

        $this->actingAs($admin, 'sanctum')->deleteJson('/api/v1/admin/products/'.$product->id)->assertOk();
        Storage::disk('uploads')->assertMissing($media->path);
    }

    public function test_invalid_media_type_is_rejected(): void
    {
        $category = Category::factory()->create();
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin, 'sanctum')->post('/api/v1/admin/products', [
            'category_id' => $category->id,
            'name' => 'Unsafe Product',
            'price' => '10.00',
            'stock' => 1,
            'files' => [UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload')],
        ])->assertUnprocessable()->assertJsonValidationErrors('files.0');
    }
}
