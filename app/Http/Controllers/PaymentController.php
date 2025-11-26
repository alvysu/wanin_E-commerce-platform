<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class PaymentController extends Controller
{
    protected PaymentService $paymentService;

    public function __construct(PaymentService $paymentService)
    {
        $this->paymentService = $paymentService;
    }

    /**
     * 建立支付訂單
     * 
     * @param Request $request
     * @param int $orderId
     * @return JsonResponse
     */
    public function createPayment(Request $request, int $orderId): JsonResponse
    {
        try {
            // 查找訂單
            $order = Order::with('items.product')->find($orderId);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => '訂單不存在',
                ], 404);
            }

            // 驗證訂單是否屬於當前使用者
            if ($order->user_id !== $request->user()->id) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限操作此訂單',
                ], 403);
            }

            // 檢查訂單狀態
            if ($order->status !== 'pending') {
                return response()->json([
                    'success' => false,
                    'message' => '訂單狀態不允許建立支付',
                    'current_status' => $order->status,
                ], 400);
            }

            // 檢查是否已有待付款的支付記錄
            $existingPayment = $order->payments()
                ->where('status', 'pending')
                ->where('expired_at', '>', now())
                ->first();

            // 如果有現有的支付記錄，且有有效的 payment_url，就回傳
            if ($existingPayment && $existingPayment->payment_url) {
                return response()->json([
                    'success' => true,
                    'message' => '已有待付款的支付訂單',
                    'data' => [
                        'payment_id' => $existingPayment->id,
                        'payment_url' => $existingPayment->payment_url,
                        'gateway_order_no' => $existingPayment->gateway_order_no,
                        'amount' => $existingPayment->amount,
                        'expired_at' => $existingPayment->expired_at,
                    ],
                ]);
            }

            // 如果有 pending 的記錄但沒有 payment_url（表示之前打金流失敗）
            // 將舊記錄標記為失敗，然後建立新的
            if ($existingPayment && !$existingPayment->payment_url) {
                Log::warning('Found pending payment without payment_url, marking as failed', [
                    'payment_id' => $existingPayment->id,
                    'order_id' => $orderId,
                ]);
                $existingPayment->update(['status' => 'failed']);
            }

            // 驗證可選參數
            $validator = Validator::make($request->all(), [
                'payment_method' => ['nullable', 'string', 'in:credit_card,bank_transfer'],
                'trade_desc' => ['nullable', 'string', 'max:200'],
                'lang' => ['nullable', 'string', 'in:zh,en'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => '參數驗證失敗',
                    'errors' => $validator->errors(),
                ], 422);
            }

            // 建立支付訂單
            $payment = $this->paymentService->createPayment($order, [
                'payment_method' => $request->input('payment_method', 'credit_card'),
                'trade_desc' => $request->input('trade_desc'),
                'lang' => $request->input('lang', 'zh'),
            ]);

            return response()->json([
                'success' => true,
                'message' => '支付訂單建立成功',
                'data' => [
                    'payment_id' => $payment->id,
                    'payment_url' => $payment->payment_url,
                    'gateway_order_no' => $payment->gateway_order_no,
                    'amount' => $payment->amount,
                    'expired_at' => $payment->expired_at,
                ],
            ], 201);

        } catch (\Exception $e) {
            Log::error('Failed to create payment.', [
                'order_id' => $orderId,
                'user_id' => $request->user()->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => '建立支付訂單失敗：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 查詢支付訂單狀態
     * 
     * @param Request $request
     * @param int $paymentId
     * @return JsonResponse
     */
    public function getPaymentStatus(Request $request, int $paymentId): JsonResponse
    {
        try {
            $payment = Payment::with('order')->find($paymentId);

            if (!$payment) {
                return response()->json([
                    'success' => false,
                    'message' => '支付記錄不存在',
                ], 404);
            }

            // 驗證權限
            if ($payment->order->user_id !== $request->user()->id) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限查詢此支付記錄',
                ], 403);
            }

            // 如果狀態是 pending 且建立時間超過 1 分鐘，自動同步狀態
            // 這樣可以確保查詢時獲得最新狀態
            if ($payment->status === 'pending' && $payment->created_at->diffInMinutes(now()) > 1) {
                try {
                    $payment = $this->paymentService->syncPaymentStatus($payment);
                } catch (\Exception $e) {
                    // 同步失敗不影響查詢，只記錄日誌
                    Log::warning('Auto sync payment status failed during query.', [
                        'payment_id' => $paymentId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // 重新載入以確保取得最新狀態
            $payment = $payment->fresh();

            return response()->json([
                'success' => true,
                'data' => [
                    'payment_id' => $payment->id,
                    'order_id' => $payment->order_id,
                    'order_no' => $payment->order->order_no,
                    'gateway_order_no' => $payment->gateway_order_no,
                    'amount' => $payment->amount,
                    'status' => $payment->status,
                    'payment_method' => $payment->payment_method,
                    'payment_gateway' => $payment->payment_gateway,
                    'payment_url' => $payment->payment_url,
                    'paid_at' => $payment->paid_at,
                    'expired_at' => $payment->expired_at,
                    'created_at' => $payment->created_at,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get payment status.', [
                'payment_id' => $paymentId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => '查詢支付狀態失敗',
            ], 500);
        }
    }

    /**
     * 同步支付狀態（從第三方金流查詢）
     * 
     * @param Request $request
     * @param int $paymentId
     * @return JsonResponse
     */
    public function syncPaymentStatus(Request $request, int $paymentId): JsonResponse
    {
        try {
            $payment = Payment::with('order')->find($paymentId);

            if (!$payment) {
                return response()->json([
                    'success' => false,
                    'message' => '支付記錄不存在',
                ], 404);
            }

            // 驗證權限
            if ($payment->order->user_id !== $request->user()->id) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限操作此支付記錄',
                ], 403);
            }

            // 同步支付狀態
            $payment = $this->paymentService->syncPaymentStatus($payment);

            return response()->json([
                'success' => true,
                'message' => '支付狀態已同步',
                'data' => [
                    'payment_id' => $payment->id,
                    'status' => $payment->status,
                    'paid_at' => $payment->paid_at,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to sync payment status.', [
                'payment_id' => $paymentId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => '同步支付狀態失敗：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 查詢訂單的所有支付記錄
     * 
     * @param Request $request
     * @param int $orderId
     * @return JsonResponse
     */
    public function getOrderPayments(Request $request, int $orderId): JsonResponse
    {
        try {
            $order = Order::find($orderId);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => '訂單不存在',
                ], 404);
            }

            // 驗證權限
            if ($order->user_id !== $request->user()->id) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限查詢此訂單',
                ], 403);
            }

            $payments = $order->payments()
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($payment) {
                    return [
                        'payment_id' => $payment->id,
                        'gateway_order_no' => $payment->gateway_order_no,
                        'amount' => $payment->amount,
                        'status' => $payment->status,
                        'payment_method' => $payment->payment_method,
                        'payment_url' => $payment->payment_url,
                        'paid_at' => $payment->paid_at,
                        'expired_at' => $payment->expired_at,
                        'created_at' => $payment->created_at,
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => [
                    'order_id' => $order->id,
                    'order_no' => $order->order_no,
                    'total_amount' => $order->total_amount,
                    'order_status' => $order->status,
                    'payments' => $payments,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get order payments.', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => '查詢訂單支付記錄失敗',
            ], 500);
        }
    }

    /**
     * 查詢金流訂單列表（管理員功能）
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function queryGatewayOrders(Request $request): JsonResponse
    {
        try {
            // 檢查是否為管理員（這裡簡化處理，實際應該使用 Policy 或 Middleware）
            if (!$request->user()->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => '無權限執行此操作',
                ], 403);
            }

            $validator = Validator::make($request->all(), [
                'begin_at' => ['nullable', 'date_format:Y/m/d H:i:s'],
                'end_at' => ['nullable', 'date_format:Y/m/d H:i:s'],
                'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
                'offset' => ['nullable', 'integer', 'min:0'],
                'is_successful' => ['nullable', 'integer', 'in:0,1'],
                'merchant_trade_no' => ['nullable', 'string'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => '參數驗證失敗',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $result = $this->paymentService->queryPaymentOrders($request->all());

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to query gateway orders.', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => '查詢金流訂單失敗：' . $e->getMessage(),
            ], 500);
        }
    }
}

