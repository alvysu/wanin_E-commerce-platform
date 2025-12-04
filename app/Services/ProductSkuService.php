<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductSku;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProductSkuService
{
    /**
     * 建立 SKU
     *
     * @param int|string $productId
     * @param array $data
     * @return ProductSku
     * @throws \Exception
     */
    public function createSku(int|string $productId, array $data): ProductSku
    {
        DB::beginTransaction();

        try {
            // 確認商品存在
            $product = Product::findOrFail($productId);
            
            // 檢查 sku_code 的唯一性
            if (isset($data['sku_code'])) {
                $exists = ProductSku::where('sku_code', $data['sku_code'])
                    ->whereNull('deleted_at')
                    ->exists();
                
                if ($exists) {
                    throw new \Exception('SKU編碼已存在');
                }
            }
            
            // 檢查 barcode 的唯一性（如果提供）
            if (isset($data['barcode']) && $data['barcode']) {
                $exists = ProductSku::where('barcode', $data['barcode'])
                    ->whereNull('deleted_at')
                    ->exists();
                
                if ($exists) {
                    throw new \Exception('條碼已存在');
                }
            }
            
            // 檢查是否有已刪除的相同 sku_code 或 barcode，如果有則永久刪除（避免唯一約束衝突）
            $deletedSku = null;
            if (isset($data['sku_code'])) {
                $deletedSku = ProductSku::withTrashed()
                    ->where('sku_code', $data['sku_code'])
                    ->whereNotNull('deleted_at')
                    ->first();
            }
            
            if (!$deletedSku && isset($data['barcode']) && $data['barcode']) {
                $deletedSku = ProductSku::withTrashed()
                    ->where('barcode', $data['barcode'])
                    ->whereNotNull('deleted_at')
                    ->first();
            }
            
            if ($deletedSku) {
                // 檢查是否有訂單使用此 SKU
                $hasOrders = DB::table('order_items')
                    ->where('product_sku_id', $deletedSku->id)
                    ->exists();
                
                if ($hasOrders) {
                    throw new \Exception('無法重新建立 SKU，已有訂單使用此 SKU');
                }
                
                // 永久刪除已刪除的 SKU
                $deletedSku->forceDelete();
            }
            
            $data['product_id'] = $productId;
            $data['stock_qty'] = $data['stock_qty'] ?? 0;
            $data['safety_stock'] = $data['safety_stock'] ?? 0;
            $data['is_active'] = $data['is_active'] ?? true;
            $data['is_default'] = $data['is_default'] ?? false;

            // 驗證促銷時間範圍
            if (isset($data['promotional_price']) && $data['promotional_price'] !== null) {
                $this->validatePromotionDates($data);
            }

            $sku = ProductSku::create($data);

            // 如果有提供規格值ID，建立關聯
            if (isset($data['option_value_ids']) && is_array($data['option_value_ids'])) {
                // 驗證規格值是否屬於該商品
                $this->validateOptionValues($productId, $data['option_value_ids']);
                $sku->optionValues()->sync($data['option_value_ids']);
            }

            // 載入關聯資料
            $sku->load(['product:id,name', 'optionValues:id,value,display_value']);

            DB::commit();

            return $sku;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('建立 SKU 失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'product_id' => $productId,
                'data' => $data,
            ]);
            throw $exception;
        }
    }

    /**
     * 更新 SKU
     *
     * @param int|string $skuId
     * @param array $data
     * @return ProductSku
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function updateSku(int|string $skuId, array $data): ProductSku
    {
        DB::beginTransaction();

        try {
            $sku = ProductSku::findOrFail($skuId);
            
            // 如果有提供規格值ID，更新關聯
            if (isset($data['option_value_ids']) && is_array($data['option_value_ids'])) {
                // 驗證規格值是否屬於該商品
                $this->validateOptionValues($sku->product_id, $data['option_value_ids']);
                $sku->optionValues()->sync($data['option_value_ids']);
                unset($data['option_value_ids']);
            }

            // 驗證促銷時間範圍
            // 如果提供了促銷相關欄位，需要驗證
            if (isset($data['promotional_price']) || isset($data['promotion_start_at']) || isset($data['promotion_end_at'])) {
                // 合併現有資料和更新資料進行驗證
                $validationData = array_merge([
                    'promotional_price' => $sku->promotional_price,
                    'promotion_start_at' => $sku->promotion_start_at,
                    'promotion_end_at' => $sku->promotion_end_at,
                ], $data);
                
                // 只有在設置了促銷價格時才需要完整驗證
                if (isset($data['promotional_price']) && $data['promotional_price'] !== null) {
                    $this->validatePromotionDates($validationData, $sku);
                } elseif (isset($data['promotion_start_at']) || isset($data['promotion_end_at'])) {
                    // 如果只更新了時間，檢查時間範圍是否有效
                    if (isset($validationData['promotion_start_at']) && isset($validationData['promotion_end_at'])) {
                        $startAt = is_string($validationData['promotion_start_at']) 
                            ? \Carbon\Carbon::parse($validationData['promotion_start_at']) 
                            : $validationData['promotion_start_at'];
                        
                        $endAt = is_string($validationData['promotion_end_at']) 
                            ? \Carbon\Carbon::parse($validationData['promotion_end_at']) 
                            : $validationData['promotion_end_at'];
                        
                        if ($endAt->lte($startAt)) {
                            throw new \Exception('促銷結束時間必須晚於開始時間');
                        }
                    }
                }
            }

            $sku->update($data);

            // 載入關聯資料
            $sku->load(['product:id,name', 'optionValues:id,value,display_value']);

            DB::commit();

            return $sku;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('更新 SKU 失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'sku_id' => $skuId,
                'data' => $data,
            ]);
            throw $exception;
        }
    }

    /**
     * 驗證規格值是否屬於該商品
     *
     * @param int|string $productId
     * @param array $optionValueIds
     * @return void
     * @throws \Exception
     */
    protected function validateOptionValues(int|string $productId, array $optionValueIds): void
    {
        $validOptionValueIds = DB::table('product_option_values')
            ->join('product_options', 'product_option_values.product_option_id', '=', 'product_options.id')
            ->where('product_options.product_id', $productId)
            ->whereIn('product_option_values.id', $optionValueIds)
            ->pluck('product_option_values.id')
            ->toArray();

        if (count($validOptionValueIds) !== count($optionValueIds)) {
            throw new \Exception('部分規格值不屬於此商品');
        }
    }

    /**
     * 驗證促銷時間範圍
     *
     * @param array $data
     * @param ProductSku|null $existingSku 現有的 SKU（用於更新時驗證）
     * @return void
     * @throws \Exception
     */
    protected function validatePromotionDates(array $data, ?ProductSku $existingSku = null): void
    {
        // 如果設置了促銷價格，必須設置促銷時間範圍
        if (isset($data['promotional_price']) && $data['promotional_price'] !== null) {
            if (!isset($data['promotion_start_at']) || !isset($data['promotion_end_at'])) {
                throw new \Exception('設置促銷價格時，必須同時設置促銷開始時間和結束時間');
            }

            $startAt = is_string($data['promotion_start_at']) 
                ? \Carbon\Carbon::parse($data['promotion_start_at']) 
                : $data['promotion_start_at'];
            
            $endAt = is_string($data['promotion_end_at']) 
                ? \Carbon\Carbon::parse($data['promotion_end_at']) 
                : $data['promotion_end_at'];

            // 檢查結束時間必須晚於開始時間
            if ($endAt->lte($startAt)) {
                throw new \Exception('促銷結束時間必須晚於開始時間');
            }

            // 檢查促銷價格是否合理（更新時檢查是否小於原價）
            if ($existingSku !== null) {
                $originalPrice = $data['price'] ?? $existingSku->price;
                if ($originalPrice !== null && $data['promotional_price'] >= $originalPrice) {
                    throw new \Exception('促銷價格必須小於原價');
                }
            } elseif (isset($data['price']) && $data['price'] !== null) {
                // 建立時如果有設置原價，也檢查促銷價格是否小於原價
                if ($data['promotional_price'] >= $data['price']) {
                    throw new \Exception('促銷價格必須小於原價');
                }
            }
        }
    }
}

