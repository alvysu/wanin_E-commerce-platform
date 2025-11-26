<?php

namespace App\Http\Controllers;

use App\Constants\AppConstants;
use App\Models\Cart;
use App\Models\Order;
use App\Services\CartService;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    protected $cartService;
    protected $orderService;

    public function __construct(CartService $cartService, OrderService $orderService)
    {
        $this->cartService = $cartService;
        $this->orderService = $orderService;
    }

    /**
     * 建立訂單
     * POST /orders
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            
            if (!$authenticatedUser) {
                return response()->json([
                    'success' => false,
                    'message' => '需要登入才能建立訂單'
                ], AppConstants::HTTP_UNAUTHORIZED);
            }

            // 取得使用者的購物車
            $cart = Cart::where('user_id', $authenticatedUser->id)
                ->with(['items.product.seller', 'items.product.defaultSku'])
                ->first();

            if (!$cart || $cart->items->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => '購物車為空，無法建立訂單'
                ], AppConstants::HTTP_BAD_REQUEST);
            }

            // 建立訂單
            $orders = $this->orderService->createOrdersFromCart($cart);

            // 格式化回傳資料
            $orderData = [];
            foreach ($orders as $order) {
                $orderData[] = [
                    'order_no' => $order->order_no,
                    'id' => $order->id,
                    'status' => $order->status,
                    'total_amount' => $order->total_amount,
                    'created_at' => $order->created_at,
                    'items_count' => $order->items->count(),
                ];
            }

            return response()->json([
                'success' => true,
                'message' => '訂單建立成功',
                'data' => [
                    'orders' => $orderData,
                    'total_orders' => count($orderData)
                ]
            ], AppConstants::HTTP_CREATED);

        } catch (\Exception $exception) {
            Log::error('建立訂單失敗', [
                'user_id' => $authenticatedUser?->id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '建立訂單失敗'
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 取得訂單列表
     * GET /orders
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            
            if (!$authenticatedUser) {
                return response()->json([
                    'success' => false,
                    'message' => '需要登入才能查看訂單'
                ], AppConstants::HTTP_UNAUTHORIZED);
            }

            // 取得查詢參數
            $status = $request->get('status');
            $sellerId = $request->get('seller_id');
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $limit = $request->get('limit', AppConstants::PAGINATION_DEFAULT_LIMIT);
            $page = $request->get('page', AppConstants::PAGINATION_DEFAULT_PAGE);

            // 根據使用者角色決定查看方式
            $role = $authenticatedUser->role ?? 'buyer';
            $orders = $this->orderService->getUserOrders($authenticatedUser->id, $role, [
                'status' => $status,
                'seller_id' => $sellerId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'limit' => $limit,
                'page' => $page
            ]);

            // 格式化回傳資料
            $orderData = $orders->map(function ($order) {
                return [
                    'order_no' => $order->order_no,
                    'id' => $order->id,
                    'status' => $order->status,
                    'total_amount' => $order->total_amount,
                    'created_at' => $order->created_at,
                    'updated_at' => $order->updated_at,
                    'items_count' => $order->items->count(),
                    'buyer_name' => $order->user->name ?? '未知',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $orderData,
                'meta' => [
                    'total' => $orders->total(),
                    'per_page' => $orders->perPage(),
                    'current_page' => $orders->currentPage(),
                    'last_page' => $orders->lastPage(),
                ]
            ]);

        } catch (\Exception $exception) {
            Log::error('取得訂單列表失敗', [
                'user_id' => $authenticatedUser?->id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '取得訂單列表失敗'
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 取得單一訂單詳情
     * GET /orders/{id}
     * 
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            
            if (!$authenticatedUser) {
                return response()->json([
                    'success' => false,
                    'message' => '需要登入才能查看訂單'
                ], AppConstants::HTTP_UNAUTHORIZED);
            }

            // 根據使用者角色決定查看方式
            $role = $authenticatedUser->role ?? 'buyer';
            $order = $this->orderService->getOrderById($id, $authenticatedUser->id, $role);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => '訂單不存在或無權限查看'
                ], AppConstants::HTTP_NOT_FOUND);
            }

            // 格式化回傳資料
            $orderData = [
                'order_no' => $order->order_no,
                'id' => $order->id,
                'status' => $order->status,
                'total_amount' => $order->total_amount,
                'created_at' => $order->created_at,
                'updated_at' => $order->updated_at,
                'buyer' => [
                    'id' => $order->user->id,
                    'name' => $order->user->name,
                    'email' => $order->user->email,
                ],
                'items' => $order->items->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'product_name' => $item->product_name,
                        'unit_price' => $item->unit_price,
                        'qty' => $item->qty,
                        'line_total' => $item->line_total,
                        'product' => [
                            'id' => $item->product->id,
                            'name' => $item->product->name,
                            'sku' => $item->product->sku,
                            'seller' => [
                                'id' => $item->product->seller->id,
                                'name' => $item->product->seller->name,
                                'email' => $item->product->seller->email,
                            ]
                        ]
                    ];
                })
            ];

            return response()->json([
                'success' => true,
                'data' => $orderData
            ]);

        } catch (\Exception $exception) {
            Log::error('取得訂單詳情失敗', [
                'user_id' => $authenticatedUser?->id,
                'order_id' => $id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '取得訂單詳情失敗'
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 支付訂單
     * POST /orders/{id}/pay
     * 
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function pay(Request $request, int $id): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            $order = Order::find($id);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => '訂單不存在'
                ], AppConstants::HTTP_NOT_FOUND);
            }

            // 檢查權限
            if (!$this->orderService->canUserPerformAction($order, $authenticatedUser, 'pay')) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限執行此操作'
                ], AppConstants::HTTP_FORBIDDEN);
            }

            // 轉換狀態為 PAID
            $updatedOrder = $this->orderService->changeOrderStatus($order, 'PAID', $authenticatedUser->id, '買家支付');

            return response()->json([
                'success' => true,
                'message' => '訂單支付成功',
                'data' => [
                    'order_no' => $updatedOrder->order_no,
                    'status' => $updatedOrder->status,
                    'updated_at' => $updatedOrder->updated_at,
                ]
            ]);

        } catch (\Exception $exception) {
            Log::error('訂單支付失敗', [
                'user_id' => $authenticatedUser?->id,
                'order_id' => $id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '訂單支付失敗'
            ], AppConstants::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * 發貨
     * POST /orders/{id}/ship
     * 
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function ship(Request $request, int $id): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            $order = Order::find($id);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => '訂單不存在'
                ], AppConstants::HTTP_NOT_FOUND);
            }

            // 檢查權限
            if (!$this->orderService->canUserPerformAction($order, $authenticatedUser, 'ship')) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限執行此操作'
                ], AppConstants::HTTP_FORBIDDEN);
            }

            // 轉換狀態為 SHIPPED
            $updatedOrder = $this->orderService->changeOrderStatus($order, 'SHIPPED', $authenticatedUser->id, '賣家發貨');

            return response()->json([
                'success' => true,
                'message' => '訂單發貨成功',
                'data' => [
                    'order_no' => $updatedOrder->order_no,
                    'status' => $updatedOrder->status,
                    'updated_at' => $updatedOrder->updated_at,
                ]
            ]);

        } catch (\Exception $exception) {
            Log::error('訂單發貨失敗', [
                'user_id' => $authenticatedUser?->id,
                'order_id' => $id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '訂單發貨失敗'
            ], AppConstants::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * 完成訂單
     * POST /orders/{id}/complete
     * 
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function complete(Request $request, int $id): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            $order = Order::find($id);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => '訂單不存在'
                ], AppConstants::HTTP_NOT_FOUND);
            }

            // 檢查權限
            if (!$this->orderService->canUserPerformAction($order, $authenticatedUser, 'complete')) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限執行此操作'
                ], AppConstants::HTTP_FORBIDDEN);
            }

            // 轉換狀態為 COMPLETED
            $updatedOrder = $this->orderService->changeOrderStatus($order, 'COMPLETED', $authenticatedUser->id, '賣家確認完成');

            return response()->json([
                'success' => true,
                'message' => '訂單完成成功',
                'data' => [
                    'order_no' => $updatedOrder->order_no,
                    'status' => $updatedOrder->status,
                    'updated_at' => $updatedOrder->updated_at,
                ]
            ]);

        } catch (\Exception $exception) {
            Log::error('訂單完成失敗', [
                'user_id' => $authenticatedUser?->id,
                'order_id' => $id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '訂單完成失敗'
            ], AppConstants::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * 取消訂單
     * POST /orders/{id}/cancel
     * 
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            $order = Order::find($id);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => '訂單不存在'
                ], AppConstants::HTTP_NOT_FOUND);
            }

            // 檢查權限
            if (!$this->orderService->canUserPerformAction($order, $authenticatedUser, 'cancel')) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限執行此操作'
                ], AppConstants::HTTP_FORBIDDEN);
            }

            // 轉換狀態為 CANCELLED
            $updatedOrder = $this->orderService->changeOrderStatus($order, 'CANCELLED', $authenticatedUser->id, '買家取消訂單');

            return response()->json([
                'success' => true,
                'message' => '訂單取消成功',
                'data' => [
                    'order_no' => $updatedOrder->order_no,
                    'status' => $updatedOrder->status,
                    'updated_at' => $updatedOrder->updated_at,
                ]
            ]);

        } catch (\Exception $exception) {
            Log::error('訂單取消失敗', [
                'user_id' => $authenticatedUser?->id,
                'order_id' => $id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '訂單取消失敗'
            ], AppConstants::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * 退款
     * POST /orders/{id}/refund
     * 
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function refund(Request $request, int $id): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            $order = Order::find($id);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => '訂單不存在'
                ], AppConstants::HTTP_NOT_FOUND);
            }

            // 檢查權限（通常只有 admin 或賣家可以退款）
            if (!$authenticatedUser->isAdmin() && !$authenticatedUser->isSeller()) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限執行此操作'
                ], AppConstants::HTTP_FORBIDDEN);
            }

            // 轉換狀態為 REFUNDED
            $updatedOrder = $this->orderService->changeOrderStatus($order, 'REFUNDED', $authenticatedUser->id, '訂單退款');

            return response()->json([
                'success' => true,
                'message' => '訂單退款成功',
                'data' => [
                    'order_no' => $updatedOrder->order_no,
                    'status' => $updatedOrder->status,
                    'updated_at' => $updatedOrder->updated_at,
                ]
            ]);

        } catch (\Exception $exception) {
            Log::error('訂單退款失敗', [
                'user_id' => $authenticatedUser?->id,
                'order_id' => $id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '訂單退款失敗'
            ], AppConstants::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * 取得訂單狀態
     * GET /orders/{id}/status
     * 
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function status(Request $request, int $id): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            $order = Order::find($id);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => '訂單不存在'
                ], AppConstants::HTTP_NOT_FOUND);
            }

            // 檢查權限
            $role = $authenticatedUser->role ?? 'buyer';
            if (!$this->orderService->getOrderById($id, $authenticatedUser->id, $role)) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限查看此訂單'
                ], AppConstants::HTTP_FORBIDDEN);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'order_no' => $order->order_no,
                    'status' => $order->status,
                    'updated_at' => $order->updated_at,
                ]
            ]);

        } catch (\Exception $exception) {
            Log::error('取得訂單狀態失敗', [
                'user_id' => $authenticatedUser?->id,
                'order_id' => $id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '取得訂單狀態失敗'
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 取得訂單狀態歷史
     * GET /orders/{id}/transitions
     * 
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function transitions(Request $request, int $id): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            $order = Order::find($id);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => '訂單不存在'
                ], AppConstants::HTTP_NOT_FOUND);
            }

            // 檢查權限
            $role = $authenticatedUser->role ?? 'buyer';
            if (!$this->orderService->getOrderById($id, $authenticatedUser->id, $role)) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限查看此訂單'
                ], AppConstants::HTTP_FORBIDDEN);
            }

            $transitions = $order->transitions()->with('user')->orderBy('created_at', 'desc')->get();

            $transitionData = $transitions->map(function ($transition) {
                return [
                    'from_status' => $transition->from_status,
                    'to_status' => $transition->to_status,
                    'reason' => $transition->reason,
                    'by_user' => [
                        'id' => $transition->user->id,
                        'name' => $transition->user->name,
                        'role' => $transition->user->role,
                    ],
                    'created_at' => $transition->created_at,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'order_no' => $order->order_no,
                    'current_status' => $order->status,
                    'transitions' => $transitionData
                ]
            ]);

        } catch (\Exception $exception) {
            Log::error('取得訂單狀態歷史失敗', [
                'user_id' => $authenticatedUser?->id,
                'order_id' => $id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '取得訂單狀態歷史失敗'
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * 取得訂單統計
     * GET /orders/stats
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function stats(Request $request): JsonResponse
    {
        try {
            $authenticatedUser = $request->user();
            $role = $authenticatedUser->role ?? 'buyer';

            $baseQuery = Order::query();

            if ($role === 'buyer') {
                $baseQuery->where('user_id', $authenticatedUser->id);
            } elseif ($role === 'seller') {
                $baseQuery->whereHas('items.product', function ($q) use ($authenticatedUser) {
                    $q->where('seller_id', $authenticatedUser->id);
                });
            }

            $totalOrders = (clone $baseQuery)->count();
            $totalAmount = (clone $baseQuery)->sum('total_amount');

            $statusBreakdown = (clone $baseQuery)
                ->selectRaw('status, COUNT(*) as count, SUM(total_amount) as amount')
                ->groupBy('status')
                ->get()
                ->mapWithKeys(function ($item) {
                    return [$item->status => [
                        'count' => $item->count,
                        'amount' => $item->amount
                    ]];
                });

            $recentOrders = (clone $baseQuery)
                ->orderBy('created_at', 'desc')
                ->limit(AppConstants::PAGINATION_STATS_LIMIT)
                ->get(['order_no', 'status', 'total_amount', 'created_at']);

            $stats = [
                'total_orders' => $totalOrders,
                'total_amount' => $totalAmount,
                'status_breakdown' => $statusBreakdown,
                'recent_orders' => $recentOrders,
            ];

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);

        } catch (\Exception $exception) {
            Log::error('取得訂單統計失敗', [
                'user_id' => $authenticatedUser?->id,
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => '取得訂單統計失敗'
            ], AppConstants::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
