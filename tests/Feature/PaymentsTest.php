<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\AccountBalanceSourceRegistry;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Invoices\NoPaymentRecorder;
use App\Domain\Invoices\PaymentRecorder;
use App\Domain\Payments\AdvanceNeedsConfirmation;
use App\Domain\Payments\InvoicePaymentRecorder;
use App\Domain\Payments\PaymentAccountSource;
use App\Domain\Payments\PaymentData;
use App\Domain\Payments\PaymentRuleException;
use App\Domain\Payments\PaymentService;
use App\Domain\Payments\PaymentSource;
use App\Domain\Retailers\BalanceSourceRegistry;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Settings\SettingService;
use App\Domain\Stock\StockWriter;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class PaymentLockMarkingGrammar extends SQLiteGrammar
{
    protected function compileLock(Builder $query, $value)
    {
        return $value ? ' /* LOCK-FOR-UPDATE */' : '';
    }
}

class PaymentFailingAudit extends AuditService
{
    public function __construct() {}

    public function record(string $action, ?Model $subject, array $before = [], array $after = [], ?string $reason = null): void
    {
        throw new RuntimeException('audit down');
    }
}

class PaymentsTest extends TestCase
{
    use DatabaseMigrations; // the number allocator needs a real level-0 connection

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->boss = $this->userWith(['payment.view', 'payment.create', 'payment.reverse', 'invoice.view', 'invoice.create', 'invoice.void', 'stock.view']);
        $this->actingAs($this->boss);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param list<string> $keys */
    private function userWith(array $keys): User
    {
        $u = User::factory()->create();
        $r = Role::create(['name' => 'r'.uniqid()]);
        $r->permissions()->sync(Permission::whereIn('key', $keys)->pluck('id'));
        $u->roles()->attach($r);
        Permissions::flush();

        return $u;
    }

    private function svc(): PaymentService
    {
        return app(PaymentService::class);
    }

    private function retailer(string $opening = '1000', bool $active = true): Retailer
    {
        return Retailer::create(['code' => 'R-'.uniqid(), 'shop_name' => 'Shop '.uniqid(), 'phone' => '01'.random_int(100000000, 999999999), 'credit_limit' => '100000', 'opening_due' => $opening, 'is_active' => $active]);
    }

    private function cash(): Account
    {
        return Account::where('type', 'cash')->where('is_default', true)->firstOrFail();
    }

    private function bank(bool $active = true): Account
    {
        return Account::create(['name' => 'Bank '.uniqid(), 'type' => 'bank', 'opening_balance' => '0', 'opening_date' => '2026-01-01', 'is_active' => $active]);
    }

    private function due(Retailer $r): string
    {
        return app(RetailerBalance::class)->for([$r->id])[$r->id]['due'];
    }

    private function bal(Account $a): string
    {
        return app(AccountBalance::class)->for([$a->id])[$a->id]['balance'];
    }

    private function pay(Retailer $r, string $amount, array $over = [], ?User $by = null, ?Invoice $inv = null): Payment
    {
        return $this->svc()->collect(new PaymentData(...array_merge(['retailerId' => $r->id, 'amount' => $amount], $over)), $by ?? $this->boss, $inv);
    }

    private function errors(callable $f): array
    {
        try {
            $f();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('ValidationException expected');
    }

    private function product(): array
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => 'P'.uniqid(), 'name_en' => 'Soap', 'category_id' => $cat->id, 'is_active' => true]);
        $piece = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => '5']);
        DB::transaction(fn () => app(StockWriter::class)->receive($p, '100', null, 'opening', null, '5'));

        return [$p, $piece];
    }

    // 1
    public function test_collect_creates_a_gapless_numbered_payment_lowers_due_and_raises_the_account(): void
    {
        $r = $this->retailer('1000');
        $bank = $this->bank();
        $a = $this->pay($r, '300');
        $b = $this->pay($r, '200.50', ['accountId' => $bank->id, 'note' => ' hi ']);

        $this->assertSame(['PAY-000001', 'PAY-000002'], [$a->payment_no, $b->payment_no]);
        $this->assertSame('300.00', $a->amount);
        $this->assertSame('active', $a->status);
        $this->assertNull($a->invoice_id);
        $this->assertSame($this->cash()->id, $a->account_id);
        $this->assertSame('2026-12-15', $a->paid_on->toDateString());
        $this->assertSame('hi', $b->note);
        $this->assertSame('499.50', $this->due($r));
        $this->assertSame('300.00', $this->bal($this->cash()));
        $this->assertSame('200.50', $this->bal($bank));
    }

    // 2
    public function test_bad_amount_future_date_and_inactive_account_are_rejected_but_inactive_retailer_is_accepted(): void
    {
        $r = $this->retailer();
        foreach (['0', '0.00', '-5', 'abc', '', '1.234'] as $bad) {
            $this->assertArrayHasKey('amount', $this->errors(fn () => $this->pay($r, $bad)), $bad);
        }
        $this->assertArrayHasKey('paid_on', $this->errors(fn () => $this->pay($r, '10', ['paidOn' => '2026-12-16'])));
        $this->assertArrayHasKey('paid_on', $this->errors(fn () => $this->pay($r, '10', ['paidOn' => '2026-02-31'])));
        $this->assertArrayHasKey('account_id', $this->errors(fn () => $this->pay($r, '10', ['accountId' => $this->bank(false)->id])));
        $this->assertArrayHasKey('account_id', $this->errors(fn () => $this->pay($r, '10', ['accountId' => 9999])));
        $this->assertArrayHasKey('retailer_id', $this->errors(fn () => $this->svc()->collect(new PaymentData(9999, '10'), $this->boss)));
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, (int) DB::table('number_counters')->where('name', 'payment')->value('last_value'));

        $this->pay($r, '10', ['paidOn' => '2026-12-15']); // today is fine
        $off = $this->retailer('500', false);
        $this->assertSame('PAY-000002', $this->pay($off, '100')->payment_no);
        $this->assertSame('400.00', $this->due($off));
    }

    // 3
    public function test_more_than_the_due_needs_confirmation_then_saves_as_an_advance(): void
    {
        $r = $this->retailer('100');
        try {
            $this->pay($r, '250');
            $this->fail('AdvanceNeedsConfirmation expected');
        } catch (AdvanceNeedsConfirmation $e) {
            $this->assertSame(['100.00', '-150.00', '250.00'], [$e->due, $e->after, $e->amount]);
        }
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, (int) DB::table('number_counters')->where('name', 'payment')->value('last_value'));
        $this->pay($r, '100'); // exactly the due needs no confirmation

        $r2 = $this->retailer('100');
        $this->pay($r2, '250', ['confirmAdvance' => true]);
        $this->assertSame('-150.00', $this->due($r2));
        $p = $this->svc()->preview($r2->id, '10', null, null);
        $this->assertTrue($p['exceeds_due']); // already an advance
    }

    // 4
    public function test_an_old_date_is_flagged_by_preview_using_the_setting_but_still_saves(): void
    {
        $r = $this->retailer('1000');
        $old = '2026-11-01'; // 44 days back
        $this->assertTrue($this->svc()->preview($r->id, '10', null, $old)['old_date']);
        $this->assertFalse($this->svc()->preview($r->id, '10', null, '2026-11-15')['old_date']); // exactly 30 days
        $this->assertFalse($this->svc()->preview($r->id, '10', null, null)['old_date']);
        $this->assertFalse($this->svc()->preview($r->id, '10', null, 'garbage')['old_date']);
        $this->assertSame('2026-11-01', $this->pay($r, '10', ['paidOn' => $old])->paid_on->toDateString());

        app(SettingService::class)->set('old_date_warning_days', 60, $this->boss);
        $this->assertFalse($this->svc()->preview($r->id, '10', null, $old)['old_date']);
    }

    public function test_preview_is_lenient_and_returns_the_live_numbers(): void
    {
        $r = $this->retailer('1000');
        $this->pay($r, '100');
        $p = $this->svc()->preview($r->id, '250', null, '2026-12-15');
        $this->assertSame(['due_before' => '900.00', 'due_after' => '650.00', 'exceeds_due' => false, 'old_date' => false, 'account_balance_after' => '350.00'], $p);
        $bad = $this->svc()->preview($r->id, 'xx', 9999, 'nope');
        $this->assertSame('900.00', $bad['due_after']);
        $this->assertFalse($bad['exceeds_due']);
        $this->assertSame('0.00', $this->svc()->preview(424242, '5', null, null)['due_before']);
    }

    // 5
    public function test_reverse_needs_permission_and_reason_restores_due_and_account_audits_and_cannot_repeat(): void
    {
        $r = $this->retailer('1000');
        $p = $this->pay($r, '400');
        $this->assertSame('600.00', $this->due($r));

        $this->assertThrows(fn () => $this->svc()->reverse($p, 'oops', $this->userWith(['payment.view', 'payment.create'])), AuthorizationException::class);
        foreach (['', '   ', str_repeat('x', 256)] as $bad) {
            $this->assertArrayHasKey('reason', $this->errors(fn () => $this->svc()->reverse($p, $bad, $this->boss)));
        }
        $this->assertSame('active', $p->fresh()->status);

        $out = $this->svc()->reverse($p, ' wrong retailer ', $this->boss);
        $f = $p->fresh();
        $this->assertSame('reversed', $out->status);
        $this->assertSame(['reversed', 'wrong retailer', $this->boss->id], [$f->status, $f->reverse_reason, $f->reversed_by]);
        $this->assertNotNull($f->reversed_at);
        $this->assertSame('1000.00', $this->due($r));
        $this->assertSame('0.00', $this->bal($this->cash()));

        $log = AuditLog::where('action', AuditAction::PAYMENT_REVERSED)->sole();
        $this->assertSame(['payment', $p->id, 'wrong retailer'], [$log->entity_type, $log->entity_id, $log->reason]);
        $this->assertSame('400.00', $log->new_values['amount']);
        $this->assertSame($r->id, $log->new_values['retailer_id']);

        try {
            $this->svc()->reverse($p, 'again', $this->boss);
            $this->fail('PaymentRuleException expected');
        } catch (PaymentRuleException $e) {
            $this->assertSame('payments.errors.already_reversed', $e->key);
        }
        $this->assertSame(1, AuditLog::where('action', AuditAction::PAYMENT_REVERSED)->count());
    }

    // 6
    public function test_no_edit_or_delete_route_or_action_and_the_model_refuses_every_write_but_reversal(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^payments(/|$)#', $route->uri())) {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $route->uri());
                $this->assertDoesNotMatchRegularExpression('/edit|destroy|delete|update/', $route->uri().' '.$route->getName());
            }
        }
        $this->assertTrue(Route::has('payments.index') && Route::has('payments.create'));
        foreach (array_merge(glob(app_path('Livewire/Payments/*.php')) ?: [], glob(app_path('Domain/Payments/*.php'))) as $f) {
            $this->assertDoesNotMatchRegularExpression('/function\s+(edit|update|delete|destroy)(\(|[A-Z_])/', file_get_contents($f), basename($f));
        }

        $r = $this->retailer();
        $p = $this->pay($r, '10');
        foreach ([
            fn () => $p->update(['amount' => '99']),
            fn () => $p->delete(),
            fn () => $p->forceDelete(),
            fn () => ($p->amount = '99') && $p->save(),
            fn () => Payment::query()->update(['amount' => '1']),
            fn () => Payment::query()->delete(),
            fn () => $p->increment('amount'),
        ] as $write) {
            $this->assertThrows($write, LogicException::class);
        }
        $this->assertSame('10.00', $p->fresh()->amount);

        $p->markReversed('r', $this->boss->id); // the one allowed path
        $this->assertSame('reversed', $p->fresh()->status);
        $this->assertThrows(fn () => $p->markReversed('again', $this->boss->id), LogicException::class);
        $this->assertSame('10.00', $p->fresh()->amount);
    }

    // 7
    public function test_invoice_paid_now_creates_a_linked_payment_and_voiding_reverses_only_that_one(): void
    {
        $this->assertInstanceOf(InvoicePaymentRecorder::class, app(PaymentRecorder::class));
        $this->assertTrue(app(PaymentRecorder::class)->isAvailable());
        [, $piece] = $this->product();
        $r = $this->retailer('0');
        $bank = $this->bank();
        $inv = app(InvoiceService::class)->create(new InvoiceData(
            retailerId: $r->id, date: '2026-12-15', items: [['product_unit_id' => $piece->id, 'quantity' => '10', 'unit_price' => '8', 'discount_amount' => '0']],
            paidAmount: '30', accountId: $bank->id,
        ), $this->boss);
        $this->assertSame('50.00', $this->due($r)); // 80 - 30
        $pay = Payment::where('invoice_id', $inv->id)->sole();
        $this->assertSame(['30.00', $r->id, $bank->id, 'active', 'Invoice '.$inv->invoice_no, '2026-12-15'], [$pay->amount, $pay->retailer_id, $pay->account_id, $pay->status, $pay->note, $pay->paid_on->toDateString()]);
        $this->assertSame('30.00', $this->bal($bank));

        $later = $this->pay($r, '20');
        app(InvoiceService::class)->void($inv, 'wrong order', $this->boss);

        $this->assertSame('reversed', $pay->fresh()->status);
        $this->assertSame('wrong order', $pay->fresh()->reverse_reason);
        $this->assertSame('active', $later->fresh()->status);
        $this->assertSame('-20.00', $this->due($r)); // invoice gone, the later 20 stays: advance
        $this->assertSame('0.00', $this->bal($bank));
        $this->assertSame('20.00', $this->bal($this->cash()));
    }

    public function test_voiding_an_invoice_whose_payment_was_already_reversed_is_a_no_op_and_the_no_stub_still_exists(): void
    {
        [, $piece] = $this->product();
        $r = $this->retailer('0');
        $svc = app(InvoiceService::class);
        $inv = $svc->create(new InvoiceData(retailerId: $r->id, date: '2026-12-15', items: [['product_unit_id' => $piece->id, 'quantity' => '5', 'unit_price' => '8', 'discount_amount' => '0']], paidAmount: '40'), $this->boss);
        $this->svc()->reverse(Payment::where('invoice_id', $inv->id)->sole(), 'no cash', $this->boss);
        $this->assertSame('40.00', $this->due($r)); // invoice stays valid, due rises
        $svc->void($inv, 'cancel', $this->boss);
        $this->assertSame(1, AuditLog::where('action', AuditAction::PAYMENT_REVERSED)->count());
        $this->assertFalse((new NoPaymentRecorder)->isAvailable());
    }

    // 8
    public function test_reversed_payments_are_excluded_from_both_sides_but_still_listed_flagged(): void
    {
        $r = $this->retailer('500');
        $keep = $this->pay($r, '100');
        $gone = $this->pay($r, '150');
        $this->svc()->reverse($gone, 'x', $this->boss);

        $this->assertSame('400.00', $this->due($r));
        $this->assertSame('100.00', $this->bal($this->cash()));
        $this->assertSame('100.00', app(RetailerBalance::class)->for([$r->id])[$r->id]['paid']);

        $entries = iterator_to_array((new PaymentSource)->entries($r->id, Carbon::create(1970, 1, 1), Carbon::parse('2026-12-31')), false);
        $this->assertSame(['Payment PAY-000001', 'Payment PAY-000002'], array_map(fn ($e) => $e->description, $entries));
        $this->assertSame([false, true], array_map(fn ($e) => $e->isVoid, $entries));
        $this->assertSame(['0.00', '100.00', 'payment', $keep->id], [$entries[0]->debit, $entries[0]->credit, $entries[0]->sourceType, $entries[0]->sourceId]);
        $this->assertTrue((new PaymentSource)->hasActivity($r->id));
        $this->assertFalse((new PaymentSource)->hasActivity($this->retailer()->id));
        $this->assertTrue((new PaymentAccountSource)->hasActivity($this->cash()->id));
        $this->assertFalse((new PaymentAccountSource)->hasActivity($this->bank()->id));
    }

    public function test_both_balance_sources_are_registered_and_account_entries_include_the_last_day(): void
    {
        $this->assertContains(PaymentSource::class, array_map('get_class', app(BalanceSourceRegistry::class)->all()));
        $this->assertContains(PaymentAccountSource::class, array_map('get_class', app(AccountBalanceSourceRegistry::class)->all()));

        $r = $this->retailer('1000');
        $cash = $this->cash();
        $this->pay($r, '10', ['paidOn' => '2026-12-01']);
        $this->pay($r, '20', ['paidOn' => '2026-12-10']);
        $this->pay($r, '30', ['paidOn' => '2026-12-15']);
        $src = new PaymentAccountSource;

        $in = fn ($from, $to) => array_map(fn ($e) => $e->in, iterator_to_array($src->entries([$cash->id], Carbon::parse($from), Carbon::parse($to)), false));
        $this->assertSame(['20.00', '30.00'], $in('2026-12-10', '2026-12-15')); // both ends inclusive
        $this->assertSame(['10.00'], $in('2026-12-01', '2026-12-01'));
        $e = iterator_to_array($src->entries([$cash->id], Carbon::parse('2026-12-10'), Carbon::parse('2026-12-10')), false)[0];
        $this->assertSame(['Collection PAY-000002, '.$r->shop_name, '0.00', 'payment', $cash->id], [$e->description, $e->out, $e->sourceType, $e->accountId]);
        $this->assertSame('2026-12-10', $e->date->toDateString());

        $this->assertSame('30.00', $src->totals([$cash->id], Carbon::parse('2026-12-10'))[$cash->id]['in']);
        $this->assertSame('60.00', $src->totals([$cash->id])[$cash->id]['in']);
        $this->assertSame('0.00', $src->totals([$this->bank()->id])[Account::where('type', 'bank')->value('id')]['in']);
    }

    // 9
    public function test_numbers_are_gapless_lock_the_counter_before_writing_and_a_failed_save_gives_the_number_back(): void
    {
        $r = $this->retailer('1000');
        $conn = DB::connection();
        $conn->setQueryGrammar(new PaymentLockMarkingGrammar($conn));
        $conn->enableQueryLog();
        $this->pay($r, '1');
        $log = collect($conn->getQueryLog())->pluck('query');
        $lock = $log->search(fn ($q) => str_contains($q, 'from "number_counters"') && str_contains($q, 'LOCK-FOR-UPDATE'));
        $bump = $log->search(fn ($q) => str_starts_with($q, 'update "number_counters"'));
        $insert = $log->search(fn ($q) => str_starts_with($q, 'insert into "payments"'));
        $this->assertIsInt($lock);
        $this->assertIsInt($bump);
        $this->assertIsInt($insert);
        $this->assertLessThan($bump, $lock);
        $this->assertLessThan($insert, $bump);

        for ($i = 0; $i < 19; $i++) {
            $this->pay($r, '1');
        }
        $this->assertSame(array_map(fn ($n) => sprintf('PAY-%06d', $n), range(1, 20)), Payment::orderBy('id')->pluck('payment_no')->all());

        $this->app->instance(AuditService::class, new PaymentFailingAudit);
        $p = Payment::first();
        $this->assertThrows(fn () => $this->svc()->reverse($p, 'x', $this->boss), RuntimeException::class); // rolls back, number counter untouched
        $this->assertSame(20, (int) DB::table('number_counters')->where('name', 'payment')->value('last_value'));
    }

    // 10
    public function test_the_same_idempotency_token_saves_once(): void
    {
        $r = $this->retailer('1000');
        $a = $this->pay($r, '100', ['idempotencyToken' => 'tok-1']);
        $b = $this->pay($r, '100', ['idempotencyToken' => 'tok-1']);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Payment::count());
        $this->assertSame('900.00', $this->due($r));
        $this->assertSame(1, (int) DB::table('number_counters')->where('name', 'payment')->value('last_value'));
        $this->pay($r, '100', ['idempotencyToken' => 'tok-2']);
        $this->assertSame(2, Payment::count());
    }

    // 11
    public function test_an_audit_failure_rolls_the_reversal_back(): void
    {
        $r = $this->retailer('1000');
        $p = $this->pay($r, '100');
        $this->app->instance(AuditService::class, new PaymentFailingAudit);

        $this->assertThrows(fn () => $this->svc()->reverse($p, 'x', $this->boss), RuntimeException::class);
        $f = $p->fresh();
        $this->assertSame(['active', null, null, null], [$f->status, $f->reverse_reason, $f->reversed_by, $f->reversed_at]);
        $this->assertSame('900.00', $this->due($r));
        $this->assertSame('100.00', $this->bal($this->cash()));
    }

    // 12 (backend side) and permissions on every public method
    public function test_every_method_and_route_checks_its_permission(): void
    {
        $r = $this->retailer();
        $p = $this->pay($r, '10');
        $none = $this->userWith(['stock.view']);
        $this->assertThrows(fn () => $this->svc()->collect(new PaymentData($r->id, '5'), $none), AuthorizationException::class);
        $this->assertThrows(fn () => $this->svc()->search([], $none), AuthorizationException::class);
        $this->assertThrows(fn () => $this->svc()->find($p->id, $none), AuthorizationException::class);
        $this->actingAs($none);
        $this->assertThrows(fn () => $this->svc()->preview($r->id, '5', null, null), AuthorizationException::class);
        foreach (['/payments', '/payments/create'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->actingAs($this->userWith(['payment.view']))->get('/payments/create')->assertForbidden();
        $this->actingAs($this->userWith(['payment.create']))->get('/payments')->assertForbidden();
        $this->assertSame(0, Payment::where('created_by', $none->id)->count());
    }

    public function test_search_filters_and_find(): void
    {
        $a = $this->retailer('1000');
        $b = $this->retailer('1000');
        $bank = $this->bank();
        $p1 = $this->pay($a, '10', ['paidOn' => '2026-12-01']);
        $p2 = $this->pay($b, '20', ['paidOn' => '2026-12-10', 'accountId' => $bank->id]);
        $p3 = $this->pay($a, '30', ['paidOn' => '2026-12-15']);
        $this->svc()->reverse($p3, 'x', $this->boss);
        $ids = fn (array $f) => collect($this->svc()->search($f, $this->boss)->items())->pluck('id')->all();

        $this->assertSame([$p3->id, $p2->id, $p1->id], $ids([]));
        $this->assertSame([$p3->id, $p1->id], $ids(['retailer_id' => $a->id]));
        $this->assertSame([$p2->id], $ids(['account_id' => $bank->id]));
        $this->assertSame([$p3->id], $ids(['status' => 'reversed']));
        $this->assertSame([$p2->id], $ids(['q' => 'PAY-000002']));
        $this->assertSame([$p3->id, $p2->id], $ids(['from' => '2026-12-10', 'to' => '2026-12-15'])); // inclusive both ends
        $this->assertSame([$p2->id, $p1->id], $ids(['to' => '2026-12-10']));
        $this->assertSame($p2->id, $this->svc()->find('PAY-000002', $this->boss)->id);
        $this->assertSame($p1->id, $this->svc()->find($p1->id, $this->boss)->id);
    }
}
