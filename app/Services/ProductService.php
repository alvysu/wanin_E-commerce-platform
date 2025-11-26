<?php

namespace App\Services;

use App\Constants\AppConstants;
use App\Models\Product;
use App\Models\ProductSku;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProductService
{
    /**
     * 取得商品列表（含篩選和分頁）
     *
     * @param array $filters ['q' => 搜尋關鍵字, 'category_id' => 分類ID, 'seller_id' => 賣家ID]
     * @param int $perPage 每頁筆數
     * @return LengthAwarePaginator
     */
    public function getProducts(array $filters = [], int $perPage = null): LengthAwarePaginator
    {
        // 使用預設值或傳入的值
        $perPage = $perPage ?? AppConstants::PAGINATION_DEFAULT_PER_PAGE;
        
        //建立一個「可連鎖的查詢建構器」物件，等於 select * from products 的起點，但還沒打 DB
        $query = Product::query();

        // 避免 N+1 問題，預載入關聯
        $query->with(['category:id,name', 'seller:id,name,email']);

        // 篩選：關鍵字搜尋（商品名稱或 SKU）
        if (!empty($filters['q'])) {
            $keyword = $filters['q'];
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                  ->orWhere('sku', 'like', "%{$keyword}%");
            });
        }

        // 篩選：分類
        if (!empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        // 篩選：賣家
        if (!empty($filters['seller_id'])) {
            $query->where('seller_id', $filters['seller_id']);
        }

        // 排序
        $query->orderBy('id', 'desc');
        // 這裡才執行查詢
        return $query->paginate($perPage);
    }

    /**
     * 取得單一商品
     *
     * @param int|string $id
     * @return Product
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function getProduct(int|string $id): Product
    {
        return Product::with(['category:id,name', 'seller:id,name,email'])
            ->findOrFail($id);
    }

    /**
     * 建立商品
     *
     * @param array $data
     * @param User $seller
     * @return Product
     * @throws \Exception
     */
    public function createProduct(array $data, User $seller): Product
    {
        DB::beginTransaction();

        try {
            // 設定 seller_id
            $data['seller_id'] = $seller->id;
            
            // 提取庫存相關資料（如果提供）
            $stockQty = $data['stock_qty'] ?? 0;
            $safetyStock = $data['safety_stock'] ?? 0;
            unset($data['stock_qty'], $data['safety_stock']);
            
            //Product.php中$fillable 屬性宣告了哪些欄位可以透過 Product::create($data) 進行批量賦值。
            $product = Product::create($data);

            // 自動建立預設 SKU
            ProductSku::create([
                'product_id' => $product->id,
                'sku_code' => 'DEFAULT-' . $product->id . '-' . time(),
                'price' => null, // 使用商品預設價格
                'stock_qty' => $stockQty,
                'safety_stock' => $safetyStock,
                'is_default' => true,
                'is_active' => true,
            ]);

            // 載入關聯資料
            $product->load(['category:id,name', 'seller:id,name,email', 'defaultSku']);

            DB::commit();

            return $product;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('建立商品失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'data' => $data,
                'seller_id' => $seller->id,
            ]);
            throw $exception;
        }
    }

    /**
     * 更新商品
     *
     * @param int|string $id
     * @param array $data
     * @return Product
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function updateProduct(int|string $id, array $data): Product
    {
        DB::beginTransaction();

        try {
            // 移除 SKU 欄位，不允許更新 SKU
            unset($data['sku']);
            
            $product = Product::findOrFail($id);
            $product->update($data);

            // 載入關聯資料
            $product->load(['category:id,name', 'seller:id,name,email']);

            DB::commit();

            return $product;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('更新商品失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'product_id' => $id,
                'data' => $data,
            ]);
            throw $exception;
        }
    }

    /**
     * 刪除商品（軟刪除）
     *
     * @param int|string $id
     * @return bool
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function deleteProduct(int|string $id): bool
    {
        DB::beginTransaction();

        try {
            $product = Product::findOrFail($id);
            $product->delete();

            DB::commit();

            return true;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('刪除商品失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'product_id' => $id,
            ]);
            throw $exception;
        }
    }

    /**
     * 檢查商品是否屬於特定賣家
     *
     * @param int|string $productId
     * @param int|string $sellerId
     * @return bool
     */
    public function isProductOwnedBySeller(int|string $productId, int|string $sellerId): bool
    {
        return Product::where('id', $productId)
            ->where('seller_id', $sellerId)
            ->exists();
    }

    /**
     * 取得賣家的商品列表
     *
     * @param int|string $sellerId
     * @param array $filters
     * @param int|null $perPage
     * @return LengthAwarePaginator
     */
    public function getSellerProducts(int|string $sellerId, array $filters = [], int $perPage = null): LengthAwarePaginator
    {
        $filters['seller_id'] = $sellerId;
        return $this->getProducts($filters, $perPage);
    }
}

