<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// spec: 029-public-catalog-website
class WebsiteRequest extends Model
{
    public const TYPES = ['order', 'quotation'];

    protected $fillable = ['reference', 'type', 'name', 'phone', 'shop_name', 'address', 'note', 'submit_token', 'ip'];

    public function items(): HasMany
    {
        return $this->hasMany(WebsiteRequestItem::class);
    }
}
