<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Written only by StaffService. Show monthly_salary only to users with salary.view. */
class Staff extends Model
{
    use SoftDeletes;

    protected $table = 'staff';

    protected $fillable = ['user_id', 'name', 'phone', 'designation', 'monthly_salary', 'joined_on', 'is_active'];

    protected function casts(): array
    {
        return ['monthly_salary' => 'decimal:2', 'joined_on' => 'date', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalaryPayment::class);
    }
}
