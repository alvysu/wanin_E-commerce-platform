<?php

namespace Database\Seeders;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;

class CartSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = User::all();
        $products = Product::all();

        if ($products->isEmpty()) {
            return;
        }

        // 為 40% 的使用者建立購物車
        $usersWithCarts = $users->random(ceil($users->count() * 0.4));
        
        foreach ($usersWithCarts as $user) {
            $cart = Cart::factory()
                ->state(['user_id' => $user->id])
                ->create();

            // 每個購物車有 1-5 個商品
            $itemCount = fake()->numberBetween(1, 5);
            $selectedProducts = $products->random(min($itemCount, $products->count()))->values();

            foreach ($selectedProducts as $product) {
                CartItem::factory()
                    ->state([
                        'cart_id' => $cart->id,
                        'product_id' => $product->id,
                    ])
                    ->create();
            }
        }

        // 建立 100 個匿名購物車
        for ($i = 0; $i < 100; $i++) {
            $cart = Cart::factory()->anonymous()->create();

            // 每個匿名購物車有 1-3 個商品
            $itemCount = fake()->numberBetween(1, 3);
            $selectedProducts = $products->random(min($itemCount, $products->count()))->values();

            foreach ($selectedProducts as $product) {
                CartItem::factory()
                    ->state([
                        'cart_id' => $cart->id,
                        'product_id' => $product->id,
                    ])
                    ->create();
            }
        }
    }
}
