<?php

namespace App\Domain\Imports;

use App\Domain\Retailers\RetailerService;
use App\Models\Retailer;
use App\Models\User;

class RetailerDueImporter extends DueImporter
{
    public function __construct(private RetailerService $retailers) {}

    public function permission(): string
    {
        return 'retailer.update';
    }

    public function columns(): array
    {
        return ['retailer_phone' => [true, '01711111111'], 'due_amount' => [true, '12500'], 'as_of_date' => [true, '2026-12-31']];
    }

    public function blockedBy(): ?string
    {
        return Retailer::exists() ? null : 'imports.errors.retailers_first';
    }

    protected function partyColumn(): string
    {
        return 'retailer_phone';
    }

    protected function party(RowCheck $c): ?string
    {
        return $this->phone($c, 'retailer_phone', true);
    }

    protected function load(User $by): void
    {
        $this->remember(Retailer::query()->toBase()->get(['id', 'phone as k', 'opening_due']));
    }

    public function apply(array $data, User $by, int $logId): void
    {
        $retailer = Retailer::lockForUpdate()->findOrFail($data['id']);
        $this->assertNoDue($retailer);
        $this->retailers->update($retailer, ['opening_due' => $data['opening_due'], 'opening_date' => $data['opening_date']], __('imports.note', ['id' => $logId]), $by);
    }
}
