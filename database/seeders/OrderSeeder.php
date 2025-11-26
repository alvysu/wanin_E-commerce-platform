<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusTransition;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSku;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = User::all();
        $products = Product::all();

        // 為 60% 的使用者建立訂單
        $usersWithOrders = $users->random(ceil($users->count() * 0.6));

        foreach ($usersWithOrders as $user) {
            $orderCount = fake()->numberBetween(1, 3);
            
            for ($i = 0; $i < $orderCount; $i++) {
                $this->createOrder($user, $products);
            }
        }
    }

    private function createOrder(User $user, $products): void
    {
        DB::transaction(function () use ($user, $products) {
            // 建立訂單
            $order = Order::factory()
                ->state(['user_id' => $user->id])
                ->create();

            // 隨機選擇狀態
            $statusDistribution = [
                'COMPLETED' => 0.5,
                'PAID' => 0.2,
                'SHIPPED' => 0.1,
                'CANCELLED' => 0.1,
                'REFUNDED' => 0.1,
            ];

            $status = $this->getRandomStatus($statusDistribution);
            $order->update(['status' => $status]);

            // 建立訂單項目
            $itemCount = fake()->numberBetween(1, 4);
            $totalAmount = '0';
            $orderItems = [];

            for ($i = 0; $i < $itemCount; $i++) {
                $product = $products->random();
                
                // 取得商品的預設 SKU
                $sku = $product->defaultSku;
                if (!$sku) {
                    continue; // 跳過沒有 SKU 的商品
                }
                
                $qty = fake()->numberBetween(1, 3);
                $unitPrice = $sku->effective_price;
                $lineTotal = bcmul($unitPrice, $qty, 2);

                $orderItem = OrderItem::factory()
                    ->state([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'product_sku_id' => $sku->id,
                        'product_name' => $product->name,
                        'unit_price' => $unitPrice,
                        'qty' => $qty,
                        'line_total' => $lineTotal,
                    ])
                    ->create();

                $orderItems[] = $orderItem;
                $totalAmount = bcadd($totalAmount, $lineTotal, 2);
            }

            $order->update([
                'total_amount' => $totalAmount,
            ]);

            // 建立狀態轉移記錄
            $this->createStatusTransitions($order, $status);

            // 處理庫存和付款
            $this->handleInventoryAndPayments($order, $orderItems, $status);
        });
    }

    private function getRandomStatus(array $distribution): string
    {
        $random = fake()->randomFloat(2, 0, 1);
        $cumulative = 0;

        foreach ($distribution as $status => $probability) {
            $cumulative += $probability;
            if ($random <= $cumulative) {
                return $status;
            }
        }

        return 'PENDING';
    }

    private function createStatusTransitions(Order $order, string $finalStatus): void
    {
        $transitions = [];

        switch ($finalStatus) {
            case 'COMPLETED':
                $transitions = [
                    ['from' => null, 'to' => 'PENDING'],
                    ['from' => 'PENDING', 'to' => 'PAID'],
                    ['from' => 'PAID', 'to' => 'SHIPPED'],
                    ['from' => 'SHIPPED', 'to' => 'COMPLETED'],
                ];
                break;
            case 'PAID':
                $transitions = [
                    ['from' => null, 'to' => 'PENDING'],
                    ['from' => 'PENDING', 'to' => 'PAID'],
                ];
                break;
            case 'SHIPPED':
                $transitions = [
                    ['from' => null, 'to' => 'PENDING'],
                    ['from' => 'PENDING', 'to' => 'PAID'],
                    ['from' => 'PAID', 'to' => 'SHIPPED'],
                ];
                break;
            case 'CANCELLED':
                if (fake()->boolean(50)) {
                    // PENDING -> CANCELLED
                    $transitions = [
                        ['from' => null, 'to' => 'PENDING'],
                        ['from' => 'PENDING', 'to' => 'CANCELLED'],
                    ];
                } else {
                    // PENDING -> PAID -> CANCELLED
                    $transitions = [
                        ['from' => null, 'to' => 'PENDING'],
                        ['from' => 'PENDING', 'to' => 'PAID'],
                        ['from' => 'PAID', 'to' => 'CANCELLED'],
                    ];
                }
                break;
            case 'REFUNDED':
                $transitions = [
                    ['from' => null, 'to' => 'PENDING'],
                    ['from' => 'PENDING', 'to' => 'PAID'],
                    ['from' => 'PAID', 'to' => 'REFUNDED'],
                ];
                break;
        }

        foreach ($transitions as $transition) {
            OrderStatusTransition::factory()
                ->state([
                    'order_id' => $order->id,
                    'from_status' => $transition['from'],
                    'to_status' => $transition['to'],
                    'by_user_id' => fake()->boolean(70) ? $order->user_id : null,
                ])
                ->create();
        }
    }

    private function handleInventoryAndPayments(Order $order, array $orderItems, string $status): void
    {
        $hasBeenPaid = in_array($status, ['PAID', 'SHIPPED', 'COMPLETED', 'REFUNDED']);
        $isCancelledOrRefunded = in_array($status, ['CANCELLED', 'REFUNDED']);

        // 處理庫存
        foreach ($orderItems as $item) {
            // 取得 SKU（從 order_item 的 product_sku_id 或使用預設 SKU）
            $product = \App\Models\Product::find($item->product_id);
            $sku = $item->product_sku_id 
                ? \App\Models\ProductSku::find($item->product_sku_id)
                : $product->defaultSku;
            
            if (!$sku) {
                continue; // 跳過沒有 SKU 的商品
            }
            
            $sku = \App\Models\ProductSku::where('id', $sku->id)->lockForUpdate()->first();
            
            if ($hasBeenPaid) {
                // 扣庫存
                $sku->decreaseStock($item->qty);

                StockMovement::factory()
                    ->state([
                        'product_id' => $item->product_id,
                        'delta' => -$item->qty,
                        'type' => 'out',
                        'ref_type' => 'order',
                        'ref_id' => $order->id,
                    ])
                    ->create();
            }

            if ($isCancelledOrRefunded && $hasBeenPaid) {
                // 還庫存
                $sku->increaseStock($item->qty);

                StockMovement::factory()
                    ->state([
                        'product_id' => $item->product_id,
                        'delta' => $item->qty,
                        'type' => 'release',
                        'ref_type' => 'order',
                        'ref_id' => $order->id,
                    ])
                    ->create();
            }
        }

        // 建立付款記錄
        if ($hasBeenPaid) {
            Payment::factory()
                ->state([
                    'order_id' => $order->id,
                    'amount' => $order->total_amount,
                    'status' => 'captured',
                ])
                ->create();

            if ($status === 'REFUNDED') {
                Payment::factory()
                    ->state([
                        'order_id' => $order->id,
                        'amount' => $order->total_amount,
                        'status' => 'refunded',
                    ])
                    ->create();
            }
        } elseif ($status === 'CANCELLED' && fake()->boolean(30)) {
            Payment::factory()
                ->state([
                    'order_id' => $order->id,
                    'amount' => $order->total_amount,
                    'status' => 'failed',
                ])
                ->create();
        }
    }
}
