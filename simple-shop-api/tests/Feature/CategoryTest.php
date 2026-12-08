<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_only_sees_active_categories(): void
    {
        Category::factory()->create(['name' => 'Active', 'slug' => 'active']);
        Category::factory()->create(['name' => 'Hidden', 'slug' => 'hidden', 'is_active' => false]);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'active');

        $this->getJson('/api/v1/categories/hidden')->assertNotFound();
    }

    public function test_only_super_admin_can_manage_categories(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/admin/categories', [
            'name' => 'Phones',
        ])->assertForbidden();

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/categories', [
            'name' => 'Phones',
        ])->assertCreated()->assertJsonPath('data.slug', 'phones');
    }

    public function test_category_with_products_returns_conflict_on_delete(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $category = Category::factory()->create();
        Product::factory()->for($category)->create();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/v1/admin/categories/'.$category->id)
            ->assertConflict();

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }
}
