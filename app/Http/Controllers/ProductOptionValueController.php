<?php

namespace App\Http\Controllers;

use App\Constants\AppConstants;
use App\Http\Requests\ProductOptionValueRequest;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Services\ProductOptionValueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class ProductOptionValueController extends Controller
{
    protected ProductOptionValueService $productOptionValueService;

    /**
     * 注入 ProductOptionValueService
     */
    public function __construct(ProductOptionValueService $productOptionValueService)
    {
        $this->productOptionValueService = $productOptionValueService;
    }

    /**
     * 建立規格值
     * POST /api/products/options/{option}/values
     */
    public function store(ProductOptionValueRequest $request, string $option): JsonResponse
    {
        try {
            // 檢查規格是否存在且使用者有權限
            $optionModel = ProductOption::findOrFail($option);
            Gate::authorize('update', $optionModel->product);

            $data = $request->validated();
            $data['product_option_id'] = $option;
            
            $optionValue = $this->productOptionValueService->createOptionValue($option, $data);

            return response()->json([
                'success' => true,
                'message' => '規格值建立成功',
                'data' => $optionValue,
            ], AppConstants::HTTP_CREATED);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            return response()->json([
                'success' => false,
                'message' => '商品規格不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            return response()->json([
                'success' => false,
                'message' => '您沒有權限執行此操作',
            ], AppConstants::HTTP_FORBIDDEN);
        } catch (\Exception $exception) {
            Log::error('建立規格值失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'option_id' => $option,
                'data' => $request->validated(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '建立規格值失敗：' . $exception->getMessage(),
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 更新規格值
     * PUT /api/products/options/values/{value}
     */
    public function update(ProductOptionValueRequest $request, string $value): JsonResponse
    {
        try {
            $optionValueModel = ProductOptionValue::findOrFail($value);
            
            // 檢查權限（商品的擁有者可以更新）
            Gate::authorize('update', $optionValueModel->productOption->product);

            $updatedOptionValue = $this->productOptionValueService->updateOptionValue($value, $request->validated());

            return response()->json([
                'success' => true,
                'message' => '規格值更新成功',
                'data' => $updatedOptionValue,
            ], AppConstants::HTTP_OK);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            return response()->json([
                'success' => false,
                'message' => '規格值不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            return response()->json([
                'success' => false,
                'message' => '您沒有權限執行此操作',
            ], AppConstants::HTTP_FORBIDDEN);
        } catch (\Exception $exception) {
            Log::error('更新規格值失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'value_id' => $value,
                'data' => $request->validated(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '更新規格值失敗：' . $exception->getMessage(),
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 刪除規格值
     * DELETE /api/products/options/values/{value}
     */
    public function destroy(string $value): JsonResponse
    {
        try {
            $optionValueModel = ProductOptionValue::findOrFail($value);
            
            // 檢查權限（商品的擁有者可以刪除）
            Gate::authorize('update', $optionValueModel->productOption->product);

            $this->productOptionValueService->deleteOptionValue($value);

            return response()->json([
                'success' => true,
                'message' => '規格值刪除成功',
            ], AppConstants::HTTP_OK);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            return response()->json([
                'success' => false,
                'message' => '規格值不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            return response()->json([
                'success' => false,
                'message' => '您沒有權限執行此操作',
            ], AppConstants::HTTP_FORBIDDEN);
        } catch (\Exception $exception) {
            Log::error('刪除規格值失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'value_id' => $value,
            ]);
            return response()->json([
                'success' => false,
                'message' => '刪除規格值失敗：' . $exception->getMessage(),
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}



