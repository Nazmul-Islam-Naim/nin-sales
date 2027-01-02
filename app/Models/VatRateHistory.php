<?php

namespace App\Models;

use App\Models\Concerns\InsertOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Insert-only: a new rate is a new row with its own start date. */
class VatRateHistory extends Model
{
    use InsertOnly;

    public const UPDATED_AT = null;

    protected $fillable = ['vat_category_id', 'rate', 'effective_from', 'created_by'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:2', 'effective_from' => 'date:Y-m-d'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
