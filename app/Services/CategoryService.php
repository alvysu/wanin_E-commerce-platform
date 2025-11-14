<?php

namespace App\Services;

use App\Constants\AppConstants;
use App\Jobs\ClearCategoryTreeCache;
use App\Models\Category;//在模型上定義好關聯 parent、children、products
use Illuminate\Database\Eloquent\Collection;//宣告回傳型別用
use Illuminate\Support\Facades\Cache;//做樹狀結構的快取
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CategoryService
{
    /**
     * 取得所有分類列表（扁平）
     */
    public function getAllCategories(): Collection
    {
        return Category::query()
            ->with('parent:id,name')
            ->orderBy('parent_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * 建立新分類
     *
     * @param array $data
     * @return Category
     * @throws \Exception
     */
    public function createCategory(array $data): Category
    {
        DB::beginTransaction();

        try {
            //:: 用於存取類別的靜態成員（不需要建立物件實例）
            // PHP 自動呼叫 __callStatic('create', [$data])
            // Laravel 內部做的事：
            // 1. 建立一個新的 Category 實例
            //    $instance = new Category();
            // 2. 在這個實例上呼叫 create 方法
            //    $instance->create($data);
            // 3. create 方法內部會：
            //    - 建立新的 Category 物件
            //    - 填充資料
            //    - 存入資料庫
            //    - 返回這個物件
            $category = Category::create($data);

            // 清除 tree 快取
            $this->clearTreeCache();

            DB::commit();

            return $category;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('建立分類失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'data' => $data,
            ]);
            throw $exception;// ★把錯誤繼續拋出去，讓 Controller/全域 Handler 回應給前端
        }
    }

    /**
     * 更新分類
     *
     * @param int|string $id
     * @param array $data
     * @return Category
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function updateCategory(int|string $id, array $data): Category
    {
        DB::beginTransaction();

        try {
            $category = Category::findOrFail($id);// 找不到會自動丟 ModelNotFoundException
            $category->update($data);

            // 清除 tree 快取
            $this->clearTreeCache();

            DB::commit();

            return $category->fresh();
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('更新分類失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'category_id' => $id,
                'data' => $data,
            ]);
            throw $exception;
        }
    }

    /**
     * 刪除分類（軟刪除）
     *
     * @param int|string $id
     * @return bool
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     * @throws \Exception
     */
    public function deleteCategory(int|string $id): bool
    {
        DB::beginTransaction();

        try {
            $category = Category::findOrFail($id);

            // 保護性檢查：底下不能有 child / product
            if ($category->children()->count() > 0) {
                throw new \Exception('無法刪除：此分類下還有子分類');
            }

            // 檢查是否有商品
            if ($category->products()->count() > 0) {
                throw new \Exception('無法刪除：此分類下還有商品');
            }

            $category->delete();

            // 清除 tree 快取
            $this->clearTreeCache();

            DB::commit();

            return true;
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('刪除分類失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'category_id' => $id,
            ]);
            throw $exception;
        }
    }

    /**
     * 取得分類樹狀結構（快取）
     * 使用迭代方式，只需一次資料庫查詢
     */
    public function getCategoryTree(): array
    {
        return Cache::remember('categories_tree', AppConstants::CACHE_CATEGORY_TREE_SECONDS, function () {
            // 一次查詢所有分類（不使用 with，減少 N+1 問題）
            $categories = Category::orderBy('parent_id')->orderBy('id')->get();
            return $this->buildTreeIterative($categories);
        });
    }

    /**
     * 建立分類樹狀結構（迭代方式 - 兩趟掃描）
     * 優點：
     * - 只需一次資料庫查詢
     * - 不會有遞迴深度限制
     * - 效能較好，適合中大型資料
     * - 使用兩趟掃描，確保父子關係正確建立
     *
     * @param \Illuminate\Database\Eloquent\Collection $categories
     * @return array
     */
    private function buildTreeIterative($categories): array
    {
        $tree = [];
        $lookup = [];

        // 第一趟：建立所有節點到 $lookup（先把所有節點都放進去）
        foreach ($categories as $category) {
            $lookup[$category->id] = [
                'id' => $category->id,
                'name' => $category->name,
                'parent_id' => $category->parent_id,
                'is_active' => $category->is_active,
                'created_at' => $category->created_at,
                'updated_at' => $category->updated_at,
                'children' => []  // 預先建立 children 陣列
            ];
        }

        // 第二趟：建立父子關係（這時所有節點都已經在 $lookup 中了）
        foreach ($lookup as $id => &$node) {
            if ($node['parent_id'] === null) {
                // 根節點：直接加入 $tree
                $tree[] =& $node;
            } else {
                // 子節點：加入父節點的 children
                // 這時父節點一定已經在 $lookup 中了
                if (isset($lookup[$node['parent_id']])) {
                    $lookup[$node['parent_id']]['children'][] =& $node;
                }
                // 如果父節點不存在（資料不一致），這個節點會被忽略
            }
        }
        unset($node);  // ⚠️ 重要：解除引用，避免後續誤用

        // 清理沒有子節點的 children 陣列（可選）
        $this->cleanEmptyChildren($tree);

        return $tree;
    }

    /**
     * 清理空的 children 陣列（遞迴）
     * 如果節點沒有子節點，移除 children 鍵
     *
     * @param array &$nodes
     * @return void
     */
    private function cleanEmptyChildren(array &$nodes): void
    {
        foreach ($nodes as &$node) {
            if (isset($node['children']) && !empty($node['children'])) {
                $this->cleanEmptyChildren($node['children']);
            } elseif (isset($node['children']) && empty($node['children'])) {
                unset($node['children']);
            }
        }
        unset($node);  // ⚠️ 重要：解除引用，避免後續誤用
    }

    /**
     * 清除分類樹快取
     */
    private function clearTreeCache(): void
    {
        ClearCategoryTreeCache::dispatch()->afterCommit();
    }
}

