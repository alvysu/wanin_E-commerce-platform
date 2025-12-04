<?php

namespace App\Http\Controllers;

use App\Constants\AppConstants;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductSku;
use App\Services\CartService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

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

            $cart->load(['items.product.category', 'items.product.defaultSku']);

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
                            'available_stock' => $item->product->defaultSku->available_stock ?? 0,
                            'subtotal' => $item->product->price * $item->qty,
                        ];
                    }),
                    'total_items' => $cart->items->sum('qty'),
                    'total_amount' => $cart->items->sum(function ($item) {
                        return $item->product->price * $item->qty;
                    }),
                ],
            ]);

            // 匿名購物車才設定 cart_sid cookie
            if (!is_null($cart->sid)) {
                $response->cookie(
                    AppConstants::CART_COOKIE_NAME,
                    $cart->sid,
                    AppConstants::CART_COOKIE_EXPIRY_MINUTES
                );
            }

            return $response;
        } catch (\Exception $exception) {
            Log::error('取得購物車失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $request->user()?->id,
            ]);
            return response()->json([
                'success' => false,
                'message' => '取得購物車失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 加入商品到購物車
     * POST /cart/items
     */
    public function store(Request $request): JsonResponse
    {
        // 角色限制：buyer、admin 允許購物；seller 禁止
        $authenticatedUser = $request->user();
        if ($authenticatedUser && $authenticatedUser->isSeller() && !$authenticatedUser->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => '賣家不可加入購物車',
            ], AppConstants::HTTP_FORBIDDEN);
        }

        try {
            $request->validate([
                'product_id' => 'required|integer|exists:products,id',
                'product_sku_id' => 'nullable|integer|exists:product_skus,id',
                'qty' => 'required|integer|min:' . AppConstants::CART_MIN_QUANTITY,
            ]);
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => '資料驗證失敗',
                'errors' => $exception->errors(),
            ], AppConstants::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            DB::beginTransaction();

            // 取得商品
            $product = Product::findOrFail($request->product_id);
            
            // 決定使用哪個 SKU 來檢查庫存
            $sku = null;
            if ($request->has('product_sku_id') && $request->product_sku_id) {
                // 如果提供了 product_sku_id，使用指定的 SKU
                $sku = ProductSku::where('id', $request->product_sku_id)
                    ->where('product_id', $product->id)
                    ->first();
                
                if (!$sku) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => '指定的 SKU 不存在或與商品不符',
                    ], AppConstants::HTTP_BAD_REQUEST);
                }
            } else {
                // 如果沒有提供 product_sku_id，使用 defaultSku（向後兼容）
                $product->load('defaultSku');
                $sku = $product->defaultSku;
            }
            
            if (!$sku) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => '商品沒有可用的 SKU',
                ], AppConstants::HTTP_BAD_REQUEST);
            }
            
            // 檢查庫存
            $availableStock = $sku->available_stock ?? 0;
            $requestedQuantity = $request->qty;

            if ($availableStock < $requestedQuantity) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => "庫存不足，目前可用庫存：{$availableStock}",
                ], AppConstants::HTTP_BAD_REQUEST);
            }

            $cart = $this->cartService->getOrCreateCart($request);
            
            // 檢查是否已存在相同商品和 SKU 的購物車項目
            $query = $cart->items()->where('product_id', $request->product_id);
            if ($sku) {
                $query->where('product_sku_id', $sku->id);
            } else {
                $query->whereNull('product_sku_id');
            }
            $existingCartItem = $query->first();
            
            if ($existingCartItem) {
                $newQuantity = $existingCartItem->qty + $requestedQuantity;
                
                if ($availableStock < $newQuantity) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "庫存不足，目前可用庫存：{$availableStock}，購物車中已有：{$existingCartItem->qty}",
                    ], AppConstants::HTTP_BAD_REQUEST);
                }
                
                $existingCartItem->update(['qty' => $newQuantity]);
                $cartItem = $existingCartItem;
            } else {
                $cartItem = $cart->items()->create([
                    'product_id' => $request->product_id,
                    'product_sku_id' => $sku->id,
                    'qty' => $requestedQuantity,
                ]);
            }

            $cart->load(['items.product.category', 'items.product.defaultSku']);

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
                $response->cookie(
                    AppConstants::CART_COOKIE_NAME,
                    $cart->sid,
                    AppConstants::CART_COOKIE_EXPIRY_MINUTES
                );
            }

            return $response;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => '商品不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('加入購物車失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $authenticatedUser?->id,
                'product_id' => $request->product_id,
                'qty' => $request->qty,
            ]);
            return response()->json([
                'success' => false,
                'message' => '加入購物車失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 更新購物車商品數量
     * PATCH /cart/items/{id}
     */
    public function update(Request $request, int $id): JsonResponse
    {
        // 角色限制：buyer、admin 允許購物；seller 禁止
        $authenticatedUser = $request->user();
        if ($authenticatedUser && $authenticatedUser->isSeller() && !$authenticatedUser->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => '賣家不可變更購物車',
            ], AppConstants::HTTP_FORBIDDEN);
        }

        try {
            $request->validate([
                'qty' => 'required|integer|min:' . AppConstants::CART_DELETE_QUANTITY,
            ]);
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => '資料驗證失敗',
                'errors' => $exception->errors(),
            ], AppConstants::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            DB::beginTransaction();

            $cart = $this->cartService->getOrCreateCart($request);
            $cartItem = $cart->items()->findOrFail($id);
            $requestedQuantity = $request->qty;

            if ($requestedQuantity === AppConstants::CART_DELETE_QUANTITY) {
                $cartItem->delete();
                DB::commit();
                
                $response = response()->json([
                    'success' => true,
                    'message' => '商品已從購物車移除',
                ]);
                // 匿名購物車才設定 cart_sid cookie
                if (!is_null($cart->sid)) {
                    $response->cookie(
                        AppConstants::CART_COOKIE_NAME,
                        $cart->sid,
                        AppConstants::CART_COOKIE_EXPIRY_MINUTES
                    );
                }
                return $response;
            }

            // 檢查庫存
            $product = Product::with('defaultSku')->findOrFail($cartItem->product_id);
            $availableStock = $product->defaultSku->available_stock ?? 0;

            if ($availableStock < $requestedQuantity) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => "庫存不足，目前可用庫存：{$availableStock}",
                ], AppConstants::HTTP_BAD_REQUEST);
            }

            $cartItem->update(['qty' => $requestedQuantity]);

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
                $response->cookie(
                    AppConstants::CART_COOKIE_NAME,
                    $cart->sid,
                    AppConstants::CART_COOKIE_EXPIRY_MINUTES
                );
            }

            return $response;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => '購物車項目或商品不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('更新購物車失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $authenticatedUser?->id,
                'cart_item_id' => $id,
                'qty' => $request->qty,
            ]);
            return response()->json([
                'success' => false,
                'message' => '更新購物車失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 從購物車移除商品
     * DELETE /cart/items/{id}
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        // 角色限制：buyer、admin 允許購物；seller 禁止
        $authenticatedUser = $request->user();
        if ($authenticatedUser && $authenticatedUser->isSeller() && !$authenticatedUser->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => '賣家不可變更購物車',
            ], AppConstants::HTTP_FORBIDDEN);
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
                $response->cookie(
                    AppConstants::CART_COOKIE_NAME,
                    $cart->sid,
                    AppConstants::CART_COOKIE_EXPIRY_MINUTES
                );
            }

            return $response;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            return response()->json([
                'success' => false,
                'message' => '購物車項目不存在',
            ], AppConstants::HTTP_NOT_FOUND);
        } catch (\Exception $exception) {
            Log::error('移除購物車商品失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $authenticatedUser?->id,
                'cart_item_id' => $id,
            ]);
            return response()->json([
                'success' => false,
                'message' => '移除商品失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 清空購物車
     * DELETE /cart
     */
    public function clear(Request $request): JsonResponse
    {
        // 角色限制：buyer、admin 允許購物；seller 禁止
        $authenticatedUser = $request->user();
        if ($authenticatedUser && $authenticatedUser->isSeller() && !$authenticatedUser->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => '賣家不可變更購物車',
            ], AppConstants::HTTP_FORBIDDEN);
        }

        try {
            $cart = $this->cartService->getOrCreateCart($request);
            $cart->items()->delete();

            $response = response()->json([
                'success' => true,
                'message' => '購物車已清空',
            ]);
            if (!is_null($cart->sid)) {
                $response->cookie(
                    AppConstants::CART_COOKIE_NAME,
                    $cart->sid,
                    AppConstants::CART_COOKIE_EXPIRY_MINUTES
                );
            }

            return $response;
        } catch (\Exception $exception) {
            Log::error('清空購物車失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $authenticatedUser?->id,
            ]);
            return response()->json([
                'success' => false,
                'message' => '清空購物車失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 查看使用者購物車
     * GET /cart/user
     */
    public function userCart(Request $request): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            
            if (!$authenticatedUser) {
                return response()->json([
                    'success' => false,
                    'message' => '需要登入才能查看購物車',
                ], AppConstants::HTTP_UNAUTHORIZED);
            }

            // 取得使用者購物車
            $userCart = Cart::where('user_id', $authenticatedUser->id)
                ->with(['items.product.category', 'items.product.defaultSku'])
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
                            'available_stock' => $item->product->defaultSku->available_stock ?? 0,
                            'subtotal' => $item->product->price * $item->qty,
                        ];
                    }),
                    'total_items' => $userCart->items->sum('qty'),
                    'total_amount' => $userCart->items->sum(function ($item) {
                        return $item->product->price * $item->qty;
                    }),
                ],
            ]);
        } catch (\Exception $exception) {
            Log::error('取得使用者購物車失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $authenticatedUser?->id,
            ]);
            return response()->json([
                'success' => false,
                'message' => '取得使用者購物車失敗',
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 合併匿名購物車到使用者購物車
     * POST /cart/merge
     */
    public function merge(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'sid' => 'required|string',
            ]);
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => '資料驗證失敗',
                'errors' => $exception->errors(),
            ], AppConstants::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            DB::beginTransaction();
            $mergeServiceResult = $this->cartService->mergeAnonymousCartToUser($request, $request->sid);
            $userCart = $mergeServiceResult['cart'];
            $mergeResults = $mergeServiceResult['merge_results'];

            $userCart->load(['items.product.category', 'items.product.defaultSku']);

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
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('合併購物車失敗', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
                'user_id' => $request->user()?->id,
                'anonymous_sid' => $request->sid,
            ]);
            return response()->json([
                'success' => false,
                'message' => '合併購物車失敗：' . $exception->getMessage(),
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}


