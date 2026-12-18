<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * (The table is made through SafeSchema, which static analysis cannot read, so the columns are named here.)
 *
 * @property int $id
 * @property int $product_id
 * @property string|null $path
 * @property string|null $source_url
 * @property string|null $thumbnail_path
 * @property string|null $medium_path
 * @property array<string, string>|null $alt_text
 * @property bool $is_featured
 * @property int $sort_order
 * @property-read Product|null $product
 */
class ProductImage extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id', 'path', 'source_url', 'thumbnail_path', 'medium_path',
        'alt_text', 'is_featured', 'sort_order',
    ];

    protected $casts = [
        'alt_text' => 'array',
        'is_featured' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Falls back to the original upload when ProcessProductImage hasn't
     * run yet (or GD isn't available) — the gallery must never show a
     * broken thumbnail, only temporarily serve full-size.
     */
    public function getThumbnailUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->thumbnail_path ?: $this->path);
    }

    public function getMediumUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->medium_path ?: $this->path);
    }

    public function getUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
