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
        // seller 或 admin 可建立商品
        return $user->isSeller() || $user->isAdmin();
    }

    /**
     * 
     * 更新商品（僅商品的擁有者 seller）
     */
    public function update(User $user, Product $product): bool
    {
        // admin 擁有所有權限；否則僅限商品擁有者 seller
        if ($user->isAdmin()) {
            return true;
        }
        return $user->isSeller() && $product->seller_id === $user->id;
    }

    /**
     * 刪除商品（僅商品的擁有者 seller）
     */
    public function delete(User $user, Product $product): bool
    {
        // admin 擁有所有權限；否則僅限商品擁有者 seller
        if ($user->isAdmin()) {
            return true;
        }
        return $user->isSeller() && $product->seller_id === $user->id;
    }
}

