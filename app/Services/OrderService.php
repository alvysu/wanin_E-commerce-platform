<?php

namespace App\Services;

use App\Constants\AppConstants;
use App\Jobs\HandleOrderStatusChanged;
use App\Jobs\ProcessOrderCreated;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusTransition;
use App\Models\Product;
use App\Models\ProductSku;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockWarningService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class OrderService
{
    /**
     * 從購物車建立訂單
     * 支援多賣家分單功能
     * 
     * @param Cart $cart
     * @return array
     * @throws \Exception
     */
    public function createOrdersFromCart(Cart $cart): array
    {
        // 檢查購物車是否為空
        if ($cart->items->isEmpty()) {
            throw new \Exception('購物車為空，無法建立訂單');
        }

        // 按賣家分組購物車項目
        $groupedItems = $this->groupCartItemsBySeller($cart->items);

        $createdOrders = [];
        $createdOrderIds = [];

        return DB::transaction(function () use ($cart, $groupedItems, &$createdOrders, &$createdOrderIds) {
            try {
                // 鎖定購物車 with 寫法
                // $lockedCart = Cart::with(['items.product.seller', 'items.product.inventory'])
                // ->lockForUpdate()
                // ->find($cart->id);

                // 鎖定購物車
                $lockedCart = Cart::lockForUpdate()->find($cart->id);
                if (!$lockedCart) {
                    throw new \Exception('購物車不存在');
                }

                // 對已存在的模型載入關係，一次性載入所有關聯，避免 N+1
                $lockedCart->load(['items.product.seller', 'items.product.defaultSku', 'items.product.skus']);

                // 驗證庫存
                $this->validateStock($lockedCart->items);

                // 為每個賣家建立訂單(雙重迴圈)
                foreach ($groupedItems as $sellerId => $items) {
                    $order = $this->createOrderForSeller($lockedCart, $sellerId, $items);
                    $createdOrders[] = $order;
                    $createdOrderIds[] = $order->id;
                }

                // 清空購物車
                $this->clearCart($lockedCart);

                if (!empty($createdOrderIds)) {
                    ProcessOrderCreated::dispatch($createdOrderIds, $lockedCart->user_id)->afterCommit();
                }

                return $createdOrders;

            } catch (\Exception $exception) {
                Log::error('建立訂單失敗', [
                    'cart_id' => $cart->id,
                    'error' => $exception->getMessage(),
                    'trace' => $exception->getTraceAsString()
                ]);
                throw $exception;
            }
        });
    }

    /**
     * 按賣家分組購物車項目
     * 
     * @param Collection $cartItems
     * @return array
     */
    private function groupCartItemsBySeller(Collection $cartItems): array
    {
        $grouped = [];

        foreach ($cartItems as $item) {
            $sellerId = $item->product->seller_id;
            if (!isset($grouped[$sellerId])) {
                // 建立空陣列
                $grouped[$sellerId] = [];
            }
            $grouped[$sellerId][] = $item;
        }

        return $grouped;
    }

    /**
     * 驗證庫存
     * 
     * @param Collection $cartItems
     * @throws \Exception
     */
    private function validateStock(Collection $cartItems): void
    {
        foreach ($cartItems as $item) {
            $product = $item->product;
            
            // 取得 SKU（如果有 product_sku_id 則使用該 SKU，否則使用預設 SKU）
            $sku = null;
            if ($item->product_sku_id) {
                $sku = ProductSku::find($item->product_sku_id);
            } else {
                $sku = $product->defaultSku;
            }
            
            if (!$sku) {
                throw new \Exception("商品 {$product->name} 沒有 SKU 資訊");
            }

            if ($sku->available_stock < $item->qty) {
                throw new \Exception("商品 {$product->name} (SKU: {$sku->sku_code}) 庫存不足，需要 {$item->qty} 件，但只有 {$sku->available_stock} 件");
            }
        }
    }

    /**
     * 為特定賣家建立訂單
     * 
     * @param Cart $cart
     * @param int $sellerId
     * @param array $items
     * @return Order
     */
    private function createOrderForSeller(Cart $cart, int $sellerId, array $items): Order
    {
        // 建立訂單
        $order = Order::create([
            'user_id' => $cart->user_id,
            'status' => 'pending',
            'total_amount' => '0.00', // 稍後計算
        ]);

        $totalAmount = '0.00';

            // 建立訂單項目（不扣庫存，等支付時才扣）
            foreach ($items as $cartItem) {
                $product = $cartItem->product;//會撈到整個 products 資料表的記錄
                
                // 取得 SKU（如果有 product_sku_id 則使用該 SKU，否則使用預設 SKU）
                $sku = $cartItem->product_sku_id 
                    ? ProductSku::with('product')->find($cartItem->product_sku_id)
                    : $product->defaultSku;
                
                if (!$sku) {
                    throw new \Exception("商品 {$product->name} 沒有 SKU 資訊");
                }
                
                // 確保 product 關聯已載入（避免 N+1 查詢）
                if (!$sku->relationLoaded('product')) {
                    $sku->load('product');
                }
                
                // 使用 SKU 價格或商品預設價格
                $unitPrice = $sku->effective_price;
                $qty = $cartItem->qty;
                $lineTotal = bcmul($unitPrice, $qty, 2);

                // 建立訂單項目
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_sku_id' => $sku->id,
                    'product_name' => $product->name,
                    'unit_price' => $unitPrice,
                    'qty' => $qty,
                    'line_total' => $lineTotal,
                ]);

                // 累計總金額
                $totalAmount = bcadd($totalAmount, $lineTotal, 2);
            }

        // 更新訂單總金額
        $order->update(['total_amount' => $totalAmount]);

        return $order;
    }

    /**
     * 扣庫存
     * 
     * @param OrderItem $orderItem
     * @param int|null $orderId
     */
    private function deductStock(OrderItem $orderItem, ?int $orderId = null): void
    {
        $product = $orderItem->product;
        $sku = $orderItem->productSku ?? $product->defaultSku;
        
        if (!$sku) {
            throw new \Exception("商品 {$product->name} 沒有 SKU 資訊");
        }
        
        // 使用 SELECT ... FOR UPDATE 鎖定 SKU 記錄
        $lockedSku = ProductSku::lockForUpdate()->find($sku->id);
        if (!$lockedSku) {
            throw new \Exception("商品 {$product->name} SKU 記錄不存在");
        }

        // 檢查庫存是否足夠
        if ($lockedSku->available_stock < $orderItem->qty) {
            throw new \Exception("商品 {$product->name} (SKU: {$lockedSku->sku_code}) 庫存不足，需要 {$orderItem->qty} 件，但只有 {$lockedSku->available_stock} 件");
        }

        // 更新庫存
        $lockedSku->decreaseStock($orderItem->qty);

        // 記錄庫存異動
        StockMovement::create([
            'product_id' => $product->id,
            'delta' => -$orderItem->qty, // 負數表示出庫
            'type' => 'out',
            'ref_type' => 'order',
            'ref_id' => $orderId,
        ]);

        // 檢查是否需要庫存預警（在事務提交後非同步處理）
        // 注意：這裡在事務內檢查，但實際預警處理應該在事務提交後進行
        // 如果需要在扣庫存後立即預警，可以改為使用 Job 非同步處理
        if ($lockedSku->needsStockWarning()) {
            // 使用 Job 非同步處理預警，避免在事務內執行耗時操作
            \App\Jobs\CheckStockWarningsJob::dispatch([$lockedSku->id])->afterCommit();
        }
    }

    /**
     * 還庫存
     * 
     * @param OrderItem $orderItem
     * @param int|null $orderId
     * @param string|null $refType 參考類型（'order' 或 'refund'）
     */
    private function restoreStock(OrderItem $orderItem, ?int $orderId = null, ?string $refType = 'order'): void
    {
        $product = $orderItem->product;
        $sku = $orderItem->productSku ?? $product->defaultSku;
        
        if (!$sku) {
            throw new \Exception("商品 {$product->name} 沒有 SKU 資訊");
        }
        
        // 使用 SELECT ... FOR UPDATE 鎖定 SKU 記錄
        $lockedSku = ProductSku::lockForUpdate()->find($sku->id);
        if (!$lockedSku) {
            throw new \Exception("商品 {$product->name} SKU 記錄不存在");
        }

        // 增加庫存
        $lockedSku->increaseStock($orderItem->qty);

        // 記錄庫存異動
        StockMovement::create([
            'product_id' => $product->id,
            'delta' => $orderItem->qty, // 正數表示入庫
            'type' => 'in',
            'ref_type' => $refType ?? 'order',
            'ref_id' => $orderId,
        ]);
    }

    /**
     * 清空購物車
     * 
     * @param Cart $cart
     */
    private function clearCart(Cart $cart): void
    {
        $cart->items()->delete();
    }

    /**
     * 取得使用者的訂單列表
     * 
     * @param int $userId
     * @param string $role
     * @param array $filters
     * @return Collection|LengthAwarePaginator
     */
    public function getUserOrders(int $userId, string $role = 'buyer', array $filters = [])
    {
        $query = Order::with(['items.product', 'user']);

        if ($role === 'buyer') {
            // 買家看自己下的訂單
            $query->where('user_id', $userId);
        } elseif ($role === 'seller') {
            // 賣家看賣給自己的訂單
            $query->whereHas('items.product', function ($q) use ($userId) {
                $q->where('seller_id', $userId);
            });
        }

        // 應用篩選條件
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['seller_id'])) {
            $query->whereHas('items.product', function ($q) use ($filters) {
                $q->where('seller_id', $filters['seller_id']);
            });
        }

        if (!empty($filters['date_from'])) {
            $query->where('created_at', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->where('created_at', '<=', $filters['date_to']);
        }

        $query->orderBy('created_at', 'desc');

        // 如果指定了分頁參數，使用分頁
        if (!empty($filters['limit'])) {
            return $query->paginate(
                $filters['limit'],
                ['*'],
                'page',
                $filters['page'] ?? AppConstants::PAGINATION_DEFAULT_PAGE
            );
        }

        return $query->get();
    }

    /**
     * 取得單一訂單詳情
     * 
     * @param int $orderId
     * @param int $userId
     * @param string $role
     * @return Order|null
     */
    public function getOrderById(int $orderId, int $userId, string $role = 'buyer'): ?Order
    {
        $query = Order::with(['items.product.seller', 'user']);

        if ($role === 'buyer') {
            $query->where('user_id', $userId);
        } elseif ($role === 'seller') {
            $query->whereHas('items.product', function ($q) use ($userId) {
                $q->where('seller_id', $userId);
            });
        }

        return $query->find($orderId);
    }

    /**
     * 訂單狀態轉換白名單
     */
    private const STATUS_TRANSITIONS = [
        'PENDING' => ['PAID', 'CANCELLED'],
        'PAID' => ['SHIPPED', 'CANCELLED', 'REFUNDED'],
        'SHIPPED' => ['COMPLETED'],
        'COMPLETED' => [],
        'CANCELLED' => [],
        'REFUNDED' => [],
    ];

    /**
     * 檢查狀態轉換是否有效
     * 
     * @param string $fromStatus
     * @param string $toStatus
     * @return bool
     */
    private function isValidStatusTransition(string $fromStatus, string $toStatus): bool
    {
        $allowedTransitions = self::STATUS_TRANSITIONS[$fromStatus] ?? [];
        return in_array($toStatus, $allowedTransitions);
    }

    /**
     * 轉換訂單狀態
     * 
     * @param Order $order
     * @param string $newStatus
     * @param int $userId
     * @param string $reason
     * @return Order
     * @throws \Exception
     */
    public function changeOrderStatus(Order $order, string $newStatus, int $userId, string $reason = ''): Order
    {
        $currentStatus = strtoupper($order->status);
        $newStatus = strtoupper($newStatus);

        // 檢查狀態轉換是否有效
        if (!$this->isValidStatusTransition($currentStatus, $newStatus)) {
            throw new \Exception("無法從 {$currentStatus} 轉換到 {$newStatus}");
        }

        return DB::transaction(function () use ($order, $currentStatus, $newStatus, $userId, $reason) {
            // 鎖定訂單
            $lockedOrder = Order::lockForUpdate()->find($order->id);
            if (!$lockedOrder) {
                throw new \Exception('訂單不存在');
            }

            // 檢查狀態是否已改變
            if (strtoupper($lockedOrder->status) !== $currentStatus) {
                throw new \Exception('訂單狀態已改變，無法執行此操作');
            }

            // 處理庫存相關的狀態轉換
            $this->handleStockForStatusChange($lockedOrder, $currentStatus, $newStatus);

            // 更新訂單狀態
            $lockedOrder->update(['status' => strtolower($newStatus)]);

            // 記錄狀態轉換
            OrderStatusTransition::create([
                'order_id' => $lockedOrder->id,
                'from_status' => strtolower($currentStatus),
                'to_status' => strtolower($newStatus),
                'reason' => $reason,
                'by_user_id' => $userId,
                'created_at' => now(),
            ]);

            HandleOrderStatusChanged::dispatch(
                $lockedOrder->id,
                $currentStatus,
                $newStatus,
                $userId,
                $reason
            )->afterCommit();

            return $lockedOrder->fresh();
        });
    }

    /**
     * 處理狀態轉換時的庫存操作
     * 
     * @param Order $order
     * @param string $fromStatus
     * @param string $toStatus
     * @throws \Exception
     */
    private function handleStockForStatusChange(Order $order, string $fromStatus, string $toStatus): void
    {
        $order->load('items.product');

        // 載入訂單項目的 SKU 關聯
        $order->load('items.productSku');

        // PAID 狀態時扣庫存
        if ($toStatus === 'PAID' && $fromStatus === 'PENDING') {
            foreach ($order->items as $item) {
                $this->deductStock($item, $order->id);
            }
        }

        // 取消時還庫存（只有已支付的訂單取消才需要還庫存）
        if ($toStatus === 'CANCELLED' && $fromStatus === 'PAID') {
            foreach ($order->items as $item) {
                $this->restoreStock($item, $order->id);
            }
        }

        // 退款時還庫存（使用 'refund' 作為 ref_type 以便追蹤）
        if ($toStatus === 'REFUNDED' && $fromStatus === 'PAID') {
            foreach ($order->items as $item) {
                $this->restoreStock($item, $order->id, 'refund');
            }
        }
    }

    /**
     * 檢查使用者是否有權限操作訂單
     * 
     * @param Order $order
     * @param User $user
     * @param string $action
     * @return bool
     */
    public function canUserPerformAction(Order $order, User $user, string $action): bool
    {
        $order->load('items.product');

        // Admin 可以執行所有操作
        if ($user->isAdmin()) {
            return true;
        }

        // 買家權限
        if ($user->isBuyer() && $order->user_id === $user->id) {
            return in_array($action, ['pay', 'cancel']);
        }

        // 賣家權限
        if ($user->isSeller()) {
            // 檢查訂單是否包含該賣家的商品
            $hasSellerProducts = $order->items->some(function ($item) use ($user) {
                return $item->product->seller_id === $user->id;
            });

            if ($hasSellerProducts) {
                return in_array($action, ['ship', 'complete']);
            }
        }

        return false;
    }
}
