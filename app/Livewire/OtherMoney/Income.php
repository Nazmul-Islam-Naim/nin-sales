<?php

namespace App\Livewire\OtherMoney;

use App\Domain\OtherMoney\IncomeData;
use App\Domain\OtherMoney\IncomeQuery;
use App\Domain\OtherMoney\OtherIncomeService;
use App\Models\OtherIncome;

class Income extends EntryPage
{
    protected function kind(): string
    {
        return 'income';
    }

    protected function store(): string
    {
        $row = app(OtherIncomeService::class)->create(
            new IncomeData($this->title, (int) $this->accountId, $this->num($this->amount), $this->date, $this->note, $this->token), auth()->user(),
        );

        return __('other_money.toast.created', ['no' => $row->income_no]);
    }

    protected function voidEntry(int $id, string $reason): void
    {
        app(OtherIncomeService::class)->void(OtherIncome::findOrFail($id), $reason, auth()->user());
    }

    protected function numberOf(int $id): string
    {
        return OtherIncome::findOrFail($id)->income_no;
    }

    protected function listing(array $filters): array
    {
        return ['rows' => app(OtherIncomeService::class)->search($filters, auth()->user()), 'totals' => ['income' => app(IncomeQuery::class)->filteredTotal($filters)]];
    }
}
