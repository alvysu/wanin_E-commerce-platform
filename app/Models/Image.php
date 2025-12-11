<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Image extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'imageable_type',
        'imageable_id',
        'original_path',
        'compressed_path',
        'thumbnail_path',
        'width',
        'height',
        'file_size',
        'mime_type',
        'sort_order',
        'alt_text',
        'is_primary',
        'processing_status',
    ];

    protected $casts = [
        'width' => 'integer',
        'height' => 'integer',
        'file_size' => 'integer',
        'sort_order' => 'integer',
        'is_primary' => 'boolean',
    ];

    /**
     * Get the parent imageable model (Product, Category, etc.).
     */
    public function imageable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the URL for the original image.
     */
    public function getOriginalUrlAttribute(): string
    {
        return asset('storage/' . $this->original_path);
    }

    /**
     * Get the URL for the compressed image.
     */
    public function getCompressedUrlAttribute(): ?string
    {
        return $this->compressed_path ? asset('storage/' . $this->compressed_path) : null;
    }

    /**
     * Get the URL for the thumbnail image.
     */
    public function getThumbnailUrlAttribute(): ?string
    {
        return $this->thumbnail_path ? asset('storage/' . $this->thumbnail_path) : null;
    }

    /**
     * Get the attributes that should be indexed by Scout (optional).
     * Uncomment the Searchable trait in the use statement if using Laravel Scout.
     */
    // public function toSearchableArray(): array
    // {
    //     return [
    //         'id' => $this->id,
    //         'imageable_type' => $this->imageable_type,
    //         'imageable_id' => $this->imageable_id,
    //         'alt_text' => $this->alt_text,
    //         'mime_type' => $this->mime_type,
    //         'is_primary' => $this->is_primary,
    //         'sort_order' => $this->sort_order,
    //         'processing_status' => $this->processing_status,
    //     ];
    // }
}

