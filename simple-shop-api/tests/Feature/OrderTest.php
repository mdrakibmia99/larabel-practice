<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_order(): void
    {
        $this->postJson('/api/v1/orders', [])->assertUnauthorized();
    }

    public function test_order_uses_database_price_and_decrements_stock(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => '19.99', 'stock' => 5]);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/orders', [
            'shipping_name' => 'Example User',
            'shipping_phone' => '01700000000',
            'shipping_address' => 'Dhaka',
            'total' => '0.01',
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'price' => '0.01']],
        ])->assertCreated()
            ->assertJsonPath('data.total', '39.98')
            ->assertJsonPath('data.items.0.unit_price', '19.99');

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 3]);
    }

    public function test_insufficient_stock_rolls_back_entire_order(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['stock' => 1]);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/orders', [
            'shipping_name' => 'Example User',
            'shipping_phone' => '01700000000',
            'shipping_address' => 'Dhaka',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ])->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 1]);
    }

    public function test_user_can_only_view_own_orders(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $product = Product::factory()->create(['stock' => 5]);
        $order = app(OrderService::class)->create($owner, [
            'shipping_name' => 'Owner',
            'shipping_phone' => '01700000000',
            'shipping_address' => 'Dhaka',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        $this->actingAs($other, 'sanctum')->getJson('/api/v1/orders/'.$order->id)->assertNotFound();
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/orders/'.$order->id)->assertOk();
    }
}
