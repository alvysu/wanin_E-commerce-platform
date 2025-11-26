<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_sku_id',
        'product_name',
        'unit_price',
        'qty',
        'line_total',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    /**
     * 使用 BC Math 計算行總計
     */
    public function calculateLineTotal(): string
    {
        return bcmul($this->unit_price, $this->qty, 2);
    }

    /**
     * 在儲存前自動計算行總計
     */
    protected static function boot()
    {
        parent::boot();
        
        static::saving(function ($orderItem) {
            if (empty($orderItem->line_total)) {
                $orderItem->line_total = $orderItem->calculateLineTotal();
            }
        });
    }

    /**
     * Get the order that owns the order item.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Get the product that owns the order item.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the product SKU for the order item.
     */
    public function productSku(): BelongsTo
    {
        return $this->belongsTo(ProductSku::class, 'product_sku_id');
    }
}
