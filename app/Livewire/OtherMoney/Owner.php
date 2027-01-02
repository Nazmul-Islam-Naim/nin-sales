<?php

namespace App\Livewire\OtherMoney;

use App\Domain\OtherMoney\OwnerData;
use App\Domain\OtherMoney\OwnerMoneyService;
use App\Models\OwnerTransaction;

class Owner extends EntryPage
{
    protected function kind(): string
    {
        return 'owner';
    }

    protected function store(): string
    {
        $result = app(OwnerMoneyService::class)->create(
            new OwnerData($this->type, (int) $this->accountId, $this->num($this->amount), $this->date, $this->note, $this->token), auth()->user(),
        );

        return __('other_money.toast.'.($result->lowBalance ? 'created_low' : 'created'), ['no' => $result->transaction->txn_no]);
    }

    protected function voidEntry(int $id, string $reason): void
    {
        app(OwnerMoneyService::class)->void(OwnerTransaction::findOrFail($id), $reason, auth()->user());
    }

    protected function numberOf(int $id): string
    {
        return OwnerTransaction::findOrFail($id)->txn_no;
    }

    protected function listing(array $filters): array
    {
        $svc = app(OwnerMoneyService::class);

        return ['rows' => $svc->search($filters, auth()->user()), 'totals' => $svc->totals($filters, auth()->user())];
    }
}
