<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImageUploadRequest;
use App\Models\Image;
use App\Services\ImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ImageController extends Controller
{
    protected ImageService $imageService;

    /**
     * 注入 ImageService
     */
    public function __construct(ImageService $imageService)
    {
        $this->imageService = $imageService;
    }

    /**
     * 上傳多張圖片
     */
    public function upload(ImageUploadRequest $request): JsonResponse
    {
        try {
            $imageableType = $request->input('imageable_type');
            $imageableId = $request->input('imageable_id');
            $files = $request->file('images');
            $altTexts = $request->input('alt_text', []);
            $primaryIndex = $request->input('is_primary');

            // 取得關聯物件
            $imageable = $imageableType::findOrFail($imageableId);

            // 檢查權限
            $user = $request->user();
            if (!$this->canManageImageable($user, $imageable)) {
                return response()->json([
                    'success' => false,
                    'message' => '您沒有權限操作此資源的圖片',
                ], 403);
            }

            // 驗證主圖索引
            if ($primaryIndex !== null && ($primaryIndex < 0 || $primaryIndex >= count($files))) {
                return response()->json([
                    'success' => false,
                    'message' => '主圖索引超出範圍',
                ], 422);
            }

            // 上傳圖片
            $images = $this->imageService->uploadImages($files, $imageable, $altTexts, $primaryIndex);

            return response()->json([
                'success' => true,
                'message' => '圖片上傳成功',
                'data' => collect($images)->map(function ($image) {
                    return [
                        'id' => $image->id,
                        'original_url' => $image->original_url,
                        'compressed_url' => $image->compressed_url,
                        'thumbnail_url' => $image->thumbnail_url,
                        'width' => $image->width,
                        'height' => $image->height,
                        'file_size' => $image->file_size,
                        'mime_type' => $image->mime_type,
                        'sort_order' => $image->sort_order,
                        'alt_text' => $image->alt_text,
                        'is_primary' => $image->is_primary,
                        'processing_status' => $image->processing_status,
                    ];
                })->values()->all(),
            ], 201);
        } catch (\Exception $e) {
            Log::error('圖片上傳失敗: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => '圖片上傳失敗: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 取得圖片列表
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $imageableType = $request->input('imageable_type');
            $imageableId = $request->input('imageable_id');

            if (!$imageableType || !$imageableId) {
                return response()->json([
                    'success' => false,
                    'message' => '請提供 imageable_type 和 imageable_id',
                ], 400);
            }

            // 驗證 imageable_type 是否為允許的類型（防止類別注入攻擊）
            $allowedTypes = [
                'App\Models\Product',
                'App\Models\Category',
            ];
            
            if (!in_array($imageableType, $allowedTypes, true)) {
                return response()->json([
                    'success' => false,
                    'message' => '無效的關聯類型',
                ], 422);
            }

            $imageable = $imageableType::findOrFail($imageableId);
            $images = $this->imageService->getImages($imageable);

            return response()->json([
                'success' => true,
                'message' => '取得圖片列表成功',
                'data' => $images->map(function ($image) {
                    return [
                        'id' => $image->id,
                        'original_url' => $image->original_url,
                        'compressed_url' => $image->compressed_url,
                        'thumbnail_url' => $image->thumbnail_url,
                        'width' => $image->width,
                        'height' => $image->height,
                        'file_size' => $image->file_size,
                        'mime_type' => $image->mime_type,
                        'sort_order' => $image->sort_order,
                        'alt_text' => $image->alt_text,
                        'is_primary' => $image->is_primary,
                        'processing_status' => $image->processing_status,
                        'created_at' => $image->created_at,
                        'updated_at' => $image->updated_at,
                    ];
                }),
            ]);
        } catch (\Exception $e) {
            Log::error('取得圖片列表失敗: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => '取得圖片列表失敗: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 取得單一圖片資訊
     */
    public function show(int $id): JsonResponse
    {
        try {
            $image = Image::findOrFail($id);

            return response()->json([
                'success' => true,
                'message' => '取得圖片資訊成功',
                'data' => [
                    'id' => $image->id,
                    'imageable_type' => $image->imageable_type,
                    'imageable_id' => $image->imageable_id,
                    'original_url' => $image->original_url,
                    'compressed_url' => $image->compressed_url,
                    'thumbnail_url' => $image->thumbnail_url,
                    'width' => $image->width,
                    'height' => $image->height,
                    'file_size' => $image->file_size,
                    'mime_type' => $image->mime_type,
                    'sort_order' => $image->sort_order,
                    'alt_text' => $image->alt_text,
                    'is_primary' => $image->is_primary,
                    'processing_status' => $image->processing_status,
                    'created_at' => $image->created_at,
                    'updated_at' => $image->updated_at,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('取得圖片資訊失敗: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => '取得圖片資訊失敗: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 更新圖片排序
     */
    public function updateSortOrder(Request $request): JsonResponse
    {
        $request->validate([
            'image_ids' => ['required', 'array', 'min:1'],
            'image_ids.*' => ['required', 'integer', 'exists:images,id'],
        ]);

        try {
            $imageIds = $request->input('image_ids');
            
            // 檢查是否有重複的 ID
            if (count($imageIds) !== count(array_unique($imageIds))) {
                return response()->json([
                    'success' => false,
                    'message' => '圖片 ID 不能重複',
                ], 422);
            }
            
            $user = $request->user();

            // 檢查所有圖片是否屬於同一個 imageable，並檢查權限
            $images = Image::whereIn('id', $imageIds)->get();
            if ($images->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => '找不到指定的圖片',
                ], 404);
            }

            // 檢查所有圖片是否屬於同一個 imageable
            $firstImage = $images->first();
            $imageableType = $firstImage->imageable_type;
            $imageableId = $firstImage->imageable_id;

            if ($images->some(function ($image) use ($imageableType, $imageableId) {
                return $image->imageable_type !== $imageableType || $image->imageable_id !== $imageableId;
            })) {
                return response()->json([
                    'success' => false,
                    'message' => '所有圖片必須屬於同一個資源',
                ], 422);
            }

            // 取得關聯物件並檢查權限
            $imageable = $imageableType::findOrFail($imageableId);
            if (!$this->canManageImageable($user, $imageable)) {
                return response()->json([
                    'success' => false,
                    'message' => '您沒有權限操作此資源的圖片',
                ], 403);
            }

            $this->imageService->updateSortOrder($imageIds);

            return response()->json([
                'success' => true,
                'message' => '圖片排序更新成功',
            ]);
        } catch (\Exception $e) {
            Log::error('更新圖片排序失敗: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => '更新圖片排序失敗: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 設定主圖
     */
    public function setPrimary(int $id): JsonResponse
    {
        try {
            $image = Image::findOrFail($id);
            $user = request()->user();

            // 檢查權限
            $imageable = $image->imageable;
            if (!$this->canManageImageable($user, $imageable)) {
                return response()->json([
                    'success' => false,
                    'message' => '您沒有權限操作此資源的圖片',
                ], 403);
            }

            $this->imageService->setPrimary($image);

            return response()->json([
                'success' => true,
                'message' => '設定主圖成功',
            ]);
        } catch (\Exception $e) {
            Log::error('設定主圖失敗: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => '設定主圖失敗: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 刪除圖片
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $image = Image::findOrFail($id);
            $user = request()->user();

            // 檢查權限
            $imageable = $image->imageable;
            if (!$this->canManageImageable($user, $imageable)) {
                return response()->json([
                    'success' => false,
                    'message' => '您沒有權限操作此資源的圖片',
                ], 403);
            }

            $this->imageService->deleteImage($image);

            return response()->json([
                'success' => true,
                'message' => '圖片刪除成功',
            ]);
        } catch (\Exception $e) {
            Log::error('刪除圖片失敗: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => '刪除圖片失敗: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 檢查用戶是否有權限管理指定資源的圖片
     *
     * @param \App\Models\User|null $user
     * @param \Illuminate\Database\Eloquent\Model $imageable
     * @return bool
     */
    protected function canManageImageable($user, $imageable): bool
    {
        if (!$user) {
            return false;
        }

        // Admin 擁有所有權限
        if ($user->isAdmin()) {
            return true;
        }

        // 檢查 Product 權限
        if ($imageable instanceof \App\Models\Product) {
            return $user->isSeller() && $imageable->seller_id === $user->id;
        }

        // 檢查 Category 權限（目前只有 admin 可以管理分類圖片）
        if ($imageable instanceof \App\Models\Category) {
            return $user->isAdmin();
        }

        return false;
    }
}

