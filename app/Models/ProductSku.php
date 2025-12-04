<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductSku extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'product_id',
        'sku_code',
        'barcode',
        'price',
        'cost_price',
        'promotional_price',
        'promotion_start_at',
        'promotion_end_at',
        'stock_qty',
        'safety_stock',
        'reserved_qty',
        'last_stock_warning_at',
        'is_active',
        'is_default',
        'image_url',
        'metadata',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'promotional_price' => 'decimal:2',
        'promotion_start_at' => 'datetime',
        'promotion_end_at' => 'datetime',
        'stock_qty' => 'integer',
        'safety_stock' => 'integer',
        'reserved_qty' => 'integer',
        'last_stock_warning_at' => 'datetime',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'metadata' => 'array',
    ];

    /**
     * Get the product that owns the SKU.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the option values for the SKU.
     */
    public function optionValues(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductOptionValue::class,
            'product_sku_option_values',
            'product_sku_id',
            'product_option_value_id'
        );
    }

    /**
     * Check if there's enough stock for the given quantity.
     */
    public function hasEnoughStock(int $quantity): bool
    {
        return $this->available_stock >= $quantity;
    }

    /**
     * Check if stock is below safety level.
     */
    public function isBelowSafetyStock(): bool
    {
        return $this->stock_qty <= $this->safety_stock;
    }

    /**
     * 取得可用庫存（庫存量 - 安全存量 - 預留數量，且不為負）
     */
    public function getAvailableStockAttribute(): int
    {
        $available = (int) $this->stock_qty - (int) $this->safety_stock - (int) $this->reserved_qty;
        return $available > 0 ? $available : 0;
    }

    /**
     * Decrease stock quantity.
     */
    public function decreaseStock(int $quantity): bool
    {
        $this->stock_qty = max(0, $this->stock_qty - $quantity);
        return $this->save();
    }

    /**
     * Increase stock quantity.
     */
    public function increaseStock(int $quantity): bool
    {
        $this->stock_qty += $quantity;
        return $this->save();
    }

    /**
     * Reserve stock quantity (預留庫存).
     */
    public function reserveStock(int $quantity): bool
    {
        if ($this->available_stock < $quantity) {
            return false;
        }
        $this->reserved_qty += $quantity;
        return $this->save();
    }

    /**
     * Release reserved stock quantity (釋放預留庫存).
     */
    public function releaseReservedStock(int $quantity): bool
    {
        $this->reserved_qty = max(0, $this->reserved_qty - $quantity);
        return $this->save();
    }

    /**
     * Get the effective price (使用促銷價格、SKU 價格或商品預設價格).
     */
    public function getEffectivePriceAttribute(): string
    {
        // 如果促銷有效，使用促銷價格
        if ($this->isPromotionActive()) {
            return $this->promotional_price;
        }
        
        // 否則使用 SKU 價格或商品預設價格
        return $this->price ?? $this->product->price;
    }

    /**
     * 檢查促銷是否有效（在促銷時間範圍內且有促銷價格）
     */
    public function isPromotionActive(): bool
    {
        if (!$this->promotional_price) {
            return false;
        }

        $now = now();
        
        // 檢查是否在促銷時間範圍內
        if ($this->promotion_start_at && $now->lt($this->promotion_start_at)) {
            return false;
        }
        
        if ($this->promotion_end_at && $now->gt($this->promotion_end_at)) {
            return false;
        }

        return true;
    }

    /**
     * 檢查是否需要庫存預警
     * 
     * @param int|null $warningIntervalHours 預警間隔時間（小時），預設 24 小時內不重複預警
     * @return bool
     */
    public function needsStockWarning(?int $warningIntervalHours = 24): bool
    {
        // 如果庫存高於安全庫存，不需要預警
        if (!$this->isBelowSafetyStock()) {
            return false;
        }

        // 如果沒有設置預警間隔，直接返回需要預警
        if ($warningIntervalHours === null) {
            return true;
        }

        // 檢查是否在預警間隔時間內已經發送過預警
        if ($this->last_stock_warning_at) {
            $hoursSinceLastWarning = now()->diffInHours($this->last_stock_warning_at);
            if ($hoursSinceLastWarning < $warningIntervalHours) {
                return false; // 在間隔時間內，不需要重複預警
            }
        }

        return true;
    }

    /**
     * 標記已發送庫存預警
     */
    public function markStockWarningSent(): bool
    {
        $this->last_stock_warning_at = now();
        return $this->save();
    }
}

