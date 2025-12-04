<?php

namespace App\Services;

use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProductOptionValueService
{
    /**
     * 建立規格值
     *
     * @param int|string $optionId
     * @param array $data
     * @return ProductOptionValue
     * @throws \Exception
     */
    public function createOptionValue(int|string $optionId, array $data): ProductOptionValue
    {
        DB::beginTransaction();

        try {
            // 確認規格存在
            $option = ProductOption::findOrFail($optionId);
            
            // 檢查是否有未刪除的相同規格值
            $exists = ProductOptionValue::where('value', $data['value'])
                ->where('product_option_id', $optionId)
                ->whereNull('deleted_at')
                ->exists();
            
            if ($exists) {
                throw new \Exception('此規格已存在相同值的規格值');
            }
            
            // 檢查是否有已刪除的相同規格值，如果有則永久刪除（避免唯一約束衝突）
            $deletedValue = ProductOptionValue::withTrashed()
                ->where('value', $data['value'])
                ->where('product_option_id', $optionId)
                ->whereNotNull('deleted_at')
                ->first();
            
            if ($deletedValue) {
                // 檢查是否有 SKU 使用此規格值
                $hasSkus = DB::table('product_sku_option_values')
                    ->where('product_option_value_id', $deletedValue->id)
                    ->exists();
                
                if ($hasSkus) {
                    throw new \Exception('無法重新建立規格值，已有 SKU 使用此規格值');
                }
                
                // 永久刪除已刪除的規格值
                $deletedValue->forceDelete();
            }
            
            $data['product_option_id'] = $optionId;
            $data['sort_order'] = $data['sort_order'] ?? 0;
            $data['is_active'] = $data['is_active'] ?? true;

            $optionValue = ProductOptionValue::create($data);

            // 載入關聯資料
            $optionValue->load('productOption:id,name,display_name');

            DB::commit();

            return $optionValue;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('建立規格值失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'option_id' => $optionId,
                'data' => $data,
            ]);
            throw $exception;
        }
    }

    /**
     * 更新規格值
     *
     * @param int|string $valueId
     * @param array $data
     * @return ProductOptionValue
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function updateOptionValue(int|string $valueId, array $data): ProductOptionValue
    {
        DB::beginTransaction();

        try {
            $optionValue = ProductOptionValue::findOrFail($valueId);
            
            // 如果更新 value，檢查唯一性
            if (isset($data['value'])) {
                $exists = ProductOptionValue::where('value', $data['value'])
                    ->where('product_option_id', $optionValue->product_option_id)
                    ->where('id', '!=', $valueId)
                    ->whereNull('deleted_at')
                    ->exists();
                
                if ($exists) {
                    throw new \Exception('此規格已存在相同值的規格值');
                }
            }
            
            $optionValue->update($data);

            // 載入關聯資料
            $optionValue->load('productOption:id,name,display_name');

            DB::commit();

            return $optionValue;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('更新規格值失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'value_id' => $valueId,
                'data' => $data,
            ]);
            throw $exception;
        }
    }

    /**
     * 刪除規格值（軟刪除）
     *
     * @param int|string $valueId
     * @return bool
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function deleteOptionValue(int|string $valueId): bool
    {
        DB::beginTransaction();

        try {
            $optionValue = ProductOptionValue::findOrFail($valueId);
            
            // 檢查是否有 SKU 使用此規格值
            $hasSkus = DB::table('product_sku_option_values')
                ->where('product_option_value_id', $valueId)
                ->exists();

            if ($hasSkus) {
                throw new \Exception('無法刪除規格值，已有 SKU 使用此規格值');
            }

            $optionValue->delete();

            DB::commit();

            return true;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('刪除規格值失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'value_id' => $valueId,
            ]);
            throw $exception;
        }
    }
}

