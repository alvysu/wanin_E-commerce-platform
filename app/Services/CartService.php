<?php

namespace App\Services;

use App\Constants\AppConstants;
use App\Models\Cart;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CartService
{
    /**
     * 取得或建立購物車
     * 使用 Cookie 中的 cart_sid 來識別購物車
     *
     * @param Request $request
     * @return Cart
     */
    public function getOrCreateCart(Request $request): Cart
    {
        // 若已登入，使用者購物車優先（以 user_id 辨識）
        $authenticatedUser = $request->user();
        if ($authenticatedUser) {
            return Cart::firstOrCreate(
                ['user_id' => $authenticatedUser->id],
                [
                    'sid' => null,
                    'expires_at' => now()->addDays(AppConstants::CART_USER_EXPIRY_DAYS),
                ]
            );
        }

        // 未登入則使用 Cookie 中的 cart_sid（匿名購物車）
        $sid = $request->cookie(AppConstants::CART_COOKIE_NAME);

        if (!$sid) {
            $sid = Str::uuid()->toString();
        }

        return Cart::firstOrCreate(
            ['sid' => $sid],
            [
                'user_id' => null,
                'expires_at' => now()->addDays(AppConstants::CART_ANONYMOUS_EXPIRY_DAYS),
            ]
        );
    }

    /**
     * 取得或建立會話 ID
     *
     * @param Request $request
     * @return string
     */
    public function getOrCreateSessionId(Request $request): string
    {
        $sid = $request->cookie(AppConstants::CART_COOKIE_NAME);

        if (!$sid) {
            $sid = Str::uuid()->toString();
        }

        return $sid;
    }

    /**
     * 合併匿名購物車到使用者購物車
     *
     * @param Request $request
     * @param string $anonymousSid
     * @return array
     */
    public function mergeAnonymousCartToUser(Request $request, string $anonymousSid): array
    {
        $authenticatedUser = $request->user();
        
        if (!$authenticatedUser) {
            throw new \Exception('需要登入才能合併購物車');
        }
        
        // 取得匿名購物車
        $anonymousCart = Cart::where('sid', $anonymousSid)
            ->whereNull('user_id')
            ->with('items.product.inventory')
            ->first();
        
        if (!$anonymousCart || $anonymousCart->items->isEmpty()) {
            throw new \Exception('沒有需要合併的商品');
        }

        // 取得或建立使用者購物車
        $userCart = Cart::firstOrCreate(
            ['user_id' => $authenticatedUser->id],
            [
                'sid' => null,
                'expires_at' => now()->addDays(AppConstants::CART_USER_EXPIRY_DAYS),
            ]
        );

        $userCart->load('items');

        // 合併商品項目
        $mergeResults = [];
        
        foreach ($anonymousCart->items as $anonymousItem) {
            $existingItem = $userCart->items()
                ->where('product_id', $anonymousItem->product_id)
                ->first();

            if ($existingItem) {
                // 檢查庫存是否足夠
                $availableStock = $anonymousItem->product->inventory->available_stock ?? 0;
                $newQty = $existingItem->qty + $anonymousItem->qty;
                
                // \Log::info("商品 {$anonymousItem->product->name} 合併檢查", [
                //     'existing_qty' => $existingItem->qty,
                //     'anonymous_qty' => $anonymousItem->qty,
                //     'new_qty' => $newQty,
                //     'available_stock' => $availableStock
                // ]);
                
                if ($availableStock >= $newQty) {
                    // 庫存充足，正常合併
                    $existingItem->update(['qty' => $newQty]);
                    $mergeResults[] = "商品 {$anonymousItem->product->name} 數量更新為 {$newQty}";
                } else if ($availableStock > $existingItem->qty) {
                    // 庫存不足，但可以合併部分數量
                    $existingItem->update(['qty' => $availableStock]);
                    $mergeResults[] = "⚠️ 商品 {$anonymousItem->product->name} 庫存不足，已合併到最大可用數量 {$availableStock} (原本需要: {$newQty})";
                } else {
                    // 庫存不足，無法合併，但保持原有數量
                    $mergeResults[] = "⚠️ 商品 {$anonymousItem->product->name} 庫存不足，無法合併，保持原有數量 {$existingItem->qty} (需要: {$newQty}, 可用: {$availableStock})";
                }
            } else {
                // 檢查庫存是否足夠
                $availableStock = $anonymousItem->product->inventory->available_stock ?? 0;
                
                // \Log::info("商品 {$anonymousItem->product->name} 新增檢查", [
                //     'anonymous_qty' => $anonymousItem->qty,
                //     'available_stock' => $availableStock
                // ]);
                
                if ($availableStock >= $anonymousItem->qty) {
                    // 庫存充足，正常新增
                    $userCart->items()->create([
                        'product_id' => $anonymousItem->product_id,
                        'qty' => $anonymousItem->qty,
                    ]);
                    $mergeResults[] = "商品 {$anonymousItem->product->name} 新增到購物車";
                } else if ($availableStock > 0) {
                    // 庫存不足，但可以新增部分數量
                    $userCart->items()->create([
                        'product_id' => $anonymousItem->product_id,
                        'qty' => $availableStock,
                    ]);
                    $mergeResults[] = "⚠️ 商品 {$anonymousItem->product->name} 庫存不足，已新增最大可用數量 {$availableStock} (原本需要: {$anonymousItem->qty})";
                } else {
                    // 庫存為 0，無法新增
                    $mergeResults[] = "⚠️ 商品 {$anonymousItem->product->name} 庫存為 0，無法新增到購物車";
                }
            }
        }
        
        // \Log::info('購物車合併結果', $mergeResults);

        // 刪除匿名購物車
        $anonymousCart->items()->delete();
        $anonymousCart->delete();

        // 回傳購物車和合併結果
        return [
            'cart' => $userCart,
            'merge_results' => $mergeResults
        ];
    }

    /**
     * 清理過期的購物車
     * 
     * @return int 清理的購物車數量
     */
    public function cleanupExpiredCarts(): int
    {
        $expiredCarts = Cart::where('expires_at', '<', now())->get();
        $count = $expiredCarts->count();
        
        foreach ($expiredCarts as $cart) {
            $cart->items()->delete();
            $cart->delete();
        }
        
        return $count;
    }

    /**
     * 取得購物車統計資訊
     * 
     * @param Cart $cart
     * @return array
     */
    public function getCartSummary(Cart $cart): array
    {
        $cart->load('items.product');
        
        $totalItems = $cart->items->sum('qty');
        $totalAmount = $cart->items->sum(function ($item) {
            return $item->product->price * $item->qty;
        });
        
        return [
            'cart_id' => $cart->id,
            'sid' => $cart->sid,
            'total_items' => $totalItems,
            'total_amount' => $totalAmount,
            'items_count' => $cart->items->count(),
            'is_anonymous' => $cart->user_id === null,
            'expires_at' => $cart->expires_at,
        ];
    }
}
