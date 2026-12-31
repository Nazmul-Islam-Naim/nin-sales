<?php

namespace App\Domain\Expenses;

use App\Models\ExpenseCategory;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ExpenseCategoryService
{
    public function __construct(private AuditService $audit) {}

    public function all(): Collection
    {
        return ExpenseCategory::withCount('expenses')->orderBy('id')->get();
    }

    /** What the expense form offers. */
    public function active(): Collection
    {
        return ExpenseCategory::where('is_active', true)->orderBy('id')->get();
    }

    /** @param array{name_en?: string, name_bn?: ?string} $data */
    public function create(array $data, User $by): ExpenseCategory
    {
        $this->authorize($by);
        $d = $this->validated($data);

        return DB::transaction(function () use ($d) {
            $c = ExpenseCategory::create($d + ['is_active' => true]);
            $this->audit->record(AuditAction::EXPENSE_CATEGORY_SAVED, $c, [], $d);

            return $c;
        });
    }

    /** Rename only; system categories may be renamed. */
    public function update(ExpenseCategory $c, array $data, User $by): ExpenseCategory
    {
        $this->authorize($by);
        $before = $c->only(['name_en', 'name_bn']);

        return $this->save($c, $before, $this->validated($data + $before, $c->id));
    }

    public function deactivate(ExpenseCategory $c, User $by): void
    {
        $this->authorize($by);
        if ($c->is_system) {
            throw new ExpenseRuleException('expenses.errors.system_category');
        }
        $this->save($c, ['is_active' => $c->is_active], ['is_active' => false]);
    }

    public function reactivate(ExpenseCategory $c, User $by): void
    {
        $this->authorize($by);
        $this->save($c, ['is_active' => $c->is_active], ['is_active' => true]);
    }

    public function delete(ExpenseCategory $c, User $by): void
    {
        $this->authorize($by);
        if ($c->is_system) {
            throw new ExpenseRuleException('expenses.errors.system_category');
        }
        if ($c->expenses()->exists()) {
            throw new ExpenseRuleException('expenses.errors.category_has_expenses');
        }
        DB::transaction(function () use ($c) {
            $c->delete();
            $this->audit->record(AuditAction::EXPENSE_CATEGORY_DELETED, $c, $c->only(['name_en', 'name_bn']));
        });
    }

    private function save(ExpenseCategory $c, array $before, array $after): ExpenseCategory
    {
        if ($before === $after) {
            return $c;
        }

        return DB::transaction(function () use ($c, $before, $after) {
            $c->update($after);
            $this->audit->record(AuditAction::EXPENSE_CATEGORY_SAVED, $c, $before, $after);

            return $c;
        });
    }

    private function authorize(User $by): void
    {
        Gate::forUser($by)->authorize('expense.manage');
    }

    /** @return array{name_en: string, name_bn: ?string} */
    private function validated(array $data, ?int $ignoreId = null): array
    {
        $en = trim((string) ($data['name_en'] ?? ''));
        $bn = trim((string) ($data['name_bn'] ?? ''));
        $err = [];
        foreach (['name_en' => $en, 'name_bn' => $bn] as $field => $value) {
            if (mb_strlen($value) > 80) {
                $err[$field] = __('expenses.errors.name_too_long');
            }
        }
        if ($en === '') {
            $err['name_en'] = __('expenses.errors.name_required');
        } elseif (ExpenseCategory::whereRaw('lower(name_en) = ?', [mb_strtolower($en)])->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $err['name_en'] = __('expenses.errors.name_taken', ['name' => $en]);
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return ['name_en' => $en, 'name_bn' => $bn === '' ? null : $bn];
    }
}
