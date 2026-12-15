<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Written only by App\Domain\Printing\PrinterProfileService. */
class PrinterProfile extends Model
{
    public const FIELDS = ['mrp', 'vat_lines', 'previous_due', 'notes'];

    protected $fillable = ['name', 'paper', 'width_mm', 'font_size_pt', 'margin_mm', 'show_logo', 'footer_text', 'copies', 'visible_fields', 'is_default'];

    protected function casts(): array
    {
        return [
            'width_mm' => 'integer', 'font_size_pt' => 'decimal:1', 'margin_mm' => 'decimal:1', 'show_logo' => 'boolean',
            'copies' => 'integer', 'visible_fields' => 'array', 'is_default' => 'boolean',
        ];
    }

    public function shows(string $field): bool
    {
        return in_array($field, $this->visible_fields ?? [], true);
    }
}
