<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'delta',
        'type',
        'ref_type',
        'ref_id',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    /**
     * Indicate if the model should be timestamped.
     */
    public function usesTimestamps(): bool
    {
        return false;
    }

    /**
     * Get the product that owns the stock movement.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
