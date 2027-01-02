<?php

namespace App\Domain\Credit;

use App\Domain\Settings\SettingService;
use App\Models\Retailer;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

// spec: 031-credit-approval
/** What the owner wants to happen when a sale passes the credit limit. */
class CreditPolicy
{
    public const MODES = ['warn', 'approval', 'block'];

    public function __construct(private SettingService $settings) {}

    public function mode(): string
    {
        return $this->settings->string('credit_limit_mode');
    }

    /** confirm | approval | block, for a sale that is over the limit. One that adds no due is never stopped. */
    public function ruleFor(User $by, string $creditAmount): string
    {
        return match (true) {
            $this->mode() === 'warn', bccomp($creditAmount, '0', 2) <= 0 => 'confirm',
            $this->mode() === 'block' => 'block',
            default => Gate::forUser($by)->allows('credit.approve') ? 'confirm' : 'approval',
        };
    }

    /**
     * Under a strict rule two sales must not both fit under one limit, so the second waits here. Call it as the first query of the
     * transaction: MySQL would otherwise keep showing the due as it was before the wait.
     */
    public function lock(int $retailerId): void
    {
        if ($this->mode() !== 'warn') {
            Retailer::withTrashed()->whereKey($retailerId)->lockForUpdate()->value('id');
        }
    }
}
