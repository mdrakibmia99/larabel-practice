<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function create(User $user, array $data): Order
    {
        return DB::transaction(function () use ($user, $data): Order {
            $requestedItems = collect($data['items'])->keyBy('product_id');
            $products = Product::query()
                ->whereIn('id', $requestedItems->keys())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $items = [];
            $totalCents = 0;

            foreach ($requestedItems as $productId => $requestedItem) {
                $product = $products->get($productId);
                $quantity = (int) $requestedItem['quantity'];

                if (! $product || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        'items' => ["Product {$productId} is unavailable."],
                    ]);
                }

                if ($product->stock < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => ["Insufficient stock for {$product->name}."],
                    ]);
                }

                $unitCents = $this->toCents($product->price);
                $subtotalCents = $unitCents * $quantity;
                $totalCents += $subtotalCents;
                $items[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $this->fromCents($unitCents),
                    'quantity' => $quantity,
                    'subtotal' => $this->fromCents($subtotalCents),
                ];
                $product->decrement('stock', $quantity);
            }

            $order = $user->orders()->create([
                'order_number' => $this->orderNumber(),
                'status' => OrderStatus::PENDING,
                'total' => $this->fromCents($totalCents),
                'shipping_name' => $data['shipping_name'],
                'shipping_phone' => $data['shipping_phone'],
                'shipping_address' => $data['shipping_address'],
            ]);
            $order->items()->createMany($items);

            return $order->load('items');
        }, attempts: 3);
    }

    private function orderNumber(): string
    {
        return 'ORD-'.now()->format('Ymd').'-'.Str::upper(Str::random(10));
    }

    private function toCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function fromCents(int $amount): string
    {
        return sprintf('%d.%02d', intdiv($amount, 100), $amount % 100);
    }
}
