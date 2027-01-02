<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Retailer extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'shop_name', 'owner_name', 'phone', 'address', 'bin', 'area_id', 'credit_limit', 'opening_due', 'opening_date', 'is_active'];

    /** Filled by RetailerService::search with RetailerBalance::for() output; never persisted. */
    public array $balance = [];

    protected function casts(): array
    {
        return ['credit_limit' => 'decimal:2', 'opening_due' => 'decimal:2', 'opening_date' => 'date', 'is_active' => 'boolean'];
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class)->withTrashed();
    }
}
