<?php

namespace App\Domain\Printing;

use App\Models\PrinterProfile;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Exactly one default profile at all times. Reads need no permission (any printing user); writes need settings.printer. */
class PrinterProfileService
{
    public function __construct(private AuditService $audit) {}

    /** @return Collection<int, PrinterProfile> default first, then by name */
    public function all(): Collection
    {
        return PrinterProfile::orderByDesc('is_default')->orderBy('name')->get();
    }

    public function find(int $id): PrinterProfile
    {
        return PrinterProfile::findOrFail($id);
    }

    public function default(): PrinterProfile
    {
        return PrinterProfile::where('is_default', true)->first()
            ?? PrinterProfile::orderBy('id')->first()
            ?? PrinterProfile::create(['name' => 'Counter 80mm', 'paper' => 'mm80', 'is_default' => true, 'visible_fields' => ['previous_due', 'notes']]);
    }

    public function create(array $d, User $by): PrinterProfile
    {
        Gate::forUser($by)->authorize('settings.printer');
        $v = $this->validated($d + ['paper' => 'mm80', 'font_size_pt' => 10, 'margin_mm' => 2, 'show_logo' => true, 'copies' => 1, 'visible_fields' => [], 'is_default' => false], null);

        return DB::transaction(function () use ($v, $by) {
            $v['is_default'] = $v['is_default'] || ! PrinterProfile::lockForUpdate()->exists();
            $v['is_default'] && PrinterProfile::where('is_default', true)->update(['is_default' => false]);
            $p = PrinterProfile::create($v);
            $this->audit->record(AuditAction::PRINTER_PROFILE_SAVED, $p, [], $this->snapshot($p));

            return $p;
        });
    }

    public function update(PrinterProfile $p, array $d, User $by): PrinterProfile
    {
        Gate::forUser($by)->authorize('settings.printer');

        return DB::transaction(function () use ($p, $d, $by) {
            $fresh = PrinterProfile::lockForUpdate()->find($p->id) ?? throw (new ModelNotFoundException)->setModel(PrinterProfile::class, [$p->id]);
            $v = $this->validated($d + $fresh->only(array_keys($this->snapshot($fresh))), $fresh);
            if ($fresh->is_default && ! $v['is_default']) {
                throw ValidationException::withMessages(['is_default' => __('printing.errors.last_default')]);
            }
            $before = $this->snapshot($fresh);
            $v['is_default'] && PrinterProfile::where('is_default', true)->where('id', '!=', $fresh->id)->update(['is_default' => false]);
            $fresh->update($v);
            $this->audit->record(AuditAction::PRINTER_PROFILE_SAVED, $fresh, $before, $this->snapshot($fresh));
            $p->setRawAttributes($fresh->getAttributes(), true);

            return $p;
        });
    }

    public function delete(PrinterProfile $p, User $by): void
    {
        Gate::forUser($by)->authorize('settings.printer');
        DB::transaction(function () use ($p) {
            $fresh = PrinterProfile::lockForUpdate()->find($p->id) ?? throw (new ModelNotFoundException)->setModel(PrinterProfile::class, [$p->id]);
            if (PrinterProfile::count() <= 1) {
                throw ValidationException::withMessages(['profile' => __('printing.errors.last_profile')]);
            }
            if ($fresh->is_default) {
                throw ValidationException::withMessages(['profile' => __('printing.errors.delete_default')]);
            }
            $before = $this->snapshot($fresh);
            $fresh->delete();
            $this->audit->record(AuditAction::PRINTER_PROFILE_DELETED, $fresh, $before, []);
        });
    }

    public function makeDefault(PrinterProfile $p, User $by): PrinterProfile
    {
        Gate::forUser($by)->authorize('settings.printer');

        return DB::transaction(function () use ($p, $by) {
            $fresh = PrinterProfile::lockForUpdate()->find($p->id) ?? throw (new ModelNotFoundException)->setModel(PrinterProfile::class, [$p->id]);
            if (! $fresh->is_default) {
                $before = $this->snapshot($fresh);
                PrinterProfile::where('is_default', true)->update(['is_default' => false]);
                $fresh->update(['is_default' => true]);
                $this->audit->record(AuditAction::PRINTER_PROFILE_SAVED, $fresh, $before, $this->snapshot($fresh));
            }
            $p->setRawAttributes($fresh->getAttributes(), true);

            return $p;
        });
    }

    private function snapshot(PrinterProfile $p): array
    {
        return [
            'name' => $p->name, 'paper' => $p->paper, 'width_mm' => $p->width_mm, 'font_size_pt' => (string) $p->font_size_pt,
            'margin_mm' => (string) $p->margin_mm, 'show_logo' => $p->show_logo, 'footer_text' => $p->footer_text, 'copies' => $p->copies,
            'visible_fields' => $p->visible_fields ?? [], 'is_default' => $p->is_default,
        ];
    }

    /** @return array<string, mixed> clean attributes ready for the model; throws one ValidationException with every broken field */
    private function validated(array $d, ?PrinterProfile $current): array
    {
        $err = [];
        $name = trim((string) ($d['name'] ?? ''));
        if ($name === '') {
            $err['name'] = __('printing.errors.name_required');
        } elseif (mb_strlen($name) > 60) {
            $err['name'] = __('printing.errors.name_required');
        } elseif (PrinterProfile::where('name', $name)->when($current, fn ($q) => $q->where('id', '!=', $current->id))->exists()) {
            $err['name'] = __('printing.errors.name_taken');
        }

        $paper = (string) ($d['paper'] ?? '');
        if (! in_array($paper, ['mm58', 'mm80', 'a4', 'custom'], true)) {
            $err['paper'] = __('printing.errors.paper_invalid');
        }

        $width = $d['width_mm'] ?? null;
        $width = ($width === '' || $width === null) ? null : $width;
        if ($paper === 'custom') {
            if ($width === null) {
                $err['width_mm'] = __('printing.errors.width_required');
            } elseif (! $this->between($width, 40, 300, true)) {
                $err['width_mm'] = __('printing.errors.width_range');
            }
        } else {
            $width = null;
        }

        $font = $d['font_size_pt'] ?? null;
        $this->between($font, 6, 16) || $err['font_size_pt'] = __('printing.errors.font_range');
        $margin = $d['margin_mm'] ?? null;
        $this->between($margin, 0, 20) || $err['margin_mm'] = __('printing.errors.margin_range');
        $copies = $d['copies'] ?? null;
        $this->between($copies, 1, 5, true) || $err['copies'] = __('printing.errors.copies_range');

        $footer = ($f = trim((string) ($d['footer_text'] ?? ''))) === '' ? null : $f;
        if ($footer !== null && mb_strlen($footer) > 255) {
            $err['footer_text'] = __('printing.errors.footer_too_long');
        }

        $fields = $d['visible_fields'] ?? [];
        if (! is_array($fields) || array_diff($fields, PrinterProfile::FIELDS)) {
            $err['visible_fields'] = __('printing.errors.fields_invalid');
            $fields = [];
        }

        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return [
            'name' => $name, 'paper' => $paper, 'width_mm' => $width === null ? null : (int) $width,
            'font_size_pt' => bcadd((string) $font, '0', 1), 'margin_mm' => bcadd((string) $margin, '0', 1),
            'show_logo' => (bool) $d['show_logo'], 'footer_text' => $footer, 'copies' => (int) $copies,
            'visible_fields' => array_values(array_unique($fields)), 'is_default' => (bool) ($d['is_default'] ?? false),
        ];
    }

    private function between(mixed $v, int $min, int $max, bool $integer = false): bool
    {
        if ($integer && is_float($v) && floor($v) != $v) {
            return false;
        }
        if (! is_int($v) && ! is_float($v) && ! (is_string($v) && preg_match($integer ? '/^\d{1,4}$/' : '/^\d{1,3}(\.\d{1,2})?$/', trim($v)))) {
            return false;
        }

        $n = (float) $v;

        return $n >= $min && $n <= $max;
    }
}
