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

class IPhone17Seeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 取得或建立手機類別
        $category = Category::firstOrCreate(
            ['name' => '手機'],
            [
                'parent_id' => null,
                'is_active' => true,
            ]
        );

        // 取得或建立賣家（Apple 官方）
        $seller = User::firstOrCreate(
            ['email' => 'apple@example.com'],
            [
                'name' => 'Apple 官方旗艦店',
                'password' => bcrypt('password'),
                'role' => 'seller',
                'email_verified_at' => now(),
            ]
        );

        // iPhone 17 系列機型定義
        $iPhoneModels = [
            [
                'name' => 'iPhone 17',
                'description' => 'iPhone 17 配備全新 A18 晶片，6.1 吋超 Retina XDR 顯示器，先進的雙鏡頭系統，支援動態島功能。',
                'base_price' => 27900,
                'colors' => [
                    ['value' => 'black', 'display' => '午夜黑', 'code' => '#1F1F1F'],
                    ['value' => 'white', 'display' => '星光白', 'code' => '#F5F5F0'],
                    ['value' => 'blue', 'display' => '天空藍', 'code' => '#A7C7E7'],
                    ['value' => 'pink', 'display' => '粉色', 'code' => '#FFB6C1'],
                    ['value' => 'green', 'display' => '綠色', 'code' => '#94C973'],
                ],
                'storages' => [
                    ['value' => '128GB', 'display' => '128GB', 'price_diff' => 0],
                    ['value' => '256GB', 'display' => '256GB', 'price_diff' => 3000],
                    ['value' => '512GB', 'display' => '512GB', 'price_diff' => 6000],
                ],
            ],
            [
                'name' => 'iPhone 17 Plus',
                'description' => 'iPhone 17 Plus 採用 6.7 吋超 Retina XDR 顯示器，更大螢幕帶來更好的視覺體驗，搭配強大的電池續航力。',
                'base_price' => 31900,
                'colors' => [
                    ['value' => 'black', 'display' => '午夜黑', 'code' => '#1F1F1F'],
                    ['value' => 'white', 'display' => '星光白', 'code' => '#F5F5F0'],
                    ['value' => 'blue', 'display' => '天空藍', 'code' => '#A7C7E7'],
                    ['value' => 'pink', 'display' => '粉色', 'code' => '#FFB6C1'],
                    ['value' => 'green', 'display' => '綠色', 'code' => '#94C973'],
                ],
                'storages' => [
                    ['value' => '128GB', 'display' => '128GB', 'price_diff' => 0],
                    ['value' => '256GB', 'display' => '256GB', 'price_diff' => 3000],
                    ['value' => '512GB', 'display' => '512GB', 'price_diff' => 6000],
                ],
            ],
            [
                'name' => 'iPhone 17 Pro',
                'description' => 'iPhone 17 Pro 搭載 A18 Pro 晶片，鈦金屬設計，專業級三鏡頭相機系統，支援 ProRAW 和 ProRes 錄影。',
                'base_price' => 36900,
                'colors' => [
                    ['value' => 'natural_titanium', 'display' => '原色鈦金屬', 'code' => '#C0C0C0'],
                    ['value' => 'blue_titanium', 'display' => '藍色鈦金屬', 'code' => '#5F9EA0'],
                    ['value' => 'white_titanium', 'display' => '白色鈦金屬', 'code' => '#E8E8E8'],
                    ['value' => 'black_titanium', 'display' => '黑色鈦金屬', 'code' => '#2C2C2C'],
                ],
                'storages' => [
                    ['value' => '256GB', 'display' => '256GB', 'price_diff' => 0],
                    ['value' => '512GB', 'display' => '512GB', 'price_diff' => 4000],
                    ['value' => '1TB', 'display' => '1TB', 'price_diff' => 8000],
                ],
            ],
            [
                'name' => 'iPhone 17 Pro Max',
                'description' => 'iPhone 17 Pro Max 為最頂級機型，6.9 吋超大螢幕，配備潛望式長焦鏡頭，提供最佳的攝影和錄影體驗。',
                'base_price' => 42900,
                'colors' => [
                    ['value' => 'natural_titanium', 'display' => '原色鈦金屬', 'code' => '#C0C0C0'],
                    ['value' => 'blue_titanium', 'display' => '藍色鈦金屬', 'code' => '#5F9EA0'],
                    ['value' => 'white_titanium', 'display' => '白色鈦金屬', 'code' => '#E8E8E8'],
                    ['value' => 'black_titanium', 'display' => '黑色鈦金屬', 'code' => '#2C2C2C'],
                ],
                'storages' => [
                    ['value' => '256GB', 'display' => '256GB', 'price_diff' => 0],
                    ['value' => '512GB', 'display' => '512GB', 'price_diff' => 4000],
                    ['value' => '1TB', 'display' => '1TB', 'price_diff' => 8000],
                ],
            ],
        ];

        // 建立每個 iPhone 機型
        foreach ($iPhoneModels as $modelData) {
            $this->createIPhoneProduct($modelData, $category, $seller);
        }

        $this->command->info('iPhone 17 系列商品建立完成！');
    }

    /**
     * 建立 iPhone 商品及其規格
     */
    private function createIPhoneProduct(array $modelData, Category $category, User $seller): void
    {
        // 建立商品（只使用資料表實際存在的欄位）
        $product = Product::create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'name' => $modelData['name'] . ' - ' . $modelData['description'],
            'sku' => 'APPLE-' . strtoupper(str_replace(' ', '', $modelData['name'])) . '-' . time(),
            'price' => $modelData['base_price'],
            'is_active' => true,
        ]);

        $this->command->info("建立商品: {$modelData['name']}");

        // 建立顏色選項
        $colorOption = ProductOption::create([
            'product_id' => $product->id,
            'name' => 'color',
            'display_name' => '顏色',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $colorValues = [];
        foreach ($modelData['colors'] as $index => $color) {
            $colorValues[] = ProductOptionValue::create([
                'product_option_id' => $colorOption->id,
                'value' => $color['value'],
                'display_value' => $color['display'],
                'color_code' => $color['code'],
                'sort_order' => $index + 1,
                'is_active' => true,
            ]);
        }

        // 建立儲存容量選項
        $storageOption = ProductOption::create([
            'product_id' => $product->id,
            'name' => 'storage',
            'display_name' => '儲存容量',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $storageValues = [];
        foreach ($modelData['storages'] as $index => $storage) {
            $storageValues[] = [
                'model' => ProductOptionValue::create([
                    'product_option_id' => $storageOption->id,
                    'value' => $storage['value'],
                    'display_value' => $storage['display'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ]),
                'price_diff' => $storage['price_diff'],
            ];
        }

        // 為每個顏色和儲存容量組合建立 SKU
        $skuCount = 0;
        foreach ($colorValues as $colorValue) {
            foreach ($storageValues as $storageData) {
                $storageValue = $storageData['model'];
                $priceDiff = $storageData['price_diff'];

                // 生成 SKU 代碼（加入唯一識別碼避免重複）
                $skuCode = sprintf(
                    'IPHONE17-%s-%s-%s-%s',
                    strtoupper(str_replace(' ', '', $modelData['name'])),
                    strtoupper($colorValue->value),
                    strtoupper($storageValue->value),
                    strtoupper(substr(uniqid(), -6))
                );

                // 計算此 SKU 的價格
                $skuPrice = $modelData['base_price'] + $priceDiff;

                // 隨機庫存量
                $stockQty = rand(10, 100);
                $safetyStock = 5;

                // 建立 SKU
                $sku = ProductSku::create([
                    'product_id' => $product->id,
                    'sku_code' => $skuCode,
                    'barcode' => sprintf('88%010d', rand(1000000000, 9999999999)),
                    'price' => $skuPrice,
                    'cost_price' => $skuPrice * 0.6, // 假設成本是售價的 60%
                    'stock_qty' => $stockQty,
                    'safety_stock' => $safetyStock,
                    'reserved_qty' => 0,
                    'is_active' => true,
                    'is_default' => false,
                ]);

                // 關聯選項值
                $sku->optionValues()->attach([
                    $colorValue->id,
                    $storageValue->id,
                ]);

                // 建立初始庫存記錄
                StockMovement::create([
                    'product_id' => $product->id,
                    'delta' => $stockQty,
                    'type' => 'in',
                    'ref_type' => 'initial',
                    'ref_id' => null,
                    'created_at' => now(),
                ]);

                $skuCount++;
            }
        }

        $this->command->info("  建立了 {$skuCount} 個 SKU");
    }
}

