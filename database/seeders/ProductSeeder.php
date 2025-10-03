<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\StockMovement;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = Category::all();

        // 建立 300 個商品
        for ($i = 0; $i < 300; $i++) {
            $product = Product::factory()
                ->state(['category_id' => $categories->random()->id])
                ->create();

            // 建立商品庫存
            $stockQty = fake()->numberBetween(0, 500);
            $safetyStock = fake()->numberBetween(5, 50);
            
            $inventory = ProductInventory::create([
                'product_id' => $product->id,
                'stock_qty' => $stockQty,
                'safety_stock' => $safetyStock,
            ]);

            // 建立初始庫存移動記錄
            if ($stockQty > 0) {
                StockMovement::factory()
                    ->state([
                        'product_id' => $product->id,
                        'delta' => $stockQty,
                        'type' => 'in',
                        'ref_type' => 'initial',
                        'ref_id' => null,
                    ])
                    ->create();
            }
        }
    }
}
