<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    /**
     * 查看任何商品列表（所有人都可以）
     */
    public function viewAny(?User $user): bool
    {
        return true;
    }

    /**
     * 查看單一商品（所有人都可以）
     */
    public function view(?User $user, Product $product): bool
    {
        return true;
    }

    /**
     * 建立商品（僅 seller）
     */
    public function create(User $user): bool
    {
        // 檢查使用者的 role 是否為 "seller"
        return $user->isSeller();
    }

    /**
     * 
     * 更新商品（僅商品的擁有者 seller）
     */
    public function update(User $user, Product $product): bool
    {
        // 兩個條件都要滿足：
        // 1. 使用者是 seller
        // 2. 這個商品是這個 seller 的
        return $user->isSeller() && $product->seller_id === $user->id;
    }

    /**
     * 刪除商品（僅商品的擁有者 seller）
     */
    public function delete(User $user, Product $product): bool
    {
        return $user->isSeller() && $product->seller_id === $user->id;
    }
}

