<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductSku;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = Category::all();
        $sellers = User::where('role', 'seller')->get();

        // 確保有賣家存在
        if ($sellers->isEmpty()) {
            $sellers = collect([
                User::factory()->seller()->create(),
                User::factory()->seller()->create(),
                User::factory()->seller()->create(),
            ]);
        }

        // 建立 250 個無規格商品（使用預設 SKU）
        for ($i = 0; $i < 250; $i++) {
            $product = Product::factory()
                ->state([
                    'category_id' => $categories->random()->id,
                    'seller_id' => $sellers->random()->id,
                ])
                ->create();

            // 建立預設 SKU（無規格商品）
            $stockQty = fake()->numberBetween(0, 100);
            $safetyStock = fake()->numberBetween(5, 50);
            
            $sku = ProductSku::factory()
                ->default()
                ->state([
                    'product_id' => $product->id,
                    'stock_qty' => $stockQty,
                    'safety_stock' => $safetyStock,
                    'price' => null, // 使用商品預設價格
                ])
                ->create();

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

        // 建立 50 個有規格商品（例如：顏色+尺寸）
        for ($i = 0; $i < 50; $i++) {
            $product = Product::factory()
                ->state([
                    'category_id' => $categories->random()->id,
                    'seller_id' => $sellers->random()->id,
                ])
                ->create();

            $this->createProductWithOptions($product);
        }
    }

    /**
     * 為商品建立規格選項和 SKU
     */
    private function createProductWithOptions(Product $product): void
    {
        // 隨機選擇規格組合類型
        $optionType = fake()->randomElement(['color_only', 'size_only', 'color_and_size']);

        $colors = [
            ['value' => 'red', 'display' => '紅色', 'code' => '#FF0000'],
            ['value' => 'blue', 'display' => '藍色', 'code' => '#0000FF'],
            ['value' => 'black', 'display' => '黑色', 'code' => '#000000'],
            ['value' => 'white', 'display' => '白色', 'code' => '#FFFFFF'],
            ['value' => 'green', 'display' => '綠色', 'code' => '#00FF00'],
        ];

        $sizes = ['S', 'M', 'L', 'XL', 'XXL'];

        $optionValues = [];

        if ($optionType === 'color_only') {
            // 僅顏色規格
            $colorOption = ProductOption::factory()
                ->color()
                ->state(['product_id' => $product->id, 'sort_order' => 1])
                ->create();

            $selectedColors = fake()->randomElements($colors, fake()->numberBetween(2, 4));
            foreach ($selectedColors as $index => $color) {
                $optionValues['color'][] = ProductOptionValue::factory()
                    ->colorValue($color['value'], $color['display'], $color['code'])
                    ->state([
                        'product_option_id' => $colorOption->id,
                        'sort_order' => $index + 1,
                    ])
                    ->create();
            }

            // 為每個顏色建立 SKU
            foreach ($optionValues['color'] as $colorValue) {
                $this->createSkuWithOptions($product, [$colorValue]);
            }

        } elseif ($optionType === 'size_only') {
            // 僅尺寸規格
            $sizeOption = ProductOption::factory()
                ->size()
                ->state(['product_id' => $product->id, 'sort_order' => 1])
                ->create();

            $selectedSizes = fake()->randomElements($sizes, fake()->numberBetween(3, 5));
            foreach ($selectedSizes as $index => $size) {
                $optionValues['size'][] = ProductOptionValue::factory()
                    ->sizeValue($size)
                    ->state([
                        'product_option_id' => $sizeOption->id,
                        'sort_order' => $index + 1,
                    ])
                    ->create();
            }

            // 為每個尺寸建立 SKU
            foreach ($optionValues['size'] as $sizeValue) {
                $this->createSkuWithOptions($product, [$sizeValue]);
            }

        } else {
            // 顏色 + 尺寸規格
            $colorOption = ProductOption::factory()
                ->color()
                ->state(['product_id' => $product->id, 'sort_order' => 1])
                ->create();

            $selectedColors = fake()->randomElements($colors, fake()->numberBetween(2, 3));
            foreach ($selectedColors as $index => $color) {
                $optionValues['color'][] = ProductOptionValue::factory()
                    ->colorValue($color['value'], $color['display'], $color['code'])
                    ->state([
                        'product_option_id' => $colorOption->id,
                        'sort_order' => $index + 1,
                    ])
                    ->create();
            }

            $sizeOption = ProductOption::factory()
                ->size()
                ->state(['product_id' => $product->id, 'sort_order' => 2])
                ->create();

            $selectedSizes = fake()->randomElements($sizes, fake()->numberBetween(3, 4));
            foreach ($selectedSizes as $index => $size) {
                $optionValues['size'][] = ProductOptionValue::factory()
                    ->sizeValue($size)
                    ->state([
                        'product_option_id' => $sizeOption->id,
                        'sort_order' => $index + 1,
                    ])
                    ->create();
            }

            // 為每個顏色+尺寸組合建立 SKU
            foreach ($optionValues['color'] as $colorValue) {
                foreach ($optionValues['size'] as $sizeValue) {
                    $this->createSkuWithOptions($product, [$colorValue, $sizeValue]);
                }
            }
        }
    }

    /**
     * 建立帶有規格選項的 SKU
     */
    private function createSkuWithOptions(Product $product, array $optionValues): void
    {
        $stockQty = fake()->numberBetween(0, 100);
        $safetyStock = fake()->numberBetween(5, 50);

        // 根據選項值生成 SKU 代碼
        $skuCode = 'SKU-' . $product->id . '-' . collect($optionValues)->pluck('value')->implode('-');

        $sku = ProductSku::factory()
            ->state([
                'product_id' => $product->id,
                'sku_code' => $skuCode,
                'stock_qty' => $stockQty,
                'safety_stock' => $safetyStock,
                'price' => fake()->optional(0.3)->randomFloat(2, $product->price * 0.9, $product->price * 1.1),
                'is_default' => false,
            ])
            ->create();

        // 關聯選項值到 SKU（透過 product_sku_option_values 中介表）
        foreach ($optionValues as $optionValue) {
            $sku->optionValues()->attach($optionValue->id);
        }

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
