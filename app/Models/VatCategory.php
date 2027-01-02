<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Written only by VatCategoryService. Deactivated, never deleted once a product uses it. */
class VatCategory extends Model
{
    protected $fillable = ['name', 'is_exempt', 'is_active'];

    protected function casts(): array
    {
        return ['is_exempt' => 'boolean', 'is_active' => 'boolean'];
    }

    public function rates(): HasMany
    {
        return $this->hasMany(VatRateHistory::class)->orderByDesc('effective_from');
    }
}
