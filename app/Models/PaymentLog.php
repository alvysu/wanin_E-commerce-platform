<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'payment_id',
        'action',
        'status',
        'old_status',
        'new_status',
        'request_data',
        'response_data',
        'error_message',
        'error_trace',
        'metadata',
        'source',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'request_data' => 'array',
        'response_data' => 'array',
        'metadata' => 'array',
    ];

    /**
     * 操作類型常數
     */
    public const ACTION_CREATE = 'create';
    public const ACTION_API_REQUEST = 'api_request';
    public const ACTION_API_RESPONSE = 'api_response';
    public const ACTION_STATUS_CHANGE = 'status_change';
    public const ACTION_WEBHOOK = 'webhook';
    public const ACTION_SYNC = 'sync';
    public const ACTION_ERROR = 'error';
    public const ACTION_QUERY = 'query';

    /**
     * 狀態常數
     */
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_PENDING = 'pending';

    /**
     * 來源常數
     */
    public const SOURCE_SYSTEM = 'system';
    public const SOURCE_WEBHOOK = 'webhook';
    public const SOURCE_API = 'api';
    public const SOURCE_ADMIN = 'admin';

    /**
     * Get the payment that owns the log.
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * 建立日誌記錄的輔助方法
     * 
     * @param Payment $payment
     * @param string $action
     * @param array $data
     * @return self
     */
    public static function createLog(
        Payment $payment,
        string $action,
        array $data = []
    ): self {
        return self::create([
            'payment_id' => $payment->id,
            'action' => $action,
            'status' => $data['status'] ?? null,
            'old_status' => $data['old_status'] ?? null,
            'new_status' => $data['new_status'] ?? null,
            'request_data' => $data['request_data'] ?? null,
            'response_data' => $data['response_data'] ?? null,
            'error_message' => $data['error_message'] ?? null,
            'error_trace' => $data['error_trace'] ?? null,
            'metadata' => $data['metadata'] ?? null,
            'source' => $data['source'] ?? self::SOURCE_SYSTEM,
            'ip_address' => $data['ip_address'] ?? request()->ip(),
            'user_agent' => $data['user_agent'] ?? request()->userAgent(),
        ]);
    }
}

