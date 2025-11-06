<?php

namespace App\Http\Controllers;

use App\Constants\AppConstants;
use App\Http\Requests\CategoryRequest;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CategoryController extends Controller
{
    protected CategoryService $categoryService;
    // 類別屬性（有型別）：這裡保留一個 Service 物件

    /**
     * ★ 依賴注入（DI）：Laravel 會自動 new CategoryService 並塞進來
     */
    public function __construct(CategoryService $categoryService)
    {
        $this->categoryService = $categoryService;
    }

    /**
     * 取得所有分類列表（扁平）
     * Request $request：拿查詢參數用（這裡其實沒用到）。
     * JsonResponse：回傳型別提示（在 IDE 看起來更清楚）。
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $categories = $this->categoryService->getAllCategories();

            return response()->json([
                'success' => true,
                'message' => '取得分類列表成功',
                'data' => $categories,
            ], AppConstants::HTTP_OK);
        } catch (\Exception $exception) {
            Log::error('取得分類列表失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '取得分類列表失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 建立新分類（僅 admin）
     */
    public function store(CategoryRequest $request): JsonResponse
    {
        try {
            // 檢查使用者是否為 admin
            if (!$request->user()->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => '您沒有權限執行此操作',
                ], AppConstants::HTTP_FORBIDDEN);
            }
            //$this 是一個特殊的變數，它永遠指向當前正在運行程式碼的物件實例。
            $category = $this->categoryService->createCategory($request->validated());

            return response()->json([
                'success' => true,
                'message' => '分類建立成功',
                'data' => $category,
            ], AppConstants::HTTP_CREATED);
        } catch (\Exception $exception) {
            Log::error('建立分類失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $request->user()?->id,
                'data' => $request->validated(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '建立分類失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 更新分類（僅 admin）
     */
    public function update(CategoryRequest $request, string $id): JsonResponse
    {
        try {
            // 檢查使用者是否為 admin
            if (!$request->user()->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => '您沒有權限執行此操作',
                ], AppConstants::HTTP_FORBIDDEN);
            }

            $category = $this->categoryService->updateCategory($id, $request->validated());

            return response()->json([
                'success' => true,
                'message' => '分類更新成功',
                'data' => $category,
            ], AppConstants::HTTP_OK);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            return response()->json([
                'success' => false,
                'message' => '分類不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Exception $exception) {
            Log::error('更新分類失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $request->user()?->id,
                'category_id' => $id,
                'data' => $request->validated(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '更新分類失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 刪除分類（軟刪除，僅 admin）
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        try {
            // 檢查使用者是否為 admin
            if (!$request->user()->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => '您沒有權限執行此操作',
                ], AppConstants::HTTP_FORBIDDEN);
            }

            $this->categoryService->deleteCategory($id);

            return response()->json([
                'success' => true,
                'message' => '分類刪除成功',
            ], AppConstants::HTTP_OK);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            return response()->json([
                'success' => false,
                'message' => '分類不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Exception $exception) {
            Log::error('刪除分類失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $request->user()?->id,
                'category_id' => $id,
            ]);
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], AppConstants::HTTP_BAD_REQUEST);
        }
    }

    /**
     * 取得分類樹狀結構（選做，快取）
     */
    public function tree(): JsonResponse
    {
        try {
            $tree = $this->categoryService->getCategoryTree();

            return response()->json([
                'success' => true,
                'message' => '取得分類樹成功',
                'data' => $tree,
            ], AppConstants::HTTP_OK);
        } catch (\Exception $exception) {
            Log::error('取得分類樹失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '取得分類樹失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}

