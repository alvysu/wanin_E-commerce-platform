<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Refund extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'payment_id',
        'order_id',
        'amount',
        'status',
        'reason',
        'bank_name',
        'bank_code',
        'account_number',
        'account_name',
        'branch_name',
        'refund_transaction_id',
        'gateway_refund_id',
        'callback_data',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'retry_count',
        'max_retries',
        'last_retry_at',
        'completed_at',
        'failed_at',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'callback_data' => 'array',
        'metadata' => 'array',
        'approved_at' => 'datetime',
        'last_retry_at' => 'datetime',
        'completed_at' => 'datetime',
        'failed_at' => 'datetime',
        'retry_count' => 'integer',
        'max_retries' => 'integer',
    ];

    /**
     * Get the payment that owns the refund.
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Get the order that owns the refund.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Get the user who approved the refund.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

