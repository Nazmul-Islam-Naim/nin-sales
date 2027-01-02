<?php

namespace App\Domain\Salary;

use App\Models\SalaryPayment;
use App\Models\Staff;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class SalaryQuery
{
    /**
     * remaining = monthly salary + bonus - (salary + deduction): a hint only, never enforced. It can be negative.
     *
     * @return array{monthly: string, salary: string, advance: string, bonus: string, deduction: string, remaining: string}
     */
    public function monthSummary(Staff $staff, string $month, User $by): array
    {
        Gate::forUser($by)->authorize('salary.view');

        return $this->summarise($staff, SalaryPayment::where('staff_id', $staff->id)->where('for_month', $month)->get());
    }

    /** @return Collection<string, array{entries: Collection<int, SalaryPayment>, summary: array<string, string>}> month => its entries, newest month first */
    public function history(Staff $staff, User $by): Collection
    {
        Gate::forUser($by)->authorize('salary.view');

        return SalaryPayment::with(['account', 'reverser:id,name'])->where('staff_id', $staff->id)
            ->orderByDesc('for_month')->orderByDesc('paid_on')->orderByDesc('id')->get()->groupBy('for_month')
            ->map(fn (Collection $entries) => ['entries' => $entries, 'summary' => $this->summarise($staff, $entries)]);
    }

    /**
     * One line per staff and month: everybody with an entry, and active staff who had joined by then. Months not begun yet only when they have entries.
     *
     * @return list<array{staff: Staff, month: string, summary: array<string, string>}> newest month first
     */
    public function byMonth(string $fromMonth, string $toMonth, User $by): array
    {
        Gate::forUser($by)->authorize('salary.view');
        $entries = SalaryPayment::whereBetween('for_month', [$fromMonth, $toMonth])->where('status', 'active')->get(['staff_id', 'for_month', 'type', 'amount', 'status'])->groupBy(['for_month', 'staff_id']);
        $staff = Staff::withTrashed()->orderBy('name')->orderBy('id')->get();
        $out = [];
        for ($m = Carbon::parse("$toMonth-01"); $m->format('Y-m') >= $fromMonth; $m->subMonth()) {
            $month = $m->format('Y-m');
            foreach ($staff as $s) {
                $own = $entries->get($month)?->get($s->id);
                $expected = $s->is_active && ! $s->trashed() && $month <= today()->format('Y-m') && (! $s->joined_on || $s->joined_on->format('Y-m') <= $month);
                if ($own || $expected) {
                    $out[] = ['staff' => $s, 'month' => $month, 'summary' => $this->summarise($s, $own ?? collect())];
                }
            }
        }

        return $out;
    }

    /** Salary cost by payment date: salary + bonus + advance, never deduction. The caller must check who may see it. */
    public function costTotal(string $from, string $to): string
    {
        return bcadd((string) SalaryPayment::where('status', 'active')->where('type', '!=', 'deduction')
            ->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->sum('amount'), '0', 2);
    }

    /** @param Collection<int, SalaryPayment> $entries */
    private function summarise(Staff $staff, Collection $entries): array
    {
        $sum = array_fill_keys(SalaryService::TYPES, '0.00');
        foreach ($entries->where('status', 'active') as $e) {
            $sum[$e->type] = bcadd($sum[$e->type], (string) $e->amount, 2);
        }
        $monthly = (string) $staff->monthly_salary;

        return ['monthly' => $monthly] + $sum + ['remaining' => bcsub(bcadd($monthly, $sum['bonus'], 2), bcadd($sum['salary'], $sum['deduction'], 2), 2)];
    }
}
