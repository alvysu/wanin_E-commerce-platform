<?php

namespace App\Services;

use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

class PaymentRedisCacheService
{
    private const PENDING_KEY = 'payments:pending:%s';
    private const PROCESSED_KEY = 'payments:processed:%s';
    private const LOCK_KEY = 'payments:lock:%s';

    /**
     * 暫存 pending 的支付資訊
     */
    public function rememberPending(Payment $payment): void
    {
        if (empty($payment->gateway_order_no)) {
            return;
        }

        $payload = [
            'payment_id' => $payment->id,
            'order_id' => $payment->order_id,
            'gateway_order_no' => $payment->gateway_order_no,
            'status' => $payment->status,
            'amount' => (string) $payment->amount,
            'expired_at' => optional($payment->expired_at)->toIso8601String(),
            'cached_at' => Carbon::now()->toIso8601String(),
        ];

        $ttl = $this->calculatePendingTtl($payment);

        Redis::setex(
            $this->pendingKey($payment->gateway_order_no),
            $ttl,
            json_encode($payload, JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * 取得 pending 暫存
     */
    public function getPending(string $gatewayOrderNo): ?array
    {
        $cached = Redis::get($this->pendingKey($gatewayOrderNo));

        return $cached ? json_decode($cached, true) : null;
    }

    /**
     * 清除 pending 暫存
     */
    public function clearPending(string $gatewayOrderNo): void
    {
        Redis::del($this->pendingKey($gatewayOrderNo));
    }

    /**
     * 記錄已處理結果（短期）
     */
    public function rememberProcessed(Payment $payment, array $extra = []): void
    {
        if (empty($payment->gateway_order_no)) {
            return;
        }

        $payload = array_merge([
            'payment_id' => $payment->id,
            'status' => $payment->status,
            'paid_at' => optional($payment->paid_at)->toIso8601String(),
            'updated_at' => Carbon::now()->toIso8601String(),
        ], $extra);

        Redis::setex(
            $this->processedKey($payment->gateway_order_no),
            3600,
            json_encode($payload, JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * 取得已處理快取
     */
    public function getProcessed(string $gatewayOrderNo): ?array
    {
        $cached = Redis::get($this->processedKey($gatewayOrderNo));

        return $cached ? json_decode($cached, true) : null;
    }

    /**
     * 嘗試取得處理鎖
     */
    public function acquireProcessingLock(string $gatewayOrderNo, int $ttl = 30): ?string
    {
        $token = (string) Str::uuid();
        $connection = Redis::connection();

        $result = $connection->client()->set(
            $this->lockKey($gatewayOrderNo),
            $token,
            ['nx', 'ex' => $ttl]
        );

        return $result ? $token : null;
    }

    /**
     * 釋放處理鎖（僅限持有者）
     */
    public function releaseProcessingLock(string $gatewayOrderNo, string $token): void
    {
        $key = $this->lockKey($gatewayOrderNo);
        $lua = <<<'LUA'
if redis.call('get', KEYS[1]) == ARGV[1] then
    return redis.call('del', KEYS[1])
end
return 0
LUA;

        Redis::eval($lua, 1, $key, $token);
    }

    private function pendingKey(string $gatewayOrderNo): string
    {
        return sprintf(self::PENDING_KEY, $gatewayOrderNo);
    }

    private function processedKey(string $gatewayOrderNo): string
    {
        return sprintf(self::PROCESSED_KEY, $gatewayOrderNo);
    }

    private function lockKey(string $gatewayOrderNo): string
    {
        return sprintf(self::LOCK_KEY, $gatewayOrderNo);
    }

    private function calculatePendingTtl(Payment $payment): int
    {
        $expiresAt = $payment->expired_at ?? Carbon::now()->addMinutes(30);
        $ttl = Carbon::now()->diffInSeconds($expiresAt, false);

        if ($ttl <= 0) {
            $ttl = 1800; // fallback 30 分鐘
        }

        // +5 分鐘 buffer，避免剛好過期
        return $ttl + 300;
    }
}

