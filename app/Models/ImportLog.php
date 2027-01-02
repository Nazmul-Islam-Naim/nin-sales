<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One uploaded import file and what became of it. Written only by ImportService. */
class ImportLog extends Model
{
    protected $fillable = ['import_type', 'file_name', 'total_rows', 'success_rows', 'failed_rows', 'error_file_path', 'file_path', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['total_rows' => 'integer', 'success_rows' => 'integer', 'failed_rows' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
