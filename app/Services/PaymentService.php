<?php

namespace App\Services;

use App\Exceptions\CheckMacVerificationException;
use App\Exceptions\PaymentAmountMismatchException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class PaymentService
{
    /**
     * 建立支付訂單（調用第三方支付 API）
     * 
     * @param Order $order
     * @param array $options
     * @return Payment
     * @throws \Exception
     */
    public function createPayment(Order $order, array $options = []): Payment
    {
        try {
            // 建立支付記錄
            $payment = Payment::create([
                'order_id' => $order->id,
                'amount' => $order->total_amount,
                'status' => 'pending',
                'payment_method' => $options['payment_method'] ?? 'credit_card',
                'payment_gateway' => 'custom_gateway',
                'gateway_order_no' => $this->generateGatewayOrderNo($order),
                'expired_at' => now()->addMinutes(30), // 30 分鐘後過期
            ]);

            // 記錄支付建立
            PaymentLog::createLog($payment, PaymentLog::ACTION_CREATE, [
                'status' => PaymentLog::STATUS_SUCCESS,
                'metadata' => [
                    'order_id' => $order->id,
                    'amount' => $order->total_amount,
                    'payment_method' => $payment->payment_method,
                    'gateway_order_no' => $payment->gateway_order_no,
                ],
            ]);

            // 準備支付參數
            $params = $this->preparePaymentParams($order, $payment, $options);

            // 記錄 API 請求
            PaymentLog::createLog($payment, PaymentLog::ACTION_API_REQUEST, [
                'status' => PaymentLog::STATUS_PENDING,
                'request_data' => $this->sanitizeRequestData($params),
                'metadata' => [
                    'endpoint' => config('services.payment_gateway.api_url') . '/api/Cashier/AioCheckOut',
                ],
            ]);

            // 調用第三方支付 API
            $response = $this->callPaymentGateway($params, $payment);

            // 更新支付記錄
            $payment->update([
                'payment_url' => $response['transaction_url'] ?? null,
                'metadata' => [
                    'request_params' => $params,
                    'response' => $response,
                ],
            ]);

            Log::info('Payment created successfully.', [
                'payment_id' => $payment->id,
                'order_id' => $order->id,
                'gateway_order_no' => $payment->gateway_order_no,
            ]);

            return $payment->fresh();

        } catch (\Exception $e) {
            // 如果有 payment 物件，記錄錯誤日誌
            if (isset($payment)) {
                PaymentLog::createLog($payment, PaymentLog::ACTION_ERROR, [
                    'status' => PaymentLog::STATUS_FAILED,
                    'error_message' => $e->getMessage(),
                    'error_trace' => $e->getTraceAsString(),
                    'metadata' => [
                        'order_id' => $order->id,
                    ],
                ]);
            }

            Log::error('Failed to create payment.', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * 產生金流訂單號
     * 格式：PAY + YmdHis (14位) + 3位隨機數 = 20 字符
     * 
     * @param Order $order
     * @return string
     */
    private function generateGatewayOrderNo(Order $order): string
    {
        // PAY(3) + YmdHis(14) + 隨機數(3) = 20 字符（符合金流商限制）
        return 'PAY' . now()->format('YmdHis') . str_pad(random_int(0, 999), 3, '0', STR_PAD_LEFT);
    }

    /**
     * 準備支付參數
     * 
     * @param Order $order
     * @param Payment $payment
     * @param array $options
     * @return array
     */
    private function preparePaymentParams(Order $order, Payment $payment, array $options): array
    {
        // 取得商品名稱列表
        $itemNames = $order->items->map(function ($item) {
            return $item->product_name . ' x' . $item->qty;
        })->implode('#');

        // 基本參數
        $params = [
            'merchant_id' => (int) config('services.payment_gateway.merchant_id'),
            'merchant_trade_no' => $payment->gateway_order_no,
            'merchant_trade_date' => now()->format('Y/m/d H:i:s'),
            'payment_type' => 'aio',
            'amount' => (int) $order->total_amount,
            'trade_desc' => $options['trade_desc'] ?? '訂單編號：' . $order->order_no,
            'item_name' => mb_substr($itemNames, 0, 400), // 最長 400 字元
            'return_url' => config('services.payment_gateway.return_url'),
            'choose_payment' => 'Credit',
            'encrypt_type' => 1,
        ];

        // 如果有指定語系
        if (!empty($options['lang'])) {
            $params['lang'] = $options['lang'];
        }

        // 產生檢查碼
        $params['check_mac_value'] = CheckMacService::generateCheckMacValue($params);

        // 詳細記錄所有參數（除了敏感資訊）
        Log::info('Payment params prepared', [
            'merchant_id' => $params['merchant_id'],
            'merchant_trade_no' => $params['merchant_trade_no'],
            'merchant_trade_date' => $params['merchant_trade_date'],
            'amount' => $params['amount'],
            'item_name' => $params['item_name'],
            'trade_desc' => $params['trade_desc'],
            'return_url' => $params['return_url'],
            'check_mac_value' => $params['check_mac_value'],
            'all_params' => $params,
        ]);

        return $params;
    }

    /**
     * 調用第三方支付 API
     * 
     * @param array $params
     * @param Payment|null $payment
     * @return array
     * @throws \Exception
     */
    private function callPaymentGateway(array $params, ?Payment $payment = null): array
    {
        $apiUrl = config('services.payment_gateway.api_url');
        $endpoint = $apiUrl . '/api/Cashier/AioCheckOut';

        // 記錄請求參數（隱藏敏感資訊）
        Log::info('Calling payment gateway API', [
            'endpoint' => $endpoint,
            'merchant_id' => $params['merchant_id'] ?? null,
            'merchant_trade_no' => $params['merchant_trade_no'] ?? null,
            'amount' => $params['amount'] ?? null,
        ]);

        try {
            // 使用 asForm() 發送 application/x-www-form-urlencoded 格式
            $response = Http::timeout(30)
                ->asForm()
                ->post($endpoint, $params);

            // 記錄回應狀態
            Log::info('Payment gateway response received', [
                'status' => $response->status(),
                'body_length' => strlen($response->body()),
            ]);

            if (!$response->successful()) {
                $errorData = $response->json();
                Log::error('Payment gateway API error', [
                    'status' => $response->status(),
                    'error_data' => $errorData,
                ]);
                throw new \Exception(
                    '支付 API 調用失敗：' . ($errorData['error_msg'] ?? '未知錯誤'),
                    $errorData['error_code'] ?? 0
                );
            }

            $data = $response->json();

            if (empty($data['transaction_url'])) {
                // 記錄錯誤回應
                if ($payment) {
                    PaymentLog::createLog($payment, PaymentLog::ACTION_API_RESPONSE, [
                        'status' => PaymentLog::STATUS_FAILED,
                        'response_data' => $data,
                        'error_message' => '支付 API 回應格式錯誤：缺少 transaction_url',
                    ]);
                }

                Log::error('Payment gateway response missing transaction_url', [
                    'response_data' => $data,
                ]);
                throw new \Exception('支付 API 回應格式錯誤：缺少 transaction_url');
            }

            // 記錄成功回應
            if ($payment) {
                PaymentLog::createLog($payment, PaymentLog::ACTION_API_RESPONSE, [
                    'status' => PaymentLog::STATUS_SUCCESS,
                    'response_data' => $data,
                    'metadata' => [
                        'transaction_url' => $data['transaction_url'] ?? null,
                    ],
                ]);
            }

            Log::info('Payment gateway API call successful', [
                'transaction_url' => $data['transaction_url'] ?? null,
            ]);

            return $data;

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            // 記錄連接錯誤
            if ($payment) {
                PaymentLog::createLog($payment, PaymentLog::ACTION_ERROR, [
                    'status' => PaymentLog::STATUS_FAILED,
                    'error_message' => '支付 API 網路連接失敗：' . $e->getMessage(),
                    'error_trace' => $e->getTraceAsString(),
                    'metadata' => [
                        'endpoint' => $endpoint,
                    ],
                ]);
            }

            Log::error('Payment gateway connection failed', [
                'error' => $e->getMessage(),
                'endpoint' => $endpoint,
            ]);
            throw new \Exception('支付 API 網路連接失敗：' . $e->getMessage());
        } catch (\Illuminate\Http\Client\RequestException $e) {
            // 記錄請求錯誤
            if ($payment) {
                PaymentLog::createLog($payment, PaymentLog::ACTION_ERROR, [
                    'status' => PaymentLog::STATUS_FAILED,
                    'error_message' => '支付 API 網路請求失敗：' . $e->getMessage(),
                    'error_trace' => $e->getTraceAsString(),
                    'metadata' => [
                        'endpoint' => $endpoint,
                    ],
                ]);
            }

            Log::error('Payment gateway request failed', [
                'error' => $e->getMessage(),
                'endpoint' => $endpoint,
            ]);
            throw new \Exception('支付 API 網路請求失敗：' . $e->getMessage());
        }
    }

    /**
     * 查詢支付訂單狀態
     * 
     * @param array $filters
     * @return array
     * @throws \Exception
     */
    public function queryPaymentOrders(array $filters): array
    {
        $apiUrl = config('services.payment_gateway.api_url');
        $endpoint = $apiUrl . '/api/list';

        try {
            $params = [
                'merchant_id' => (int) config('services.payment_gateway.merchant_id'),
                'begin_at' => $filters['begin_at'] ?? now()->subDays(7)->format('Y/m/d H:i:s'),
                'end_at' => $filters['end_at'] ?? now()->format('Y/m/d H:i:s'),
            ];

            // 可選參數
            if (!empty($filters['limit'])) {
                $params['limit'] = (int) $filters['limit'];
            }
            if (!empty($filters['offset'])) {
                $params['offset'] = (int) $filters['offset'];
            }
            if (isset($filters['is_successful'])) {
                $params['is_successful'] = (int) $filters['is_successful'];
            }
            if (!empty($filters['merchant_trade_no'])) {
                $params['merchant_trade_no'] = $filters['merchant_trade_no'];
            }

            // 產生檢查碼（某些支付網關的查詢 API 可能不需要）
            // 如果查詢 API 持續失敗，可以嘗試註解掉下面這行
            $params['check_mac_value'] = CheckMacService::generateCheckMacValue($params);

            // 記錄請求資訊（包含生成的 check_mac_value）
            Log::info('Querying payment gateway orders', [
                'endpoint' => $endpoint,
                'merchant_id' => $params['merchant_id'],
                'merchant_trade_no' => $params['merchant_trade_no'] ?? null,
                'time_range' => [
                    'begin' => $params['begin_at'],
                    'end' => $params['end_at'],
                ],
                'check_mac_value' => $params['check_mac_value'],
            ]);

            // 嘗試使用 POST 方法發送（某些支付網關的查詢 API 使用 POST）
            $response = Http::timeout(30)
                ->asForm()
                ->acceptJson()
                ->post($endpoint, $params);

            // 記錄回應狀態
            Log::info('Payment gateway list response received', [
                'status' => $response->status(),
                'body_length' => strlen($response->body()),
            ]);

            if (!$response->successful()) {
                $errorBody = $response->body();
                Log::error('Payment gateway list API error', [
                    'status' => $response->status(),
                    'body' => $errorBody,
                ]);
                throw new \Exception('查詢支付訂單失敗：API 回應錯誤（HTTP ' . $response->status() . '）');
            }

            $result = $response->json();

            Log::info('Payment gateway list query successful', [
                'count' => $result['count'] ?? 0,
                'list_items' => count($result['list'] ?? []),
            ]);

            return $result;

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error('Payment gateway list connection failed', [
                'error' => $e->getMessage(),
                'endpoint' => $endpoint,
                'params' => $params ?? [],
            ]);
            throw new \Exception('查詢支付訂單失敗：網路連接錯誤 - ' . $e->getMessage());
        } catch (\Illuminate\Http\Client\RequestException $e) {
            Log::error('Payment gateway list request failed', [
                'error' => $e->getMessage(),
                'endpoint' => $endpoint,
            ]);
            throw new \Exception('查詢支付訂單失敗：請求錯誤 - ' . $e->getMessage());
        } catch (\Exception $e) {
            Log::error('Failed to query payment orders.', [
                'filters' => $filters,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 同步支付訂單狀態
     * 從第三方支付查詢訂單狀態並更新本地記錄
     * 
     * @param Payment $payment
     * @return Payment
     * @throws \Exception
     */
    public function syncPaymentStatus(Payment $payment): Payment
    {
        try {
            $result = $this->queryPaymentOrders([
                'merchant_trade_no' => $payment->gateway_order_no,
                'begin_at' => $payment->created_at->format('Y/m/d H:i:s'),
                'end_at' => now()->format('Y/m/d H:i:s'),
                'limit' => 1,
            ]);

            if (empty($result['list']) || count($result['list']) === 0) {
                Log::warning('Payment not found in gateway.', [
                    'payment_id' => $payment->id,
                    'gateway_order_no' => $payment->gateway_order_no,
                ]);
                return $payment;
            }

            $gatewayOrder = $result['list'][0];
            $tradeStatus = (int) $gatewayOrder['trade_status'];

            // 根據金流狀態更新本地狀態
            $newStatus = match ($tradeStatus) {
                200 => 'paid',    // 完成交易
                900 => 'failed',  // 交易失敗
                default => 'pending', // 交易中
            };

            if ($payment->status !== $newStatus) {
                $oldStatus = $payment->status;

                $payment->update([
                    'status' => $newStatus,
                    'paid_at' => $tradeStatus === 200 ? now() : null,
                    'metadata' => array_merge($payment->metadata ?? [], [
                        'gateway_sync' => $gatewayOrder,
                        'synced_at' => now()->toISOString(),
                    ]),
                ]);

                // 記錄狀態變更
                PaymentLog::createLog($payment, PaymentLog::ACTION_STATUS_CHANGE, [
                    'status' => PaymentLog::STATUS_SUCCESS,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'metadata' => [
                        'trade_status' => $tradeStatus,
                        'gateway_order' => $gatewayOrder,
                        'synced_at' => now()->toISOString(),
                    ],
                ]);

                Log::info('Payment status synced.', [
                    'payment_id' => $payment->id,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                ]);
            }

            // 記錄同步操作
            PaymentLog::createLog($payment, PaymentLog::ACTION_SYNC, [
                'status' => PaymentLog::STATUS_SUCCESS,
                'response_data' => $gatewayOrder,
                'metadata' => [
                    'trade_status' => $tradeStatus,
                ],
            ]);

            return $payment->fresh();

        } catch (\Exception $e) {
            Log::error('Failed to sync payment status.', [
                'payment_id' => $payment->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 處理支付結果通知（Webhook）
     * 
     * @param array $payload
     * @return Payment
     * @throws \Exception
     */
    public function handlePaymentNotification(array $payload): Payment
    {
        // 驗證檢查碼
        $checkMacResult = $this->verifyCheckMac($payload);
        if (!$checkMacResult['valid']) {
            // 拋出自定義異常，包含詳細的驗證信息
            throw new CheckMacVerificationException(
                '檢查碼驗證失敗',
                $checkMacResult['details'],
                $checkMacResult['calculated']
            );
        }

        // 查找支付記錄
        $payment = Payment::where('gateway_order_no', $payload['merchant_trade_no'])->first();

        if (!$payment) {
            throw new \Exception('找不到對應的支付記錄');
        }

        // 記錄 Webhook 接收（在找到 payment 後才記錄）
        $webhookLog = PaymentLog::createLog($payment, PaymentLog::ACTION_WEBHOOK, [
            'status' => PaymentLog::STATUS_PENDING,
            'request_data' => $payload,
            'source' => PaymentLog::SOURCE_WEBHOOK,
        ]);

        // 檢查金額是否一致
        // 注意：金流商可能以「分」為單位，需要轉換
        // 資料庫存的是「元」（decimal），Webhook 傳的是「分」（integer）
        $expectedAmountInCents = (int) round($payment->amount * 100); // 轉換為分
        $receivedAmount = (int) $payload['amount'];
        
        if ($expectedAmountInCents != $receivedAmount) {
            $webhookLog->update([
                'status' => PaymentLog::STATUS_FAILED,
                'error_message' => '支付金額不一致',
                'metadata' => [
                    'expected_amount_yuan' => $payment->amount,
                    'expected_amount_cents' => $expectedAmountInCents,
                    'received_amount' => $receivedAmount,
                ],
            ]);

            Log::warning('Payment amount mismatch.', [
                'payment_id' => $payment->id,
                'expected_amount_yuan' => $payment->amount,
                'expected_amount_cents' => $expectedAmountInCents,
                'received_amount' => $receivedAmount,
            ]);
            
            // 拋出自定義異常，包含正確金額信息
            throw new PaymentAmountMismatchException(
                '支付金額不一致',
                $expectedAmountInCents,
                $receivedAmount,
                $payment->amount
            );
        }

        // 更新支付狀態
        $isSuccess = (int) $payload['rtn_code'] === 1;
        $newStatus = $isSuccess ? 'paid' : 'failed';
        $oldStatus = $payment->status;

        $payment->update([
            'status' => $newStatus,
            'paid_at' => $isSuccess ? Carbon::createFromFormat('Y/m/d H:i:s', $payload['payment_date']) : null,
            'callback_data' => $payload,
            'metadata' => array_merge($payment->metadata ?? [], [
                'rtn_msg' => $payload['rtn_msg'],
                'payment_date' => $payload['payment_date'],
                'trade_date' => $payload['trade_date'],
            ]),
        ]);

        // 記錄狀態變更
        if ($oldStatus !== $newStatus) {
            PaymentLog::createLog($payment, PaymentLog::ACTION_STATUS_CHANGE, [
                'status' => PaymentLog::STATUS_SUCCESS,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'metadata' => [
                    'rtn_code' => $payload['rtn_code'],
                    'rtn_msg' => $payload['rtn_msg'],
                    'payment_date' => $payload['payment_date'],
                    'trade_date' => $payload['trade_date'],
                ],
                'source' => PaymentLog::SOURCE_WEBHOOK,
            ]);
        }

        // 更新 webhook log 狀態
        $webhookLog->update([
            'status' => PaymentLog::STATUS_SUCCESS,
            'response_data' => [
                'rtn_code' => $payload['rtn_code'],
                'rtn_msg' => $payload['rtn_msg'],
                'payment_status' => $newStatus,
            ],
        ]);

        // 如果支付成功，更新訂單狀態
        if ($isSuccess) {
            $order = $payment->order;
            if ($order && $order->status === 'pending') {
                app(OrderService::class)->changeOrderStatus(
                    $order,
                    'paid',
                    $order->user_id,
                    '支付完成'
                );
            }
        }

        Log::info('Payment notification processed.', [
            'payment_id' => $payment->id,
            'status' => $newStatus,
            'rtn_code' => $payload['rtn_code'],
            'rtn_msg' => $payload['rtn_msg'],
        ]);

        return $payment->fresh();
    }

    /**
     * 驗證檢查碼
     * 
     * @param array $payload
     * @return array ['valid' => bool, 'calculated' => string, 'incoming' => string, 'details' => array]
     */
    private function verifyCheckMac(array $payload): array
    {
        $calculated = CheckMacService::generateCheckMacValue($payload);
        $incoming = strtoupper((string) ($payload['check_mac_value'] ?? ''));

        $isValid = hash_equals($calculated, $incoming);

        // 準備詳細信息用於調試
        $details = [
            'calculated_check_mac_value' => $calculated,
            'incoming_check_mac_value' => $incoming,
            'match' => $isValid,
        ];

        // 如果驗證失敗，提供更多調試信息
        if (!$isValid) {
            // 記錄用於計算的參數（不包含敏感信息）
            $paramsForCalculation = $payload;
            unset($paramsForCalculation['check_mac_value']);
            ksort($paramsForCalculation);
            
            $details['calculation_params'] = $paramsForCalculation;
            $details['params_count'] = count($paramsForCalculation);
            $details['hash_key_length'] = strlen(config('services.payment_gateway.hash_key', ''));
            $details['hash_iv_length'] = strlen(config('services.payment_gateway.hash_iv', ''));
        }

        return [
            'valid' => $isValid,
            'calculated' => $calculated,
            'incoming' => $incoming,
            'details' => $details,
        ];
    }

    /**
     * 清理請求資料，移除敏感資訊
     * 
     * @param array $data
     * @return array
     */
    private function sanitizeRequestData(array $data): array
    {
        // 複製資料以避免修改原始資料
        $sanitized = $data;

        // 移除或遮蔽敏感資訊（如果需要）
        // 目前保留所有資料，因為 check_mac_value 需要完整資料才能驗證
        // 如果未來需要隱藏某些欄位，可以在這裡處理

        return $sanitized;
    }
}

