<?php

namespace App\Http\Controllers;

use App\Models\Image;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SearchController extends Controller
{
    /**
     * 多條件搜尋 API
     * 支援搜尋 Product 和 Image
     */
    public function search(Request $request): JsonResponse
    {
        try {
            $query = $request->input('q', '');
            $type = $request->input('type', 'product'); // product, image, all
            // 支援 query string 或 JSON body 傳 filters
            $filtersInput = $request->input('filters', []);
            $filters = is_array($filtersInput) ? $filtersInput : [];
            $sort = $request->input('sort', 'relevance'); // relevance, created_at, updated_at
            $order = $request->input('order', 'desc'); // asc, desc
            $perPage = (int) $request->input('per_page', 15);
            $page = (int) $request->input('page', 1);

            // 生成快取鍵
            $cacheKey = $this->generateCacheKey($query, $type, $filters, $sort, $order, $perPage, $page);
            
            // 嘗試從快取取得結果
            $cachedResult = Cache::get($cacheKey);
            if ($cachedResult !== null) {
                return response()->json([
                    'success' => true,
                    'message' => '搜尋成功（快取）',
                    'data' => $cachedResult,
                    'cached' => true,
                ]);
            }

            $results = [];

            // 搜尋商品
            if ($type === 'product' || $type === 'all') {
                $products = $this->searchProducts($query, $filters, $sort, $order, $perPage, $page);
                $results['products'] = $products;
            }

            // 搜尋圖片
            if ($type === 'image' || $type === 'all') {
                $images = $this->searchImages($query, $filters, $sort, $order, $perPage, $page);
                $results['images'] = $images;
            }

            // 儲存到快取（15 分鐘）
            Cache::put($cacheKey, $results, now()->addMinutes(15));

            return response()->json([
                'success' => true,
                'message' => '搜尋成功',
                'data' => $results,
                'cached' => false,
            ]);
        } catch (\Exception $e) {
            Log::error('搜尋失敗: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => '搜尋失敗: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 搜尋商品
     */
    protected function searchProducts(string $query, array $filters, string $sort, string $order, int $perPage, int $page)
    {
        $builder = Product::query();

        // 文字搜尋
        if (!empty($query)) {
            $builder->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                  ->orWhere('sku', 'like', "%{$query}%");
            });
        }

        // 應用篩選條件
        if (isset($filters['category_id'])) {
            $builder->where('category_id', $filters['category_id']);
        }

        if (isset($filters['seller_id'])) {
            $builder->where('seller_id', $filters['seller_id']);
        }

        if (isset($filters['is_active'])) {
            $builder->where('is_active', $filters['is_active']);
        }

        if (isset($filters['price_min'])) {
            $builder->where('price', '>=', $filters['price_min']);
        }

        if (isset($filters['price_max'])) {
            $builder->where('price', '<=', $filters['price_max']);
        }

        // 排序
        if ($sort === 'created_at' || $sort === 'updated_at') {
            $builder->orderBy($sort, $order);
        } else {
            // 預設按相關性排序（如果有搜尋關鍵字）
            if (!empty($query)) {
                $builder->orderByRaw("CASE 
                    WHEN name LIKE ? THEN 1 
                    WHEN name LIKE ? THEN 2 
                    WHEN sku LIKE ? THEN 3 
                    ELSE 4 
                END", ["{$query}%", "%{$query}%", "%{$query}%"]);
            }
            $builder->orderBy('created_at', 'desc');
        }

        $paginated = $builder->with(['category:id,name', 'seller:id,name'])
            ->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => $paginated->items(),
            'pagination' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ];
    }

    /**
     * 搜尋圖片
     */
    protected function searchImages(string $query, array $filters, string $sort, string $order, int $perPage, int $page)
    {
        $builder = Image::query();

        // 文字搜尋
        if (!empty($query)) {
            $builder->where(function ($q) use ($query) {
                $q->where('alt_text', 'like', "%{$query}%");
            });
        }

        // 應用篩選條件
        if (isset($filters['imageable_type'])) {
            $builder->where('imageable_type', $filters['imageable_type']);
        }

        if (isset($filters['imageable_id'])) {
            $builder->where('imageable_id', $filters['imageable_id']);
        }

        if (isset($filters['is_primary'])) {
            $builder->where('is_primary', $filters['is_primary']);
        }

        if (isset($filters['mime_type'])) {
            $builder->where('mime_type', $filters['mime_type']);
        }

        if (isset($filters['processing_status'])) {
            $builder->where('processing_status', $filters['processing_status']);
        }

        // 排序
        if ($sort === 'created_at' || $sort === 'updated_at' || $sort === 'sort_order') {
            $builder->orderBy($sort, $order);
        } else {
            // 預設排序
            $builder->orderBy('sort_order', 'asc')
                    ->orderBy('created_at', 'desc');
        }

        $paginated = $builder->with('imageable')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = collect($paginated->items())
            ->map(function ($image) {
                return [
                    'id' => $image->id,
                    'original_url' => $image->original_url,
                    'compressed_url' => $image->compressed_url,
                    'thumbnail_url' => $image->thumbnail_url,
                    'width' => $image->width,
                    'height' => $image->height,
                    'alt_text' => $image->alt_text,
                    'is_primary' => $image->is_primary,
                    'imageable_type' => $image->imageable_type,
                    'imageable_id' => $image->imageable_id,
                ];
            })
            ->values()
            ->all();

        return [
            'data' => $data,
            'pagination' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ];
    }

    /**
     * 生成快取鍵
     */
    protected function generateCacheKey(string $query, string $type, array $filters, string $sort, string $order, int $perPage, int $page): string
    {
        $key = "search:{$type}:{$query}:" . md5(json_encode($filters)) . ":{$sort}:{$order}:{$perPage}:{$page}";
        return $key;
    }

    /**
     * 清除搜尋快取
     */
    public function clearCache(Request $request): JsonResponse
    {
        try {
            // 目前先簡化為清空整個快取 Store
            // 如果之後要更精細地只清除 search:*，可以改用 Redis SCAN + 前綴
            Cache::flush();

            return response()->json([
                'success' => true,
                'message' => '快取清除成功',
            ]);
        } catch (\Exception $e) {
            Log::error('清除快取失敗: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => '清除快取失敗: ' . $e->getMessage(),
            ], 500);
        }
    }
}

