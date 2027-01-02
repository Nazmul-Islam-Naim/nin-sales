<?php

namespace App\Domain\Vat;

use App\Models\User;
use App\Models\VatCategory;
use App\Models\VatRateHistory;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** VAT categories and their dated rates. Nothing here deletes: a category is switched off, a new rate is a new row. */
class VatCategoryService
{
    public const MAX_PAST_DAYS = 30;

    public function __construct(private AuditService $audit, private VatService $vat) {}

    /** @return Collection<int, VatCategory> with rates (newest first) and a `current_rate` attribute (null = exempt or none yet) */
    public function list(User $by): Collection
    {
        Gate::forUser($by)->authorize('settings.vat');

        return VatCategory::with('rates.creator:id,name')->orderBy('id')->get()
            ->each(fn (VatCategory $c) => $c->setAttribute('current_rate', $this->vat->rateFor($c, now())));
    }

    /** Names for the product form and the import: active ones, plus the one already chosen. */
    public function options(?int $alsoId = null): Collection
    {
        return VatCategory::where('is_active', true)->when($alsoId, fn ($q) => $q->orWhere('id', $alsoId))->orderBy('id')->get(['id', 'name']);
    }

    public function create(string $name, bool $exempt, User $by): VatCategory
    {
        Gate::forUser($by)->authorize('settings.vat');
        $name = trim($name);
        $error = match (true) {
            $name === '' || mb_strlen($name) > 60 => 'name_required',
            VatCategory::where('name', $name)->exists() => 'name_taken',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['name' => __("vat.errors.$error")]);
        }

        return DB::transaction(function () use ($name, $exempt) {
            $category = VatCategory::create(['name' => $name, 'is_exempt' => $exempt, 'is_active' => true]);
            $this->audit->record(AuditAction::VAT_SETTINGS_CHANGED, $category, [], ['category' => $name, 'is_exempt' => $exempt]);

            return $category;
        });
    }

    public function setActive(VatCategory $category, bool $active, User $by): void
    {
        Gate::forUser($by)->authorize('settings.vat');
        if ($category->is_active === $active) {
            return;
        }
        DB::transaction(function () use ($category, $active) {
            $category->update(['is_active' => $active]);
            $this->audit->record(AuditAction::VAT_SETTINGS_CHANGED, $category, ['is_active' => ! $active], ['is_active' => $active, 'category' => $category->name]);
        });
    }

    public function addRate(VatCategory $category, string $rate, string $from, User $by): VatRateHistory
    {
        Gate::forUser($by)->authorize('settings.vat');
        $err = [];
        if ($category->is_exempt) {
            $err['rate'] = __('vat.errors.exempt_rate');
        } elseif (! preg_match('/^\d{1,3}(\.\d{1,2})?$/', $rate) || bccomp($rate, '100', 2) > 0) {
            $err['rate'] = __('vat.errors.rate_invalid');
        }
        if (! Carbon::canBeCreatedFromFormat($from, 'Y-m-d')) {
            $err['effective_from'] = __('vat.errors.date_invalid');
        } elseif ($from < now()->subDays(self::MAX_PAST_DAYS)->toDateString()) {
            $err['effective_from'] = __('vat.errors.date_too_old');
        } elseif ($category->rates()->whereDate('effective_from', $from)->exists()) {
            $err['effective_from'] = __('vat.errors.date_taken');
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        try {
            return DB::transaction(function () use ($category, $rate, $from, $by) {
                $old = $this->vat->rateFor($category->load('rates'), Carbon::parse($from));
                $row = VatRateHistory::create(['vat_category_id' => $category->id, 'rate' => bcadd($rate, '0', 2), 'effective_from' => $from, 'created_by' => $by->id]);
                $this->audit->record(AuditAction::VAT_RATE_CHANGED, $category, ['rate' => $old], ['rate' => (string) $row->rate, 'effective_from' => $from, 'category' => $category->name]);
                $category->unsetRelation('rates');

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['effective_from' => __('vat.errors.date_taken')]);
        }
    }
}
