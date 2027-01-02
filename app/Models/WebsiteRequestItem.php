<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// spec: 029-public-catalog-website
class WebsiteRequestItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'product_unit_id', 'product_name', 'unit_name', 'qty', 'mrp'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'mrp' => 'decimal:2'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(WebsiteRequest::class, 'website_request_id');
    }
}
