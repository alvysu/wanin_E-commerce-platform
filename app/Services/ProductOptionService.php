<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductOption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProductOptionService
{
    /**
     * 建立商品規格
     *
     * @param int|string $productId
     * @param array $data
     * @return ProductOption
     * @throws \Exception
     */
    public function createOption(int|string $productId, array $data): ProductOption
    {
        DB::beginTransaction();

        try {
            // 確認商品存在且屬於當前使用者
            $product = Product::findOrFail($productId);
            
            // 檢查是否有未刪除的相同規格
            $exists = ProductOption::where('name', $data['name'])
                ->where('product_id', $productId)
                ->whereNull('deleted_at')
                ->exists();
            
            if ($exists) {
                throw new \Exception('此商品已存在相同名稱的規格');
            }
            
            // 檢查是否有已刪除的相同規格，如果有則永久刪除（避免唯一約束衝突）
            $deletedOption = ProductOption::withTrashed()
                ->where('name', $data['name'])
                ->where('product_id', $productId)
                ->whereNotNull('deleted_at')
                ->first();
            
            if ($deletedOption) {
                // 檢查是否有 SKU 使用此規格的規格值
                $hasSkus = DB::table('product_sku_option_values')
                    ->join('product_option_values', 'product_sku_option_values.product_option_value_id', '=', 'product_option_values.id')
                    ->where('product_option_values.product_option_id', $deletedOption->id)
                    ->exists();
                
                if ($hasSkus) {
                    throw new \Exception('無法重新建立規格，已有 SKU 使用此規格的規格值');
                }
                
                // 永久刪除已刪除的規格（包括相關的規格值）
                $deletedOption->forceDelete();
            }
            
            $data['product_id'] = $productId;
            $data['sort_order'] = $data['sort_order'] ?? 0;
            $data['is_active'] = $data['is_active'] ?? true;

            $option = ProductOption::create($data);

            // 載入關聯資料
            $option->load('product:id,name');

            DB::commit();

            return $option;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('建立商品規格失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'product_id' => $productId,
                'data' => $data,
            ]);
            throw $exception;
        }
    }

    /**
     * 更新商品規格
     *
     * @param int|string $optionId
     * @param array $data
     * @return ProductOption
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function updateOption(int|string $optionId, array $data): ProductOption
    {
        DB::beginTransaction();

        try {
            $option = ProductOption::findOrFail($optionId);
            
            // 如果更新 name，檢查唯一性
            if (isset($data['name'])) {
                $exists = ProductOption::where('name', $data['name'])
                    ->where('product_id', $option->product_id)
                    ->where('id', '!=', $optionId)
                    ->whereNull('deleted_at')
                    ->exists();
                
                if ($exists) {
                    throw new \Exception('此商品已存在相同名稱的規格');
                }
            }
            
            $option->update($data);

            // 載入關聯資料
            $option->load('product:id,name');

            DB::commit();

            return $option;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('更新商品規格失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'option_id' => $optionId,
                'data' => $data,
            ]);
            throw $exception;
        }
    }

    /**
     * 刪除商品規格（軟刪除）
     *
     * @param int|string $optionId
     * @return bool
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function deleteOption(int|string $optionId): bool
    {
        DB::beginTransaction();

        try {
            $option = ProductOption::findOrFail($optionId);
            
            // 檢查是否有 SKU 使用此規格的規格值
            $hasSkus = DB::table('product_sku_option_values')
                ->join('product_option_values', 'product_sku_option_values.product_option_value_id', '=', 'product_option_values.id')
                ->where('product_option_values.product_option_id', $optionId)
                ->exists();

            if ($hasSkus) {
                throw new \Exception('無法刪除規格，已有 SKU 使用此規格的規格值');
            }

            $option->delete();

            DB::commit();

            return true;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('刪除商品規格失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'option_id' => $optionId,
            ]);
            throw $exception;
        }
    }
}

