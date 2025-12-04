<?php

namespace App\Http\Controllers;

use App\Constants\AppConstants;
use App\Http\Requests\ProductOptionRequest;
use App\Models\Product;
use App\Models\ProductOption;
use App\Services\ProductOptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class ProductOptionController extends Controller
{
    protected ProductOptionService $productOptionService;

    /**
     * 注入 ProductOptionService
     */
    public function __construct(ProductOptionService $productOptionService)
    {
        $this->productOptionService = $productOptionService;
    }

    /**
     * 建立商品規格
     * POST /api/products/{product}/options
     */
    public function store(ProductOptionRequest $request, string $product): JsonResponse
    {
        try {
            // 檢查商品是否存在且使用者有權限
            $productModel = Product::findOrFail($product);
            Gate::authorize('update', $productModel);

            $option = $this->productOptionService->createOption($product, $request->validated());

            return response()->json([
                'success' => true,
                'message' => '商品規格建立成功',
                'data' => $option,
            ], AppConstants::HTTP_CREATED);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            return response()->json([
                'success' => false,
                'message' => '商品不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            return response()->json([
                'success' => false,
                'message' => '您沒有權限執行此操作',
            ], AppConstants::HTTP_FORBIDDEN);
        } catch (\Exception $exception) {
            Log::error('建立商品規格失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'product_id' => $product,
                'data' => $request->validated(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '建立商品規格失敗：' . $exception->getMessage(),
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 更新商品規格
     * PUT /api/products/options/{option}
     */
    public function update(ProductOptionRequest $request, string $option): JsonResponse
    {
        try {
            $optionModel = ProductOption::findOrFail($option);
            
            // 檢查權限（商品的擁有者可以更新）
            Gate::authorize('update', $optionModel->product);

            $updatedOption = $this->productOptionService->updateOption($option, $request->validated());

            return response()->json([
                'success' => true,
                'message' => '商品規格更新成功',
                'data' => $updatedOption,
            ], AppConstants::HTTP_OK);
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
            Log::error('更新商品規格失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'option_id' => $option,
                'data' => $request->validated(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '更新商品規格失敗：' . $exception->getMessage(),
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 刪除商品規格
     * DELETE /api/products/options/{option}
     */
    public function destroy(string $option): JsonResponse
    {
        try {
            $optionModel = ProductOption::findOrFail($option);
            
            // 檢查權限（商品的擁有者可以刪除）
            Gate::authorize('update', $optionModel->product);

            $this->productOptionService->deleteOption($option);

            return response()->json([
                'success' => true,
                'message' => '商品規格刪除成功',
            ], AppConstants::HTTP_OK);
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
            Log::error('刪除商品規格失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'option_id' => $option,
            ]);
            return response()->json([
                'success' => false,
                'message' => '刪除商品規格失敗：' . $exception->getMessage(),
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}



