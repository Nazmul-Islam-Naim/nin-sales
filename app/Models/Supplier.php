<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'contact_person', 'phone', 'address', 'opening_due', 'opening_date', 'is_active'];

    /** Filled by SupplierService::search with SupplierBalance::for() output; never persisted. */
    public array $balance = [];

    protected function casts(): array
    {
        return ['opening_due' => 'decimal:2', 'opening_date' => 'date', 'is_active' => 'boolean'];
    }
}
