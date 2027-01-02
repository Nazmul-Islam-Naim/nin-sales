<?php

namespace App\Domain\Reports;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Every report, in hub order. */
class ReportRegistry
{
    /** @var list<class-string<Report>> */
    private const REPORTS = [
        Types\SalesReport::class, Types\SalesBreakdownReport::class, Types\PriceChangeReport::class, Types\DeliveryReport::class,
        Types\DueReport::class, Types\OverLimitReport::class, Types\SupplierDueReport::class, Types\ExpenseReport::class, Types\SalaryReport::class, Types\CashFlowReport::class, Types\VatReport::class,
        Types\ProfitReport::class, Types\ProfitLossReport::class,
        Types\StockReport::class, Types\ExpiryReport::class,
    ];

    public function __construct(private Container $app) {}

    /** @return array<string, list<Report>> group => reports this user may open */
    public function visible(User $by): array
    {
        $out = [];
        foreach (self::REPORTS as $class) {
            $report = $this->app->make($class);
            if ($report->allowed($by)) {
                $out[$report->group()][] = $report;
            }
        }

        return $out;
    }

    /** 404 for an unknown or switched-off report, 403 without its permissions. */
    public function open(string $key, User $by): Report
    {
        foreach (self::REPORTS as $class) {
            $report = $this->app->make($class);
            if ($report->key() === $key && $report->available()) {
                return $report->allowed($by) ? $report : throw new AuthorizationException;
            }
        }
        throw new NotFoundHttpException;
    }
}
