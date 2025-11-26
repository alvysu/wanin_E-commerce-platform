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
        'stock_qty',
        'safety_stock',
        'reserved_qty',
        'is_active',
        'is_default',
        'image_url',
        'metadata',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'stock_qty' => 'integer',
        'safety_stock' => 'integer',
        'reserved_qty' => 'integer',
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
     * Get the effective price (使用 SKU 價格或商品預設價格).
     */
    public function getEffectivePriceAttribute(): string
    {
        return $this->price ?? $this->product->price;
    }
}

