<?php

namespace Tests\Feature;

use App\Domain\Deliveries\DeliveryData;
use App\Domain\Deliveries\DeliveryRuleException;
use App\Domain\Deliveries\DeliveryService;
use App\Domain\Deliveries\DeliveryStateMachine;
use App\Domain\Deliveries\TripData;
use App\Domain\Deliveries\TripService;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceRuleException;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Stock\StockWriter;
use App\Livewire\Deliveries as D;
use App\Livewire\Trips as T;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\DeliveryStatusLog;
use App\Models\DeliveryTrip;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

// spec: 019-delivery-and-trips
class DeliveriesTest extends TestCase
{
    use DatabaseMigrations; // the number allocator needs a real level-0 connection

    private User $boss;

    private User $driver;

    private ProductUnit $piece;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->boss = $this->userWith(['delivery.view', 'delivery.update', 'delivery.cancel', 'delivery.reopen', 'trip.view', 'trip.create', 'invoice.view', 'invoice.create', 'invoice.void', 'expense.create', 'expense.view']);
        $this->driver = $this->driverUser();
        $this->actingAs($this->boss);

        $category = Category::firstOrCreate(['name_en' => 'Cat']);
        $product = Product::create(['sku' => 'P1', 'name_en' => 'Soap', 'category_id' => $category->id, 'is_active' => true]);
        $this->piece = $product->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 98, 'wholesale_price' => 87]);
        DB::transaction(fn () => app(StockWriter::class)->receive($product, '500', null, 'opening', null, '5'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param list<string> $keys */
    private function userWith(array $keys): User
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'r'.uniqid()]);
        $role->permissions()->sync(Permission::whereIn('key', $keys)->pluck('id'));
        $user->roles()->attach($role);
        Permissions::flush();

        return $user;
    }

    /** The seeded Delivery role, exactly as shipped. */
    private function driverUser(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('name', 'Delivery')->firstOrFail());
        Permissions::flush();

        return $user;
    }

    private function svc(): DeliveryService
    {
        return app(DeliveryService::class);
    }

    private function trips(): TripService
    {
        return app(TripService::class);
    }

    private function invoice(string $shop = 'Shop A'): Invoice
    {
        $retailer = Retailer::create(['code' => 'R-'.uniqid(), 'shop_name' => $shop, 'address' => '12 Main Road', 'phone' => '01'.random_int(100000000, 999999999), 'credit_limit' => '1000000', 'opening_due' => '0', 'is_active' => true]);

        return app(InvoiceService::class)->create(new InvoiceData(retailerId: $retailer->id, date: '2026-12-20', items: [
            ['product_unit_id' => $this->piece->id, 'quantity' => '3', 'unit_price' => '87', 'discount_amount' => '0'],
        ]), $this->boss);
    }

    private function delivery(string $status = 'pending', string $method = 'own', string $shop = 'Shop A', string $fee = '0'): Delivery
    {
        $delivery = $this->svc()->create($this->invoice($shop)->id, new DeliveryData($method, $method === 'courier' ? 'Sundarban' : null, 'TR-9', $fee), $this->boss);
        while ($delivery->status !== $status) {
            $delivery = $this->svc()->changeStatus($delivery, DeliveryStateMachine::next($method, $delivery->status), $this->boss);
        }

        return $delivery;
    }

    /** @param list<Delivery> $deliveries */
    private function trip(array $deliveries, ?User $driver = null): DeliveryTrip
    {
        return $this->trips()->create(new TripData('2026-12-20', ($driver ?? $this->driver)->id, null, 'Pickup van', 'DHA-11'), array_map(fn ($d) => $d->id, $deliveries), $this->boss);
    }

    private function refused(string $key, callable $work): void
    {
        try {
            $work();
        } catch (DeliveryRuleException|InvoiceRuleException $e) {
            $this->assertSame($key, $e->getMessage());

            return;
        }
        $this->fail("$key expected");
    }

    private function forbidden(callable $work): void
    {
        try {
            $work();
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('403 expected');
    }

    // 1
    public function test_an_active_invoice_gets_one_delivery_only(): void
    {
        $invoice = $this->invoice();
        $delivery = $this->svc()->create($invoice->id, new DeliveryData('own'), $this->boss);
        $this->assertSame('pending', $delivery->status);
        $this->assertSame([null, 'pending', $this->boss->id], [($log = DeliveryStatusLog::sole())->from_status, $log->to_status, $log->changed_by]);
        $this->refused('deliveries.errors.already_exists', fn () => $this->svc()->create($invoice->id, new DeliveryData('own'), $this->boss));

        $void = $this->invoice();
        app(InvoiceService::class)->void($void, 'x', $this->boss);
        $this->refused('deliveries.errors.invoice_void', fn () => $this->svc()->create($void->id, new DeliveryData('own'), $this->boss));
        $this->assertSame(1, Delivery::count());
    }

    // 2
    public function test_the_state_machine_allows_exactly_the_specified_moves(): void
    {
        $expected = [
            'own' => ['pending>packed', 'pending>cancelled', 'packed>pending', 'packed>on_the_way', 'packed>cancelled', 'on_the_way>packed', 'on_the_way>delivered', 'on_the_way>cancelled', 'delivered>on_the_way'],
            'pickup' => ['pending>packed', 'pending>cancelled', 'packed>pending', 'packed>delivered', 'packed>cancelled', 'on_the_way>cancelled', 'delivered>packed'],
        ];
        foreach ($expected as $method => $moves) {
            $found = [];
            foreach (DeliveryService::STATUSES as $from) {
                foreach (DeliveryService::STATUSES as $to) {
                    DeliveryStateMachine::permissionFor($method, $from, $to) && $found[] = "$from>$to";
                }
            }
            $this->assertEqualsCanonicalizing($moves, $found, $method);
        }

        $delivery = $this->delivery();
        $this->refused('deliveries.errors.bad_move', fn () => $this->svc()->changeStatus($delivery, 'delivered', $this->boss));
        $this->refused('deliveries.errors.bad_move', fn () => $this->svc()->changeStatus($delivery, 'nonsense', $this->boss));
        $this->assertSame(1, DeliveryStatusLog::count());
        $delivered = $this->delivery('delivered', 'courier');
        $this->assertSame('2026-12-20 10:00:00', $delivered->delivered_at->toDateTimeString());
        $this->assertSame(['pending', 'packed', 'on_the_way', 'delivered'], $delivered->logs()->pluck('to_status')->all());
    }

    // 3
    public function test_reopening_needs_its_permission_clears_the_time_and_is_audited(): void
    {
        $delivery = $this->delivery('delivered');
        $clerk = $this->userWith(['delivery.view', 'delivery.update', 'invoice.view']);
        $this->forbidden(fn () => $this->svc()->changeStatus($delivery, 'on_the_way', $clerk));
        $this->assertSame('delivered', $delivery->fresh()->status);

        $reopened = $this->svc()->changeStatus($delivery, 'on_the_way', $this->boss);
        $this->assertNull($reopened->delivered_at);
        $this->assertSame(1, AuditLog::where('action', AuditAction::DELIVERY_REOPENED)->where('entity_id', $delivery->id)->count());
    }

    // 4
    public function test_cancelling_needs_permission_and_reason_is_final_and_audited(): void
    {
        $delivery = $this->delivery('packed');
        $this->forbidden(fn () => $this->svc()->changeStatus($delivery, 'cancelled', $this->userWith(['delivery.view', 'delivery.update', 'invoice.view']), 'x'));
        try {
            $this->svc()->changeStatus($delivery, 'cancelled', $this->boss, ' ');
            $this->fail('reason expected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }
        $cancelled = $this->svc()->changeStatus($delivery, 'cancelled', $this->boss, 'Shop closed');
        $this->assertSame('Shop closed', $cancelled->cancel_reason);
        $this->assertSame('Shop closed', AuditLog::where('action', AuditAction::DELIVERY_CANCELLED)->sole()->reason);
        foreach (['pending', 'packed', 'on_the_way', 'delivered', 'cancelled'] as $to) {
            $this->refused('deliveries.errors.bad_move', fn () => $this->svc()->changeStatus($delivery, $to, $this->boss, 'x'));
        }
    }

    // 5
    public function test_only_open_own_deliveries_on_no_trip_can_join_and_it_is_all_or_nothing(): void
    {
        $a = $this->delivery();
        $b = $this->delivery('packed');
        $trip = $this->trip([$a, $b]);
        $this->assertSame('TRIP-000001', $trip->trip_no);
        $this->assertSame(2, $trip->deliveries()->count());

        $free = $this->delivery();
        foreach ([$this->delivery('pending', 'courier'), $this->delivery('pending', 'pickup'), $a] as $bad) {
            $this->refused('deliveries.errors.cannot_join', fn () => $this->trip([$free, $bad]));
        }
        $this->assertNull($free->fresh()->trip_id);
        $this->assertSame(1, DeliveryTrip::count());
        $this->trips()->addDeliveries($trip, [$free->id], $this->boss);
        $this->trips()->removeDelivery($trip, $a->id, $this->boss);
        $this->assertSame([$b->id, $free->id], $trip->deliveries()->pluck('id')->all());
    }

    // 6
    public function test_start_needs_packed_goods_and_complete_needs_every_delivery_finished(): void
    {
        $this->refused('deliveries.errors.trip_empty', fn () => $this->trips()->start($this->trip([]), $this->boss));
        $a = $this->delivery('packed');
        $b = $this->delivery();
        $c = $this->delivery('packed');
        $trip = $this->trip([$a, $b, $c]);
        $this->refused('deliveries.errors.not_packed', fn () => $this->trips()->start($trip, $this->boss));
        $this->assertSame('packed', $a->fresh()->status);
        $this->refused('deliveries.errors.trip_not_on_the_way', fn () => $this->trips()->complete($trip, $this->boss));

        $this->svc()->changeStatus($b, 'packed', $this->boss);
        $this->svc()->changeStatus($c, 'cancelled', $this->boss, 'x');
        $this->trips()->start($trip, $this->driver);
        $this->assertSame(['on_the_way', 'on_the_way', 'cancelled'], $trip->deliveries()->pluck('status')->all());
        $this->assertSame($this->driver->id, $a->logs()->get()->last()->changed_by);
        $this->refused('deliveries.errors.trip_not_planned', fn () => $this->trips()->addDeliveries($trip, [$this->delivery()->id], $this->boss));

        $this->svc()->changeStatus($a, 'delivered', $this->driver);
        $this->refused('deliveries.errors.not_finished', fn () => $this->trips()->complete($trip, $this->driver));
        $this->svc()->changeStatus($b, 'delivered', $this->driver);
        $this->trips()->complete($trip, $this->driver);
        $this->assertSame('completed', $trip->fresh()->status);
    }

    public function test_bangla_messages_use_bangla_digits(): void
    {
        app()->setLocale('bn');
        $text = function (callable $work): string {
            try {
                $work();
            } catch (DeliveryRuleException $e) {
                return __($e->key, $e->params);
            } catch (ValidationException $e) {
                return implode(' ', $e->validator->errors()->all());
            }
            $this->fail('an error was expected');
        };
        $a = $this->delivery();
        $trip = $this->trip([$a]);
        $this->assertStringContainsString('১টি', $text(fn () => $this->trips()->start($trip, $this->boss)));
        $this->assertStringContainsString('২৫৫', $text(fn () => $this->svc()->changeStatus($a, 'cancelled', $this->boss, str_repeat('x', 256))));
        $this->svc()->changeStatus($a, 'packed', $this->boss);
        $this->trips()->start($trip, $this->boss);
        $this->assertStringContainsString('১টি', $text(fn () => $this->trips()->complete($trip, $this->boss)));
    }

    // 7, 8, 12
    public function test_a_driver_sees_only_own_trips_and_never_money(): void
    {
        $mine = $this->delivery('packed', 'own', 'My Shop');
        $other = $this->delivery('packed', 'own', 'Other Shop');
        $courier = $this->delivery('packed', 'courier', 'Courier Shop', '120');
        $trip = $this->trip([$mine]);
        $otherTrip = $this->trip([$other], $this->driverUser());

        $this->actingAs($this->driver);
        $pages = ['/deliveries', '/deliveries/'.$mine->id, '/trips', '/trips/'.$trip->trip_no, '/trips/'.$trip->trip_no.'/print'];
        foreach ($pages as $page) {
            $html = $this->get($page)->assertOk()->assertDontSee('Other Shop')->assertDontSee('Courier Shop')->getContent();
            $this->assertDoesNotMatchRegularExpression('/87\.00|261\.00|98\.00|৳|wholesale|unit_price|cost_at_sale|due_before|courier_fee/', $html, $page);
        }
        $this->get('/deliveries/'.$mine->id)->assertSee('My Shop')->assertSee('12 Main Road')->assertSee('Soap');
        foreach ([$other, $courier] as $hidden) {
            $this->get('/deliveries/'.$hidden->id)->assertForbidden();
            $this->forbidden(fn () => $this->svc()->changeStatus($hidden, 'on_the_way', $this->driver));
        }
        $this->get('/trips/'.$otherTrip->trip_no)->assertForbidden();
        $this->get('/trips/'.$otherTrip->trip_no.'/print')->assertForbidden();
        $this->get('/deliveries/create')->assertForbidden();
        $this->get('/deliveries/99999')->assertNotFound();

        $page = Livewire::actingAs($this->driver)->test(D\Show::class, ['delivery' => (string) $mine->id]);
        $page->call('open', 'edit')->assertForbidden();
        Livewire::actingAs($this->driver)->test(D\Show::class, ['delivery' => (string) $mine->id])
            ->call('move', 'on_the_way')->call('move', 'delivered')->assertHasNoErrors()
            ->call('move', 'on_the_way')->assertForbidden(); // reopening is not for drivers
        $this->assertSame('delivered', $mine->fresh()->status);
    }

    public function test_a_driver_loses_access_when_the_delivery_leaves_the_trip(): void
    {
        $delivery = $this->delivery('packed');
        $trip = $this->trip([$delivery]);
        $stale = $delivery->fresh();
        $this->trips()->removeDelivery($trip, $delivery->id, $this->boss);
        $this->forbidden(fn () => $this->svc()->changeStatus($stale, 'on_the_way', $this->driver));
        $this->assertSame('packed', $delivery->fresh()->status);
    }

    // 9
    public function test_an_invoice_void_waits_for_the_delivery_to_be_cancelled(): void
    {
        $delivery = $this->delivery('packed');
        $void = fn (Delivery $d) => app(InvoiceService::class)->void($d->invoice, 'x', $this->boss);
        $this->refused('invoices.errors.cancel_delivery_first', fn () => $void($delivery));
        $this->svc()->changeStatus($delivery, 'cancelled', $this->boss, 'x');
        $this->assertSame('void', $void($delivery)->status);

        $delivered = $this->delivery('delivered');
        $this->refused('invoices.errors.delivered_use_credit_note', fn () => $void($delivered));
    }

    // 10
    public function test_the_courier_fee_becomes_one_expense_only(): void
    {
        $cash = Account::where('type', 'cash')->firstOrFail();
        $delivery = $this->delivery('packed', 'courier', 'Shop', '120.50');
        $expense = $this->svc()->addExpenseForCourierFee($delivery, $cash->id, $this->boss);
        $this->assertSame(['120.50', $delivery->id, true], [(string) $expense->amount, $expense->delivery_id, $expense->category->is_system]);
        $this->refused('deliveries.errors.fee_booked', fn () => $this->svc()->addExpenseForCourierFee($delivery, $cash->id, $this->boss));
        $this->refused('deliveries.errors.fee_booked', fn () => $this->svc()->updateDetails($delivery, new DeliveryData('courier', 'Sundarban', null, '99'), $this->boss));
        $this->refused('deliveries.errors.no_fee', fn () => $this->svc()->addExpenseForCourierFee($this->delivery('pending', 'courier'), $cash->id, $this->boss));
        $this->refused('deliveries.errors.no_fee', fn () => $this->svc()->addExpenseForCourierFee($this->delivery(), $cash->id, $this->boss));
        $this->assertSame(1, Expense::count());
    }

    // 11
    public function test_status_logs_are_permanent_and_no_write_route_exists(): void
    {
        $this->delivery();
        $log = DeliveryStatusLog::sole();
        foreach ([fn () => $log->update(['to_status' => 'x']), fn () => $log->delete(), fn () => DeliveryStatusLog::query()->delete()] as $write) {
            try {
                $write();
                $this->fail('write must be refused');
            } catch (LogicException) {
            }
        }
        $this->assertSame('pending', DeliveryStatusLog::sole()->to_status);
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^(deliveries|trips)#', $route->uri())) {
                $this->assertSame(['GET', 'HEAD'], $route->methods());
            }
        }
    }

    // 13
    public function test_pages_and_buttons_follow_permissions(): void
    {
        $delivery = $this->delivery('packed');
        $invoiceNo = $delivery->invoice->invoice_no;
        $viewer = $this->userWith(['delivery.view', 'trip.view', 'invoice.view']);
        $this->actingAs($viewer)->get('/deliveries')->assertOk()->assertDontSee('/deliveries/create');
        $this->get('/deliveries/'.$delivery->id)->assertOk()->assertDontSee('wire:click="move', false)->assertDontSee("open('cancel')", false);
        $this->get('/deliveries/create')->assertForbidden();
        $this->get('/trips/create')->assertForbidden();
        $this->get('/invoices/'.$invoiceNo)->assertOk()->assertSee(__('deliveries.status.packed'));
        $this->forbidden(fn () => $this->trips()->create(new TripData('2026-12-20', null, 'Karim'), [], $viewer));

        $none = $this->userWith(['invoice.view']);
        foreach (['/deliveries', '/deliveries/'.$delivery->id, '/trips'] as $page) {
            $this->actingAs($none)->get($page)->assertForbidden();
        }
        $this->get('/invoices/'.$this->invoice()->invoice_no)->assertDontSee('/deliveries');
        $this->actingAs($this->boss)->get('/invoices/'.$this->invoice()->invoice_no)->assertSee('/deliveries/create?invoice=');
    }

    public function test_office_screens_create_edit_cancel_and_book_the_fee(): void
    {
        $invoice = $this->invoice();
        Livewire::withQueryParams(['invoice' => $invoice->id])->test(D\Form::class)->assertSet('invoiceId', $invoice->id)
            ->set('method', 'courier')->call('save')->assertHasErrors('courierName')
            ->set('courierName', 'SA Paribahan')->assertHasNoErrors()->set('courierFee', '১২০')->call('save')->assertRedirect('/deliveries/1');
        $this->assertSame('120.00', (string) Delivery::sole()->courier_fee);
        Livewire::test(D\Form::class)->set('invoiceNo', $invoice->invoice_no)->call('findInvoice')->assertHasErrors('invoiceNo')->assertSet('invoiceId', 0);

        $page = Livewire::test(D\Show::class, ['delivery' => '1'])->assertSee('120.00');
        $page->call('open', 'edit')->assertSet('courierName', 'SA Paribahan')->set('trackingNo', 'TRK1')->call('saveDetails')->assertSet('dialog', '')->assertSee('TRK1');
        $page->call('open', 'expense')->call('addExpense')->assertHasNoErrors()->assertSee('EXP-000001')->assertDontSee("open('expense')", false);
        $page->call('move', 'cancelled');
        $this->assertSame('pending', Delivery::sole()->status); // never without the dialog
        $page->call('open', 'cancel')->call('confirmCancel')->assertHasErrors('reason')->set('reason', 'Wrong address')->call('confirmCancel')->assertSee('Wrong address');
        $this->get('/deliveries?method=courier&status=cancelled')->assertSee($invoice->invoice_no);
        $this->get('/deliveries?status=packed')->assertDontSee($invoice->invoice_no);
    }

    public function test_trip_screens_create_start_and_complete(): void
    {
        $a = $this->delivery('packed', 'own', 'Alpha');
        $b = $this->delivery('packed', 'own', 'Beta');
        Livewire::test(T\Form::class)->assertSee('Alpha')->call('save')->assertHasErrors('driverName')
            ->set('driverUserId', (string) $this->boss->id)->set('picked', [(string) $a->id])->call('save')->assertHasNoErrors()->assertRedirect('/trips/TRIP-000001');
        $page = Livewire::test(T\Show::class, ['trip' => 'TRIP-000001'])->set('adding', true)->assertSee('Beta')
            ->set('picked', [(string) $b->id])->call('addPicked')->assertSet('adding', false)
            ->call('removeDelivery', $a->id)->assertDontSee('Alpha')->call('start')->assertHasNoErrors();
        $page->call('complete')->assertHasErrors('form');
        $this->svc()->changeStatus($b, 'delivered', $this->boss);
        $page->call('complete')->assertHasNoErrors();
        $this->get('/trips?status=completed')->assertSee('TRIP-000001');
        $this->get('/trips/TRIP-000001/print')->assertSee('Beta')->assertSee(__('deliveries.fields.signature'));
    }

    public function test_the_method_is_locked_after_packing_or_on_a_trip(): void
    {
        $delivery = $this->delivery();
        $this->assertSame('pickup', $this->svc()->updateDetails($delivery, new DeliveryData('pickup'), $this->boss)->method);
        $this->refused('deliveries.errors.method_locked', fn () => $this->svc()->updateDetails($this->delivery('packed'), new DeliveryData('pickup'), $this->boss));
        $this->trip([$planned = $this->delivery()]);
        $this->refused('deliveries.errors.method_locked', fn () => $this->svc()->updateDetails($planned, new DeliveryData('pickup'), $this->boss));
    }

    public function test_both_languages_have_the_same_keys(): void
    {
        $keys = fn (string $l) => array_keys(Arr::dot(require lang_path("$l/deliveries.php")));
        $this->assertSame($keys('en'), $keys('bn'));
    }
}
