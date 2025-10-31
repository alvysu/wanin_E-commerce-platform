<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class CartController extends Controller
{
    protected CartService $cartService;

    public function __construct(CartService $cartService)
    {
        $this->cartService = $cartService;
    }

    /**
     * 取得購物車內容
     * GET /cart
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $cart = $this->cartService->getOrCreateCart($request);

            $cart->load(['items.product.category', 'items.product.inventory']);

            $response = response()->json([
                'success' => true,
                'data' => [
                    'cart' => [
                        'id' => $cart->id,
                        'sid' => $cart->sid,
                        'user_id' => $cart->user_id,
                        'expires_at' => $cart->expires_at,
                        'created_at' => $cart->created_at,
                        'updated_at' => $cart->updated_at,
                    ],
                    'items' => $cart->items->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'product_id' => $item->product_id,
                            'product_name' => $item->product->name,
                            'product_price' => $item->product->price,
                            'product_image' => $item->product->image,
                            'category_name' => $item->product->category->name ?? null,
                            'qty' => $item->qty,
                            'available_stock' => $item->product->inventory->available_stock ?? 0,
                            'subtotal' => $item->product->price * $item->qty,
                        ];
                    }),
                    'total_items' => $cart->items->sum('qty'),
                    'total_amount' => $cart->items->sum(function ($item) {
                        return $item->product->price * $item->qty;
                    }),
                ],
            ]);

            // 匿名購物車才設定 cart_sid cookie（7天過期）
            if (!is_null($cart->sid)) {
                $response->cookie('cart_sid', $cart->sid, 60*24*7);
            }

            return $response;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '取得購物車失敗：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 加入商品到購物車
     * POST /cart/items
     */
    public function store(Request $request): JsonResponse
    {
        // 角色限制：buyer、admin 允許購物；seller 禁止
        if ($user = $request->user()) {
            if ($user->isSeller() && !$user->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => '賣家不可加入購物車',
                ], 403);
            }
        }
        $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'qty' => 'required|integer|min:1',
        ]);

        try {
            DB::beginTransaction();

            // 檢查商品庫存
            $product = Product::with('inventory')->findOrFail($request->product_id);
            $availableStock = $product->inventory->available_stock ?? 0;

            if ($availableStock < $request->qty) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => "庫存不足，目前可用庫存：{$availableStock}",
                ], 400);
            }

            $cart = $this->cartService->getOrCreateCart($request);
            
            // 檢查是否已存在相同商品，如果存在則更新數量，否則新增
            $existingItem = $cart->items()->where('product_id', $request->product_id)->first();
            
            if ($existingItem) {
                $newQty = $existingItem->qty + $request->qty;
                
                if ($availableStock < $newQty) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "庫存不足，目前可用庫存：{$availableStock}，購物車中已有：{$existingItem->qty}",
                    ], 400);
                }
                
                $existingItem->update(['qty' => $newQty]);
                $cartItem = $existingItem;
            } else {
                $cartItem = $cart->items()->create([
                    'product_id' => $request->product_id,
                    'qty' => $request->qty,
                ]);
            }

            $cart->load(['items.product.category', 'items.product.inventory']);

            DB::commit();

            $response = response()->json([
                'success' => true,
                'message' => '商品已加入購物車',
                'data' => [
                    'cart_item' => [
                        'id' => $cartItem->id,
                        'product_id' => $cartItem->product_id,
                        'product_name' => $cartItem->product->name,
                        'product_price' => $cartItem->product->price,
                        'qty' => $cartItem->qty,
                        'subtotal' => $cartItem->product->price * $cartItem->qty,
                    ],
                    'cart_summary' => [
                        'total_items' => $cart->items->sum('qty'),
                        'total_amount' => $cart->items->sum(function ($item) {
                            return $item->product->price * $item->qty;
                        }),
                    ],
                ],
            ]);

            // 匿名購物車才設定 cart_sid cookie
            if (!is_null($cart->sid)) {
                $response->cookie('cart_sid', $cart->sid, 60*24*7);
            }

            return $response;
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => '加入購物車失敗：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 更新購物車商品數量
     * PATCH /cart/items/{id}
     */
    public function update(Request $request, int $id): JsonResponse
    {
        // 角色限制：buyer、admin 允許購物；seller 禁止
        if ($user = $request->user()) {
            if ($user->isSeller() && !$user->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => '賣家不可變更購物車',
                ], 403);
            }
        }
        $request->validate([
            'qty' => 'required|integer|min:0',
        ]);

        try {
            DB::beginTransaction();

            $cart = $this->cartService->getOrCreateCart($request);
            $cartItem = $cart->items()->findOrFail($id);

            if ($request->qty === 0) {
                $cartItem->delete();
                DB::commit();
                
                $response = response()->json([
                    'success' => true,
                    'message' => '商品已從購物車移除',
                ]);
                // 匿名購物車才設定 cart_sid cookie
                if (!is_null($cart->sid)) {
                    $response->cookie('cart_sid', $cart->sid, 60*24*7);
                }
                return $response;
            }

            // 檢查庫存
            $product = Product::with('inventory')->findOrFail($cartItem->product_id);
            $availableStock = $product->inventory->available_stock ?? 0;

            if ($availableStock < $request->qty) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => "庫存不足，目前可用庫存：{$availableStock}",
                ], 400);
            }

            $cartItem->update(['qty' => $request->qty]);

            DB::commit();

            $response = response()->json([
                'success' => true,
                'message' => '商品數量已更新',
                'data' => [
                    'cart_item' => [
                        'id' => $cartItem->id,
                        'product_id' => $cartItem->product_id,
                        'product_name' => $cartItem->product->name,
                        'product_price' => $cartItem->product->price,
                        'qty' => $cartItem->qty,
                        'subtotal' => $cartItem->product->price * $cartItem->qty,
                    ],
                ],
            ]);
            if (!is_null($cart->sid)) {
                $response->cookie('cart_sid', $cart->sid, 60*24*7);
            }

            return $response;
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => '更新購物車失敗：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 從購物車移除商品
     * DELETE /cart/items/{id}
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        // 角色限制：buyer、admin 允許購物；seller 禁止
        if ($user = $request->user()) {
            if ($user->isSeller() && !$user->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => '賣家不可變更購物車',
                ], 403);
            }
        }
        try {
            $cart = $this->cartService->getOrCreateCart($request);
            $cartItem = $cart->items()->findOrFail($id);
            
            $productName = $cartItem->product->name;
            $cartItem->delete();

            $response = response()->json([
                'success' => true,
                'message' => "商品「{$productName}」已從購物車移除",
            ]);
            if (!is_null($cart->sid)) {
                $response->cookie('cart_sid', $cart->sid, 60*24*7);
            }

            return $response;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '移除商品失敗：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 清空購物車
     * DELETE /cart
     */
    public function clear(Request $request): JsonResponse
    {
        // 角色限制：buyer、admin 允許購物；seller 禁止
        if ($user = $request->user()) {
            if ($user->isSeller() && !$user->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => '賣家不可變更購物車',
                ], 403);
            }
        }
        try {
            $cart = $this->cartService->getOrCreateCart($request);
            $cart->items()->delete();

            $response = response()->json([
                'success' => true,
                'message' => '購物車已清空',
            ]);
            $response->cookie('cart_sid', $cart->sid, 60*24*7);

            return $response;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '清空購物車失敗：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 查看使用者購物車
     * GET /cart/user
     */
    public function userCart(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => '需要登入才能查看購物車',
                ], 401);
            }

            // 取得使用者購物車
            $userCart = Cart::where('user_id', $user->id)
                ->with(['items.product.category', 'items.product.inventory'])
                ->first();

            if (!$userCart) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'cart' => null,
                        'items' => [],
                        'total_items' => 0,
                        'total_amount' => 0,
                    ],
                    'message' => '購物車為空',
                ]);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'cart' => [
                        'id' => $userCart->id,
                        'user_id' => $userCart->user_id,
                        'expires_at' => $userCart->expires_at,
                        'created_at' => $userCart->created_at,
                        'updated_at' => $userCart->updated_at,
                    ],
                    'items' => $userCart->items->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'product_id' => $item->product_id,
                            'product_name' => $item->product->name,
                            'product_price' => $item->product->price,
                            'product_image' => $item->product->image,
                            'category_name' => $item->product->category->name ?? null,
                            'qty' => $item->qty,
                            'available_stock' => $item->product->inventory->available_stock ?? 0,
                            'subtotal' => $item->product->price * $item->qty,
                        ];
                    }),
                    'total_items' => $userCart->items->sum('qty'),
                    'total_amount' => $userCart->items->sum(function ($item) {
                        return $item->product->price * $item->qty;
                    }),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '取得使用者購物車失敗：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 合併匿名購物車到使用者購物車
     * POST /cart/merge
     */
    public function merge(Request $request): JsonResponse
    {
        $request->validate([
            'sid' => 'required|string',
        ]);

        try {
            DB::beginTransaction();
            $mergeResult = $this->cartService->mergeAnonymousCartToUser($request, $request->sid);
            $userCart = $mergeResult['cart'];
            $mergeResults = $mergeResult['merge_results'];

            $userCart->load(['items.product.category', 'items.product.inventory']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => '購物車合併完成',
                'data' => [
                    'cart' => [
                        'id' => $userCart->id,
                        'user_id' => $userCart->user_id,
                        'expires_at' => $userCart->expires_at,
                    ],
                    'items' => $userCart->items->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'product_id' => $item->product_id,
                            'product_name' => $item->product->name,
                            'product_price' => $item->product->price,
                            'qty' => $item->qty,
                            'subtotal' => $item->product->price * $item->qty,
                        ];
                    }),
                    'total_items' => $userCart->items->sum('qty'),
                    'total_amount' => $userCart->items->sum(function ($item) {
                        return $item->product->price * $item->qty;
                    }),
                    'merge_results' => $mergeResults,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => '合併購物車失敗：' . $e->getMessage(),
            ], 500);
        }
    }
}
