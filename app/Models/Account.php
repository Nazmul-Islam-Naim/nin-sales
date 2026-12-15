<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Account extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'type', 'bank_name', 'account_no', 'opening_balance', 'opening_date', 'is_active'];

    /** Filled by AccountService::list with AccountBalance::for() output; never persisted. */
    public array $balance = [];

    protected function casts(): array
    {
        return ['opening_balance' => 'decimal:2', 'opening_date' => 'date', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }
}
