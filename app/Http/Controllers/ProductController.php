<?php

namespace App\Http\Controllers;

use App\Constants\AppConstants;
use App\Http\Requests\ProductRequest;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class ProductController extends Controller
{
    protected ProductService $productService;

    /**
     * 注入 ProductService
     */
    public function __construct(ProductService $productService)
    {
        $this->productService = $productService;
    }

    /**
     * 取得商品列表
     * 支援篩選：q (搜尋商品名稱), category_id, seller_id
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $filters = [
                'q' => $request->input('q'),
                'category_id' => $request->input('category_id'),
                'seller_id' => $request->input('seller_id'),
            ];

            $perPage = $request->input('per_page', AppConstants::PAGINATION_DEFAULT_PER_PAGE);
            //dump($filters,$perPage);
            $products = $this->productService->getProducts($filters, $perPage);
            //dd($products);

            return response()->json([
                'success' => true,
                'message' => '取得商品列表成功',
                'data' => $products->items(),
                'pagination' => [
                    'current_page' => $products->currentPage(),
                    'last_page' => $products->lastPage(),
                    'per_page' => $products->perPage(),
                    'total' => $products->total(),
                ],
            ], AppConstants::HTTP_OK);
        } catch (\Exception $exception) {
            Log::error('取得商品列表失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'filters' => $filters,
            ]);
            return response()->json([
                'success' => false,
                'message' => '取得商品列表失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 取得單一商品
     */
    public function show(string $id): JsonResponse
    {
        try {
            $product = $this->productService->getProduct($id);

            return response()->json([
                'success' => true,
                'message' => '取得商品成功',
                'data' => $product,
            ], AppConstants::HTTP_OK);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            return response()->json([
                'success' => false,
                'message' => '商品不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Exception $exception) {
            Log::error('取得商品失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'product_id' => $id,
            ]);
            return response()->json([
                'success' => false,
                'message' => '取得商品失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 建立商品（僅 seller）
     */
    public function store(ProductRequest $request): JsonResponse
    {
        try {
            // 檢查權限
            Gate::authorize('create', Product::class);

            $product = $this->productService->createProduct(
                $request->validated(),
                $request->user()
            );

            return response()->json([
                'success' => true,
                'message' => '商品建立成功',
                'data' => $product,
            ], AppConstants::HTTP_CREATED);
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            return response()->json([
                'success' => false,
                'message' => '您沒有權限執行此操作',
            ], AppConstants::HTTP_FORBIDDEN);
        } catch (\Exception $exception) {
            Log::error('建立商品失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $request->user()?->id,
                'data' => $request->validated(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '建立商品失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 更新商品（僅商品擁有者 seller）
     */
    public function update(ProductRequest $request, string $id): JsonResponse
    {
        try {
            $product = Product::findOrFail($id);

            // 檢查權限（僅商品的擁有者可以更新）
            Gate::authorize('update', $product);

            $updatedProduct = $this->productService->updateProduct($id, $request->validated());

            return response()->json([
                'success' => true,
                'message' => '商品更新成功',
                'data' => $updatedProduct,
            ], AppConstants::HTTP_OK);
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
            Log::error('更新商品失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $request->user()?->id,
                'product_id' => $id,
                'data' => $request->validated(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '更新商品失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 刪除商品（軟刪除，僅商品擁有者 seller）
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $product = Product::findOrFail($id);

            // 檢查權限（僅商品的擁有者可以刪除）
            Gate::authorize('delete', $product);

            $this->productService->deleteProduct($id);

            return response()->json([
                'success' => true,
                'message' => '商品刪除成功',
            ], AppConstants::HTTP_OK);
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
            Log::error('刪除商品失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'product_id' => $id,
            ]);
            return response()->json([
                'success' => false,
                'message' => '刪除商品失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}

