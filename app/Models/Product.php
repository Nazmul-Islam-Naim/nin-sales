<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use SoftDeletes;

    /** Every column except avg_cost; written only by the purchase flow (REQ-011), never mass-assigned. */
    public const PUBLIC_COLUMNS = [
        'id', 'sku', 'name_bn', 'name_en', 'category_id', 'brand_id', 'vat_category_id', 'min_stock', 'track_expiry',
        'show_on_website', 'image_path', 'description', 'is_active', 'created_at', 'updated_at', 'deleted_at',
    ];

    protected $fillable = [
        'sku', 'name_bn', 'name_en', 'category_id', 'brand_id', 'vat_category_id', 'min_stock', 'track_expiry',
        'show_on_website', 'description', 'is_active',
    ];

    protected $hidden = ['avg_cost'];

    protected function casts(): array
    {
        return ['track_expiry' => 'boolean', 'show_on_website' => 'boolean', 'is_active' => 'boolean', 'min_stock' => 'decimal:3'];
    }

    /** Select list for queries: avg_cost is left out unless the user holds product.view_cost. Safe with joins. */
    public function scopeSelectFor(Builder $q, User $user): Builder
    {
        if (Gate::forUser($user)->allows('product.view_cost')) {
            return $q->select('products.*');
        }

        return $q->select(array_map(fn ($c) => "products.$c", self::PUBLIC_COLUMNS));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class)->withTrashed();
    }

    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderByDesc('is_base')->orderBy('qty_in_base');
    }

    public function baseUnit(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->where('is_base', true);
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public function thumbUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url(preg_replace('/(\.\w+)$/', '_t$1', $this->image_path)) : null;
    }
}
