<?php

namespace App\Domain\Reminders;

// spec: 032-due-reminders
/** status: sent | failed | unknown (it may have gone out, so never retried by itself). */
final readonly class SmsResult
{
    public function __construct(public string $status, public string $response = '') {}
}
