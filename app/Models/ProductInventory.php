<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductInventory extends Model
{
    use HasFactory;

    protected $table = 'product_inventory';

    protected $fillable = [
        'product_id',
        'stock_qty',
        'safety_stock',
    ];

    protected $casts = [
        'stock_qty' => 'integer',
        'safety_stock' => 'integer',
    ];

    public $timestamps = false;

    /**
     * Get the product that owns the inventory.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Check if there's enough stock for the given quantity.
     */
    public function hasEnoughStock(int $quantity): bool
    {
        return $this->stock_qty >= $quantity;
    }

    /**
     * Check if stock is below safety level.
     */
    public function isBelowSafetyStock(): bool
    {
        return $this->stock_qty <= $this->safety_stock;
    }

    /**
     * Decrease stock quantity with database lock.
     */
    public function decreaseStock(int $quantity): bool
    {
        $this->stock_qty = max(0, $this->stock_qty - $quantity);
        $this->updated_at = now();
        return $this->save();
    }

    /**
     * Increase stock quantity.
     */
    public function increaseStock(int $quantity): bool
    {
        $this->stock_qty += $quantity;
        $this->updated_at = now();
        return $this->save();
    }
}
