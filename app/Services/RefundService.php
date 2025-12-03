<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RefundService
{
    protected $orderService;

    public function __construct(OrderService $orderService)
    {
        $this->orderService = $orderService;
    }

    /**
     * 建立退款申請
     * 
     * @param Order $order
     * @param User $user
     * @param array $bankAccountData
     * @param string $reason
     * @return Refund
     * @throws \Exception
     */
    public function createRefund(Order $order, User $user, array $bankAccountData, string $reason): Refund
    {
        // 檢查訂單狀態
        if (strtoupper($order->status) !== 'PAID') {
            throw new \Exception('只有已支付的訂單才能申請退款');
        }

        return DB::transaction(function () use ($order, $user, $bankAccountData, $reason) {
            // 鎖定訂單以防止並發問題
            $lockedOrder = Order::lockForUpdate()->find($order->id);
            if (!$lockedOrder) {
                throw new \Exception('訂單不存在');
            }

            // 再次檢查訂單狀態（可能在鎖定期間改變）
            if (strtoupper($lockedOrder->status) !== 'PAID') {
                throw new \Exception('只有已支付的訂單才能申請退款');
            }

            // 在事務內檢查是否已有退款記錄（使用鎖定查詢）
            $existingRefund = Refund::where('order_id', $lockedOrder->id)
                ->whereIn('status', ['pending', 'processing', 'approved'])
                ->lockForUpdate()
                ->first();

            if ($existingRefund) {
                throw new \Exception('此訂單已有進行中的退款申請');
            }

            // 取得訂單的支付記錄（鎖定查詢）
            $payment = Payment::where('order_id', $lockedOrder->id)
                ->where('status', 'paid')
                ->lockForUpdate()
                ->first();

            if (!$payment) {
                throw new \Exception('找不到訂單的支付記錄');
            }

            // 建立退款記錄
            $refund = Refund::create([
                'payment_id' => $payment->id,
                'order_id' => $lockedOrder->id,
                'amount' => $lockedOrder->total_amount,
                'status' => 'pending',
                'reason' => $reason,
                'bank_name' => $bankAccountData['bank_name'],
                'bank_code' => $bankAccountData['bank_code'] ?? null,
                'account_number' => $bankAccountData['account_number'],
                'account_name' => $bankAccountData['account_name'],
                'branch_name' => $bankAccountData['branch_name'] ?? null,
                'metadata' => [
                    'requested_by' => $user->id,
                    'requested_at' => now()->toDateTimeString(),
                ],
            ]);

            Log::info('退款申請已建立', [
                'refund_id' => $refund->id,
                'order_id' => $lockedOrder->id,
                'user_id' => $user->id,
            ]);

            return $refund;
        });
    }

    /**
     * 處理退款（更新訂單狀態並還庫存）
     * 
     * @param Refund $refund
     * @param User $user
     * @return Order
     * @throws \Exception
     */
    public function processRefund(Refund $refund, User $user): Order
    {
        // 只使用資料庫鎖（lockForUpdate）即可防止並發問題
        // 因為所有服務器都連接到同一個資料庫
        return DB::transaction(function () use ($refund, $user) {
            // 在事務內鎖定並檢查退款狀態
            $lockedRefund = Refund::lockForUpdate()->find($refund->id);
            if (!$lockedRefund) {
                throw new \Exception('退款記錄不存在');
            }

            if ($lockedRefund->status !== 'pending') {
                throw new \Exception('只有待處理的退款申請才能處理');
            }

            // 鎖定訂單（避免在 changeOrderStatus 中重複鎖定）
            $order = Order::lockForUpdate()->find($lockedRefund->order_id);
            if (!$order) {
                throw new \Exception('訂單不存在');
            }

            // 檢查訂單狀態（必須是 PAID）
            if (strtoupper($order->status) !== 'PAID') {
                throw new \Exception('只有已支付的訂單才能退款');
            }

            // 更新退款狀態為處理中
            $lockedRefund->update([
                'status' => 'processing',
            ]);

            // 更新訂單狀態為 REFUNDED（OrderService 會自動處理庫存歸還）
            // 注意：changeOrderStatus 內部也有事務，但 Laravel 會將嵌套事務視為同一個事務
            $updatedOrder = $this->orderService->changeOrderStatus(
                $order,
                'REFUNDED',
                $user->id,
                '訂單退款：' . $lockedRefund->reason
            );

            // 更新退款狀態為已完成（先更新狀態，再計算退款總額）
            $lockedRefund->update([
                'status' => 'completed',
                'approved_by' => $user->id,
                'approved_at' => now(),
                'completed_at' => now(),
            ]);

            // 更新 Payment 表的退款金額（鎖定 Payment 以防止並發問題）
            $payment = Payment::lockForUpdate()->find($lockedRefund->payment_id);
            if ($payment) {
                $totalRefunded = Refund::where('payment_id', $payment->id)
                    ->where('status', 'completed')
                    ->sum('amount');
                
                $payment->update([
                    'refund_amount' => $totalRefunded,
                ]);
            }

            Log::info('退款處理完成', [
                'refund_id' => $lockedRefund->id,
                'order_id' => $order->id,
                'payment_id' => $payment->id ?? null,
                'refund_amount' => $lockedRefund->amount,
                'user_id' => $user->id,
            ]);

            return $updatedOrder;
        });
    }

    /**
     * 拒絕退款申請
     * 
     * @param Refund $refund
     * @param User $user
     * @param string $rejectionReason
     * @return Refund
     * @throws \Exception
     */
    public function rejectRefund(Refund $refund, User $user, string $rejectionReason): Refund
    {
        // 只使用資料庫鎖（lockForUpdate）即可防止並發問題
        return DB::transaction(function () use ($refund, $user, $rejectionReason) {
            // 在事務內鎖定並檢查退款狀態
            $lockedRefund = Refund::lockForUpdate()->find($refund->id);
            if (!$lockedRefund) {
                throw new \Exception('退款記錄不存在');
            }

            if ($lockedRefund->status !== 'pending') {
                throw new \Exception('只有待處理的退款申請才能拒絕');
            }

            $lockedRefund->update([
                'status' => 'rejected',
                'approved_by' => $user->id,
                'approved_at' => now(),
                'rejection_reason' => $rejectionReason,
            ]);

            Log::info('退款申請已拒絕', [
                'refund_id' => $lockedRefund->id,
                'order_id' => $lockedRefund->order_id,
                'user_id' => $user->id,
                'rejection_reason' => $rejectionReason,
            ]);

            return $lockedRefund;
        });
    }

    /**
     * 取得訂單的退款記錄
     * 
     * @param Order $order
     * @return Refund|null
     */
    public function getOrderRefund(Order $order): ?Refund
    {
        return Refund::where('order_id', $order->id)
            ->orderBy('created_at', 'desc')
            ->first();
    }
}

