<?php

namespace App\Http\Controllers;

use App\Constants\AppConstants;
use App\Http\Requests\ProductSkuRequest;
use App\Models\Product;
use App\Models\ProductSku;
use App\Services\ProductSkuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class ProductSkuController extends Controller
{
    protected ProductSkuService $productSkuService;

    /**
     * 注入 ProductSkuService
     */
    public function __construct(ProductSkuService $productSkuService)
    {
        $this->productSkuService = $productSkuService;
    }

    /**
     * 建立 SKU
     * POST /api/products/{product}/skus
     */
    public function store(ProductSkuRequest $request, string $product): JsonResponse
    {
        try {
            // 檢查商品是否存在且使用者有權限
            $productModel = Product::findOrFail($product);
            Gate::authorize('update', $productModel);

            $sku = $this->productSkuService->createSku($product, $request->validated());

            return response()->json([
                'success' => true,
                'message' => 'SKU 建立成功',
                'data' => $sku,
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
            Log::error('建立 SKU 失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'product_id' => $product,
                'data' => $request->validated(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '建立 SKU 失敗：' . $exception->getMessage(),
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 取得單一 SKU 詳情
     * GET /api/products/skus/{sku}
     */
    public function show(string $sku): JsonResponse
    {
        try {
            $skuModel = ProductSku::with(['product:id,name', 'optionValues:id,value,display_value'])
                ->findOrFail($sku);
            
            // 檢查權限（商品的擁有者可以查看）
            Gate::authorize('view', $skuModel->product);

            return response()->json([
                'success' => true,
                'message' => '取得 SKU 成功',
                'data' => $skuModel,
            ], AppConstants::HTTP_OK);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            return response()->json([
                'success' => false,
                'message' => 'SKU 不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            return response()->json([
                'success' => false,
                'message' => '您沒有權限執行此操作',
            ], AppConstants::HTTP_FORBIDDEN);
        } catch (\Exception $exception) {
            Log::error('取得 SKU 失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'sku_id' => $sku,
            ]);
            return response()->json([
                'success' => false,
                'message' => '取得 SKU 失敗：' . $exception->getMessage(),
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 更新 SKU
     * PUT /api/products/skus/{sku}
     */
    public function update(ProductSkuRequest $request, string $sku): JsonResponse
    {
        try {
            $skuModel = ProductSku::findOrFail($sku);
            
            // 檢查權限（商品的擁有者可以更新）
            Gate::authorize('update', $skuModel->product);

            $updatedSku = $this->productSkuService->updateSku($sku, $request->validated());

            return response()->json([
                'success' => true,
                'message' => 'SKU 更新成功',
                'data' => $updatedSku,
            ], AppConstants::HTTP_OK);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            return response()->json([
                'success' => false,
                'message' => 'SKU 不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            return response()->json([
                'success' => false,
                'message' => '您沒有權限執行此操作',
            ], AppConstants::HTTP_FORBIDDEN);
        } catch (\Exception $exception) {
            Log::error('更新 SKU 失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'sku_id' => $sku,
                'data' => $request->validated(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '更新 SKU 失敗：' . $exception->getMessage(),
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}



