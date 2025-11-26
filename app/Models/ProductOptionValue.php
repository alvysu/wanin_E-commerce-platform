<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductOptionValue extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'product_option_id',
        'value',
        'display_value',
        'color_code',
        'image_url',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Get the product option that owns the option value.
     */
    public function productOption(): BelongsTo
    {
        return $this->belongsTo(ProductOption::class);
    }

    /**
     * Get the SKUs that have this option value.
     */
    public function skus(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductSku::class,
            'product_sku_option_values',
            'product_option_value_id',
            'product_sku_id'
        );
    }
}

