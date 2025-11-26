<?php

namespace App\Http\Controllers;

use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class PaymentWebhookController extends Controller
{
    protected PaymentService $paymentService;

    public function __construct(PaymentService $paymentService)
    {
        $this->paymentService = $paymentService;
    }

    /**
     * 處理支付結果通知（Webhook）
     * 
     * 根據 API 規格，成功回傳：{"received": true}
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();

        Log::info('Payment webhook received.', ['payload' => $payload]);

        // 驗證請求參數
        $validator = Validator::make($payload, [
            'merchant_id' => ['required', 'integer'],
            'merchant_trade_no' => ['required', 'string'],
            'rtn_code' => ['required', 'integer'],
            'rtn_msg' => ['required', 'string'],
            'amount' => ['required', 'integer'],
            'payment_date' => ['required', 'string'],
            'trade_date' => ['required', 'string'],
            'check_mac_value' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            Log::warning('Payment webhook validation failed.', [
                'errors' => $validator->errors()->toArray(),
            ]);

            // 即使驗證失敗，也要回傳 received: false，避免金流商重複通知
            return response()->json([
                'received' => false,
                'error' => 'Invalid payload.',
                'details' => $validator->errors()->messages(),
            ], 422);
        }

        try {
            // 使用 PaymentService 處理支付通知
            $this->paymentService->handlePaymentNotification($payload);

            Log::info('Payment webhook processed successfully.', [
                'merchant_trade_no' => $payload['merchant_trade_no'],
            ]);

            // 根據 API 規格回傳
            return response()->json([
                'received' => true,
            ]);

        } catch (\Exception $e) {
            Log::error('Payment webhook processing failed.', [
                'merchant_trade_no' => $payload['merchant_trade_no'] ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // 發生錯誤也要回傳，避免金流商重複通知
            return response()->json([
                'received' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}

