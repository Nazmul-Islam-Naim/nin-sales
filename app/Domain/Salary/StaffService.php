<?php

namespace App\Domain\Salary;

use App\Models\Staff;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class StaffService
{
    public function __construct(private AuditService $audit) {}

    public function create(StaffData $d, User $by): Staff
    {
        Gate::forUser($by)->authorize('salary.manage');

        return Staff::create($this->validated($d));
    }

    /** A new monthly salary never rewrites past entries. */
    public function update(Staff $staff, StaffData $d, User $by): Staff
    {
        Gate::forUser($by)->authorize('salary.manage');
        $values = $this->validated($d, $staff->id);

        return DB::transaction(function () use ($staff, $values) {
            $fresh = Staff::lockForUpdate()->findOrFail($staff->id);
            $old = (string) $fresh->monthly_salary;
            $fresh->update($values);
            if (bccomp($old, $values['monthly_salary'], 2) !== 0) {
                $this->audit->record(AuditAction::SALARY_CHANGED, $fresh, ['monthly_salary' => $old], ['monthly_salary' => $values['monthly_salary']]);
            }

            return $fresh;
        });
    }

    public function delete(Staff $staff, User $by): void
    {
        Gate::forUser($by)->authorize('salary.manage');
        DB::transaction(function () use ($staff) {
            $fresh = Staff::lockForUpdate()->findOrFail($staff->id);
            if ($fresh->payments()->exists()) {
                throw new SalaryRuleException('salary.errors.has_entries');
            }
            $fresh->update(['user_id' => null]); // frees the login for another staff record
            $fresh->delete();
        });
    }

    /** filters: q (name, phone or designation), status (active|inactive). */
    public function search(array $filters, User $by, int $perPage = 25): LengthAwarePaginator
    {
        Gate::forUser($by)->authorize('salary.view');
        $q = trim((string) ($filters['q'] ?? ''));

        return Staff::when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%")->orWhere('designation', 'like', "%$q%")))
            ->when(in_array($filters['status'] ?? '', ['active', 'inactive'], true), fn ($w) => $w->where('is_active', $filters['status'] === 'active'))
            ->orderByDesc('is_active')->orderBy('name')->orderBy('id')->paginate($perPage);
    }

    /** @return Collection<int, string> id => name of active staff, for the entry form; no salary figures */
    public function picker(): Collection
    {
        return Staff::where('is_active', true)->orderBy('name')->pluck('name', 'id');
    }

    /** @return Collection<int, string> id => name of logins not linked to another staff record */
    public function linkableUsers(?int $staffId = null): Collection
    {
        return User::where('is_active', true)->whereNotIn('id', Staff::whereNotNull('user_id')->when($staffId, fn ($q) => $q->whereKeyNot($staffId))->select('user_id'))->orderBy('name')->pluck('name', 'id');
    }

    /** @return array<string, mixed> */
    private function validated(StaffData $d, ?int $ignoreId = null): array
    {
        $text = fn (?string $v) => ($v = trim((string) $v)) === '' ? null : $v;
        $values = [
            'name' => trim($d->name), 'phone' => $text($d->phone), 'designation' => $text($d->designation), 'monthly_salary' => trim($d->monthlySalary),
            'joined_on' => $text($d->joinedOn), 'user_id' => $d->userId, 'is_active' => $d->isActive,
        ];
        $err = [];
        if ($values['name'] === '') {
            $err['name'] = __('salary.errors.name_required');
        }
        foreach (['name' => 100, 'phone' => 20, 'designation' => 60] as $field => $max) {
            if (mb_strlen((string) $values[$field]) > $max) {
                $err[$field] = __('salary.errors.too_long', ['max' => Numeric::format($max)]);
            }
        }
        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $values['monthly_salary']) || bccomp($values['monthly_salary'], '0', 2) <= 0) {
            $err['monthlySalary'] = __('salary.errors.amount_invalid');
        }
        if ($values['joined_on'] !== null && Validator::make(['d' => $values['joined_on']], ['d' => 'date_format:Y-m-d'])->fails()) {
            $err['joinedOn'] = __('salary.errors.date_invalid');
        }
        if ($d->userId !== null && ! User::whereKey($d->userId)->exists()) {
            $err['userId'] = __('salary.errors.user_invalid');
        } elseif ($d->userId !== null && Staff::where('user_id', $d->userId)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $err['userId'] = __('salary.errors.user_taken');
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return ['monthly_salary' => bcadd($values['monthly_salary'], '0', 2)] + $values;
    }
}
