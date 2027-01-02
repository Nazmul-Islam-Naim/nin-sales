<?php

namespace App\Domain\Dashboard;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Deliveries\DeliveryAccess;
use App\Domain\Deliveries\DeliveryViewModel;
use App\Domain\Expenses\ExpenseQuery;
use App\Domain\Expenses\RecurringExpenseQuery;
use App\Domain\Reports\AgingService;
use App\Domain\Reports\Period;
use App\Domain\Reports\ProfitService;
use App\Domain\Reports\SalesQuery;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Settings\BackupService;
use App\Domain\Stock\StockQuery;
use App\Domain\Suppliers\SupplierBalance;
use App\Models\Account;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Retailer;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Picks the sections a user may see and loads each one from the existing services, as plain arrays without any figure
 * the user may not know. Loaded sections are shared for a minute, only between users with exactly the same permissions.
 */
class DashboardService
{
    public const PERIODS = ['today', 'week', 'month'];

    private const TTL = 60;

    private const LIST = 5;

    /** section => [group, permissions that are all needed] */
    private const SECTIONS = [
        'sales' => ['cards', ['report.sales']],
        'collection' => ['cards', ['payment.view']],
        'profit' => ['cards', ['report.profit', 'salary.view', 'product.view_cost']],
        'expense' => ['cards', ['expense.view']],
        'retailer_due' => ['cards', ['retailer.view']],
        'supplier_due' => ['cards', ['supplier.view']],
        'cash' => ['cards', ['account.view']],
        'chart' => ['charts', ['report.sales']],
        'top_products' => ['charts', ['report.sales']],
        'top_retailers' => ['charts', ['report.sales']],
        'low_stock' => ['lists', ['stock.view']],
        'expiring' => ['lists', ['stock.view']],
        'over_limit' => ['lists', ['report.due']],
        'oldest_dues' => ['lists', ['report.due']],
        'deliveries' => ['lists', ['delivery.view']],
        'my_trips' => ['lists', ['delivery.view']],
        'recurring' => ['lists', ['expense.manage']],
        'backup' => ['notice', ['settings.backup']],
    ];

    /** Only these change with the period filter. */
    private const PERIODIC = ['sales', 'collection', 'profit', 'expense', 'chart', 'top_products', 'top_retailers'];

    public function __construct(
        private SalesQuery $sales, private ProfitService $profit, private AgingService $aging, private ExpenseQuery $expenses, private RecurringExpenseQuery $recurring,
        private RetailerBalance $retailers, private SupplierBalance $suppliers, private AccountBalance $accounts, private StockQuery $stock, private DeliveryAccess $deliveryAccess, private BackupService $backups,
    ) {}

    /** @return array<string, list<string>> group => section keys this user may see */
    public function sections(User $by): array
    {
        $out = ['notice' => [], 'cards' => [], 'charts' => [], 'lists' => []];
        foreach (self::SECTIONS as $key => [$group]) {
            if ($this->allows($key, $by)) {
                $out[$group][] = $key;
            }
        }

        return $out;
    }

    public static function periodic(string $section): bool
    {
        return in_array($section, self::PERIODIC, true);
    }

    /** When the figures on screen were read. Renewed every minute, or at once by refresh(). */
    public function stamp(User $by): string
    {
        return Cache::remember($this->stampKey($by), self::TTL, fn () => now()->toDateTimeString().'|'.Str::random(6));
    }

    public function refresh(User $by): void
    {
        Cache::forget($this->stampKey($by));
    }

    /** @return array<string, mixed> plain data, safe to cache */
    public function load(string $section, string $period, string $stamp, User $by): array
    {
        if (! isset(self::SECTIONS[$section]) || ! in_array($period, self::PERIODS, true) || ! $this->allows($section, $by)) {
            throw new AuthorizationException;
        }
        $key = implode(':', ['dash', $section, self::periodic($section) ? $period : '-', $this->scope($by), hash('xxh128', $stamp)]);

        return Cache::remember($key, self::TTL, fn () => $this->{Str::camel($section)}($period, $by));
    }

    private function allows(string $section, User $by): bool
    {
        $gate = Gate::forUser($by);
        foreach (self::SECTIONS[$section][1] as $permission) {
            if (! $gate->allows($permission)) {
                return false;
            }
        }

        return match ($section) {
            'deliveries' => ! $this->deliveryAccess->restricted($by),
            'my_trips' => $this->deliveryAccess->restricted($by),
            default => true,
        };
    }

    private function stampKey(User $by): string
    {
        return 'dash:stamp:'.$this->scope($by);
    }

    /** Same permissions = same figures, except a driver's own list. */
    private function scope(User $by): string
    {
        $keys = Permissions::for($by);
        sort($keys);

        return hash('xxh128', ($by->is_super_admin ? 'super' : implode(',', $keys)).'|'.($this->deliveryAccess->restricted($by) ? $by->id : ''));
    }

    private function sales(string $period, User $by): array
    {
        $s = $this->sales->summary(Period::preset($period));

        return ['empty' => ! Invoice::exists(), 'net' => $s['net'], 'invoices' => $s['invoices'], 'returns' => $s['returns']];
    }

    private function collection(string $period, User $by): array
    {
        $q = $this->sales->payments(Period::preset($period));

        return ['total' => SalesQuery::money((clone $q)->sum('amount')), 'count' => $q->count()];
    }

    private function profit(string $period, User $by): array
    {
        return ['empty' => ! Invoice::exists(), 'net' => $this->profit->statement(Period::preset($period), $by)['net_profit']];
    }

    private function expense(string $period, User $by): array
    {
        $p = Period::preset($period);

        return ['total' => $this->expenses->total($p->from, $p->to)];
    }

    private function retailerDue(string $period, User $by): array
    {
        $ids = Retailer::pluck('id')->all();
        $dues = array_filter(array_column($this->retailers->for($ids), 'due'), fn (string $d) => bccomp($d, '0', 2) > 0);

        return ['empty' => $ids === [], 'total' => $this->add($dues), 'count' => count($dues)];
    }

    private function supplierDue(string $period, User $by): array
    {
        $ids = Supplier::pluck('id')->all();
        $dues = array_filter(array_column($this->suppliers->for($ids), 'due'), fn (string $d) => bccomp($d, '0', 2) > 0);

        return ['empty' => $ids === [], 'total' => $this->add($dues), 'count' => count($dues)];
    }

    private function cash(string $period, User $by): array
    {
        $names = Account::where('is_active', true)->orderBy('id')->pluck('name', 'id');
        $balances = $this->accounts->for($names->keys()->all());
        $rows = $names->map(fn (string $name, int $id) => ['name' => $name, 'balance' => $balances[$id]['balance']])->values()->all();

        return ['total' => $this->add(array_column($rows, 'balance')), 'accounts' => $rows];
    }

    private function chart(string $period, User $by): array
    {
        $p = $this->chartRange($period);

        return ['empty' => ! Invoice::exists(), 'from' => $p->from, 'to' => $p->to, 'days' => $this->sales->netByDay($p)];
    }

    private function topProducts(string $period, User $by): array
    {
        $p = Period::preset($period === 'week' ? 'week' : 'month');

        return ['week' => $period === 'week', 'rows' => $this->sales->byProduct($p, self::LIST)->map(fn (object $r) => ['name_en' => $r->name_en, 'name_bn' => $r->name_bn, 'qty' => bcsub($r->qty, $r->returned_qty, 3), 'value' => $r->net])->all()];
    }

    private function topRetailers(string $period, User $by): array
    {
        $p = Period::preset($period === 'week' ? 'week' : 'month');

        return ['week' => $period === 'week', 'rows' => $this->sales->byRetailer($p, self::LIST)->map(fn (object $r) => ['name_en' => $r->shop_name, 'name_bn' => $r->shop_name, 'qty' => (string) $r->invoices, 'value' => $r->net])->all()];
    }

    private function lowStock(string $period, User $by): array
    {
        $all = $this->stock->lowStock();
        $ratio = fn (Product $p) => bcdiv((string) $p->stock_qty, (string) $p->min_stock, 6);

        return [
            'empty' => ! Product::exists(), 'count' => $all->count(),
            'rows' => $all->sort(fn (Product $a, Product $b) => bccomp($ratio($a), $ratio($b), 6) ?: $a->id <=> $b->id)->take(self::LIST)
                ->map(fn (Product $p) => ['name_en' => $p->name_en, 'name_bn' => $p->name_bn, 'sku' => $p->sku, 'qty' => (string) $p->stock_qty, 'min' => (string) $p->min_stock])->values()->all(),
        ];
    }

    private function expiring(string $period, User $by): array
    {
        $expired = $this->stock->expired();
        $soon = $this->stock->expiringSoon();

        return [
            'expired' => $expired->count(), 'count' => $soon->count(),
            'rows' => $expired->toBase()->merge($soon->toBase())->take(self::LIST)->map(fn ($l) => [
                'name_en' => $l->product?->name_en, 'name_bn' => $l->product?->name_bn, 'qty' => (string) $l->quantity, 'date' => $l->expiry_date->toDateString(), 'days' => (int) today()->diffInDays($l->expiry_date, false),
            ])->values()->all(),
        ];
    }

    private function overLimit(string $period, User $by): array
    {
        $over = array_filter($this->retailers->for(Retailer::pluck('id')->all()), fn (array $b) => $b['over_limit'] && bccomp($b['due'], '0', 2) > 0);
        uasort($over, fn (array $a, array $b) => bccomp(bcsub($b['due'], $b['credit_limit'], 2), bcsub($a['due'], $a['credit_limit'], 2), 2));
        $top = array_slice($over, 0, self::LIST, true);
        $names = Retailer::whereIn('id', array_keys($top))->pluck('shop_name', 'id');

        return ['count' => count($over), 'rows' => array_map(fn (int $id) => ['id' => $id, 'name' => $names[$id], 'due' => $top[$id]['due'], 'limit' => $top[$id]['credit_limit'], 'excess' => bcsub($top[$id]['due'], $top[$id]['credit_limit'], 2)], array_keys($top))];
    }

    private function oldestDues(string $period, User $by): array
    {
        $aged = $this->aging->forRetailers(today());
        uasort($aged, fn (array $a, array $b) => $a['oldest'] <=> $b['oldest']);
        $top = array_slice($aged, 0, self::LIST, true);
        $names = Retailer::withTrashed()->whereIn('id', array_keys($top))->pluck('shop_name', 'id');

        return ['count' => count($aged), 'rows' => array_map(fn (int $id) => ['id' => $id, 'name' => $names[$id], 'due' => $top[$id]['due'], 'since' => $top[$id]['oldest'], 'days' => (int) Carbon::parse($top[$id]['oldest'])->diffInDays(today())], array_keys($top))];
    }

    private function deliveries(string $period, User $by): array
    {
        $counts = Delivery::whereIn('status', ['pending', 'packed', 'on_the_way'])->groupBy('status')->selectRaw('status, count(*) as n')->toBase()->pluck('n', 'status');

        return ['pending' => (int) ($counts['pending'] ?? 0) + (int) ($counts['packed'] ?? 0), 'on_the_way' => (int) ($counts['on_the_way'] ?? 0), 'rows' => $this->openDeliveries($by, self::LIST)];
    }

    private function myTrips(string $period, User $by): array
    {
        return ['rows' => $this->openDeliveries($by, 20)];
    }

    private function recurring(string $period, User $by): array
    {
        $due = $this->recurring->due(Carbon::instance(today()));

        return ['count' => $due->count(), 'rows' => $due->take(self::LIST)->map(fn (object $d) => ['title' => $d->item->title, 'amount' => (string) $d->item->amount, 'overdue' => $d->daysOverdue])->values()->all()];
    }

    private function backup(string $period, User $by): array
    {
        return ['failed' => $this->backups->lastFailed()];
    }

    /** Rolling days, so the chart is never down to one bar on the first day of a week or month. */
    private function chartRange(string $period): Period
    {
        return new Period(today()->subDays($period === 'week' ? 6 : 29)->toDateString(), today()->toDateString());
    }

    /** @return list<array<string, mixed>> oldest first; a driver gets only their own, and nobody gets a price */
    private function openDeliveries(User $by, int $limit): array
    {
        $q = $this->deliveryAccess->scopeDeliveries(Delivery::query()->whereIn('status', ['pending', 'packed', 'on_the_way']), $by);

        return array_map(fn (DeliveryViewModel $d) => ['id' => $d->id, 'invoice' => $d->invoiceNo, 'shop' => $d->shopName, 'address' => $d->address, 'phone' => $d->phone, 'status' => $d->status, 'trip' => $d->tripNo, 'since' => $d->createdAt],
            DeliveryViewModel::collect($q->orderBy('created_at')->orderBy('id')->limit($limit)->get()));
    }

    /** @param iterable<string> $amounts */
    private function add(iterable $amounts): string
    {
        $sum = '0.00';
        foreach ($amounts as $a) {
            $sum = bcadd($sum, $a, 2);
        }

        return $sum;
    }
}
