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
    public function __construct(protected PaymentRedisCacheService $paymentCache)
    {
    }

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

            // 將 pending 狀態暫存到 Redis，方便快速查詢與併發控制
            $this->paymentCache->rememberPending($payment);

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
        // 取得商品名稱列表，回傳 商品名稱 x 數量 的字串
        // $itemNamesArray = [];
        // foreach ($order->items as $item) {
        //     $itemNamesArray[] = $item->product_name . ' x' . $item->qty;
        // }
        // $itemNames = implode('#', $itemNamesArray);
        
        // 方法鍊寫法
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
            //Laravel 預設是 JSON，所以要特別改格式
            // 使用 asForm() 發送 application/x-www-form-urlencoded 格式
            //timeout(30)防止第三方金流 API 掛住或很慢時，系統一直卡住不回應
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
            // 如果指定了 merchant_trade_no，使用單筆查詢模式（只包含必要參數）
            // 否則使用列表查詢模式（包含時間範圍）
            $isSingleOrderQuery = !empty($filters['merchant_trade_no']);
            
            $params = [
                'merchant_id' => (int) config('services.payment_gateway.merchant_id'),
            ];

            if ($isSingleOrderQuery) {
                // 單筆查詢：只需要 merchant_id 和 merchant_trade_no
                $params['merchant_trade_no'] = $filters['merchant_trade_no'];
            } else {
                // 列表查詢：需要時間範圍
                $params['begin_at'] = $filters['begin_at'] ?? now()->subDays(7)->format('Y/m/d H:i:s');
                $params['end_at'] = $filters['end_at'] ?? now()->format('Y/m/d H:i:s');
                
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
            }

            // 產生檢查碼（某些支付網關的查詢 API 可能不需要）
            // 如果查詢 API 持續失敗，可以嘗試註解掉下面這行
            $params['check_mac_value'] = CheckMacService::generateCheckMacValue($params);

            // 記錄請求資訊（包含生成的 check_mac_value）
            $logData = [
                'endpoint' => $endpoint,
                'merchant_id' => $params['merchant_id'],
                'query_type' => $isSingleOrderQuery ? 'single' : 'list',
                'check_mac_value' => $params['check_mac_value'],
            ];
            
            if ($isSingleOrderQuery) {
                $logData['merchant_trade_no'] = $params['merchant_trade_no'];
            } else {
                $logData['time_range'] = [
                    'begin' => $params['begin_at'],
                    'end' => $params['end_at'],
                ];
                if (isset($params['limit'])) {
                    $logData['limit'] = $params['limit'];
                }
                if (isset($params['offset'])) {
                    $logData['offset'] = $params['offset'];
                }
            }
            
            Log::info('Querying payment gateway orders', $logData);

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
                $statusCode = $response->status();
                
                Log::error('Payment gateway list API error', [
                    'status' => $statusCode,
                    'endpoint' => $endpoint,
                    'body' => $errorBody,
                ]);
                
                // 針對 404 錯誤提供更詳細的說明
                if ($statusCode === 404) {
                    throw new \Exception(
                        '查詢支付訂單失敗：金流商的查詢 API 端點不存在（HTTP 404）。' .
                        '請確認金流商是否有提供查詢訂單列表的功能，或聯繫金流商確認正確的 API 端點。' .
                        '目前使用的端點：' . $endpoint
                    );
                }
                
                throw new \Exception('查詢支付訂單失敗：API 回應錯誤（HTTP ' . $statusCode . '）');
            }

            $result = $response->json();

            // 如果是單筆查詢，回應可能是直接的訂單資料，而不是包裹在 list 中
            // 需要將其標準化為列表格式，以便統一處理
            if (!isset($result['list'])) {
                // 如果回應中沒有 list 欄位，可能是單筆查詢的回應
                // 檢查是否有訂單相關欄位（如 merchant_trade_no, rtn_code 等）
                if (isset($result['merchant_trade_no']) || isset($result['rtn_code'])) {
                    // 將單筆回應包裝成列表格式
                    $result = [
                        'count' => 1,
                        'list' => [$result],
                    ];
                } else {
                    // 如果格式不正確，嘗試其他可能的格式
                    Log::warning('Unexpected payment gateway response format', [
                        'response_keys' => array_keys($result),
                        'response' => $result,
                    ]);
                    // 假設回應本身就是列表
                    if (is_array($result) && !empty($result)) {
                        $result = [
                            'count' => count($result),
                            'list' => $result,
                        ];
                    } else {
                        $result = [
                            'count' => 0,
                            'list' => [],
                        ];
                    }
                }
            }

            Log::info('Payment gateway query successful', [
                'count' => $result['count'] ?? 0,
                'list_items' => count($result['list'] ?? []),
                'is_single_query' => $isSingleOrderQuery,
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
            // 只使用 merchant_trade_no 查詢單筆訂單，不包含時間範圍
            $result = $this->queryPaymentOrders([
                'merchant_trade_no' => $payment->gateway_order_no,
            ]);

            if (empty($result['list']) || count($result['list']) === 0) {
                Log::warning('Payment not found in gateway.', [
                    'payment_id' => $payment->id,
                    'gateway_order_no' => $payment->gateway_order_no,
                ]);
                return $payment;
            }

            $gatewayOrder = $result['list'][0];
            
            // 支援兩種狀態格式：
            // 1. rtn_code (如 Webhook 格式): 1 = 成功, 其他 = 失敗
            // 2. trade_status (如列表查詢格式): 200 = 完成, 900 = 失敗, 其他 = 處理中
            $isSuccess = false;
            $tradeStatus = null;
            
            if (isset($gatewayOrder['rtn_code'])) {
                // 使用 rtn_code 判斷（與 Webhook 格式一致）
                $isSuccess = (int) $gatewayOrder['rtn_code'] === 1;
                $tradeStatus = $gatewayOrder['rtn_code'];
            } elseif (isset($gatewayOrder['trade_status'])) {
                // 使用 trade_status 判斷
                $tradeStatusValue = (int) $gatewayOrder['trade_status'];
                $isSuccess = $tradeStatusValue === 200;
                $tradeStatus = $tradeStatusValue;
            } else {
                Log::warning('Payment gateway response missing status field', [
                    'payment_id' => $payment->id,
                    'gateway_order' => $gatewayOrder,
                ]);
                // 如果沒有狀態欄位，保持原狀態
                return $payment;
            }

            // 根據狀態判斷結果更新本地狀態
            $newStatus = $isSuccess ? 'paid' : ($tradeStatus === 900 ? 'failed' : 'pending');

            if ($payment->status !== $newStatus) {
                $oldStatus = $payment->status;

                // 處理支付時間（支援多種格式）
                $paidAt = null;
                if ($isSuccess) {
                    if (isset($gatewayOrder['payment_date'])) {
                        try {
                            $paidAt = Carbon::createFromFormat('Y/m/d H:i:s', $gatewayOrder['payment_date']);
                        } catch (\Exception $e) {
                            Log::warning('Failed to parse payment_date', [
                                'payment_date' => $gatewayOrder['payment_date'] ?? null,
                                'error' => $e->getMessage(),
                            ]);
                            $paidAt = now();
                        }
                    } else {
                        $paidAt = now();
                    }
                }

                $payment->update([
                    'status' => $newStatus,
                    'paid_at' => $paidAt,
                    'metadata' => array_merge($payment->metadata ?? [], [
                        'gateway_sync' => $gatewayOrder,
                        'synced_at' => now()->toISOString(),
                        'sync_status_source' => isset($gatewayOrder['rtn_code']) ? 'rtn_code' : 'trade_status',
                    ]),
                ]);

                // 記錄狀態變更
                PaymentLog::createLog($payment, PaymentLog::ACTION_STATUS_CHANGE, [
                    'status' => PaymentLog::STATUS_SUCCESS,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'metadata' => [
                        'trade_status' => $tradeStatus,
                        'rtn_code' => $gatewayOrder['rtn_code'] ?? null,
                        'rtn_msg' => $gatewayOrder['rtn_msg'] ?? null,
                        'is_success' => $isSuccess,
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
                    'rtn_code' => $gatewayOrder['rtn_code'] ?? null,
                    'rtn_msg' => $gatewayOrder['rtn_msg'] ?? null,
                    'is_success' => $isSuccess,
                ],
            ]);

            return $payment->fresh();

        } catch (\Exception $e) {
            // 記錄詳細錯誤資訊
            $errorMessage = $e->getMessage();
            $is404Error = str_contains($errorMessage, '404') || str_contains($errorMessage, '端點不存在');
            
            Log::error('Failed to sync payment status.', [
                'payment_id' => $payment->id,
                'gateway_order_no' => $payment->gateway_order_no,
                'error' => $errorMessage,
                'is_404_error' => $is404Error,
            ]);
            
            // 記錄同步失敗日誌
            PaymentLog::createLog($payment, PaymentLog::ACTION_SYNC, [
                'status' => PaymentLog::STATUS_FAILED,
                'error_message' => $errorMessage,
                'metadata' => [
                    'error_type' => $is404Error ? 'api_endpoint_not_found' : 'sync_failed',
                ],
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

        $gatewayOrderNo = $payload['merchant_trade_no'];
        $simulateLockContention = filter_var(
            data_get($payload, 'simulate_lock'),
            FILTER_VALIDATE_BOOLEAN,
            FILTER_NULL_ON_FAILURE
        ) ?? false;

        $lockToken = $this->paymentCache->acquireProcessingLock($gatewayOrderNo, 30);

        if (!$lockToken || $simulateLockContention) {
            Log::info('Payment notification is already being processed.', [
                'gateway_order_no' => $gatewayOrderNo,
                'simulate_lock' => $simulateLockContention,
            ]);

            return $this->resolveExistingPayment($gatewayOrderNo);
        }

        try {
            // 查找支付記錄
            $payment = Payment::where('gateway_order_no', $gatewayOrderNo)->first();

            if (!$payment) {
                // 找不到資料，清理 pending 暫存避免卡住
                $this->paymentCache->clearPending($gatewayOrderNo);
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

            $processedPayment = $payment->fresh();

            // 成功後清除 pending 暫存並記錄結果，供後續冪等查詢
            $this->paymentCache->clearPending($gatewayOrderNo);
            $this->paymentCache->rememberProcessed($processedPayment, [
                'rtn_code' => $payload['rtn_code'],
            ]);

            return $processedPayment;
        } finally {
            $this->paymentCache->releaseProcessingLock($gatewayOrderNo, $lockToken);
        }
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

    /**
     * 當前通知正在處理時，回傳既有支付資料
     */
    private function resolveExistingPayment(string $gatewayOrderNo): Payment
    {
        $processed = $this->paymentCache->getProcessed($gatewayOrderNo);
        if ($processed && isset($processed['payment_id'])) {
            $payment = Payment::find($processed['payment_id']);
            if ($payment) {
                return $payment;
            }
        }

        $pending = $this->paymentCache->getPending($gatewayOrderNo);
        if ($pending && isset($pending['payment_id'])) {
            $payment = Payment::find($pending['payment_id']);
            if ($payment) {
                return $payment;
            }
        }

        $payment = Payment::where('gateway_order_no', $gatewayOrderNo)->first();
        if ($payment) {
            return $payment;
        }

        throw new \Exception('找不到對應的支付記錄');
    }
}

