<?php

namespace Tests\Feature;

use App\Domain\Retailers\AreaService;
use App\Domain\Retailers\BalanceSource;
use App\Domain\Retailers\BalanceSourceRegistry;
use App\Domain\Retailers\LedgerEntry;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Retailers\RetailerRuleException;
use App\Domain\Retailers\RetailerService;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Stand-in for the invoice (debit), payment and credit note (credit) sources of later specs. */
class FakeSource implements BalanceSource
{
    public int $calls = 0;

    public function __construct(private string $debit, private string $credit, private string $kind = 'paid', private bool $activity = true) {}

    public function kind(): string
    {
        return $this->kind;
    }

    public function totals(array $ids): array
    {
        $this->calls++;

        return array_fill_keys($ids, ['debit' => $this->debit, 'credit' => $this->credit]);
    }

    public function hasActivity(int $retailerId): bool
    {
        return $this->activity;
    }

    public function entries(int $retailerId, Carbon $from, Carbon $to): iterable
    {
        $d = Carbon::parse('2026-03-10');
        if ($d->between($from, $to)) {
            yield new LedgerEntry($d, $d->copy(), 'fake', $this->debit, $this->credit, 'fake', 1);
        }
        $v = Carbon::parse('2026-03-11');
        if ($v->between($from, $to)) {
            yield new LedgerEntry($v, $v->copy(), 'void', '999.00', '0.00', 'fake', 2, true);
        }
    }
}

class RetailersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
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

    private function editor(bool $limit = true): User
    {
        return $this->userWith(array_merge(['retailer.view', 'retailer.update'], $limit ? ['retailer.credit_limit'] : []));
    }

    private function svc(): RetailerService
    {
        return app(RetailerService::class);
    }

    private function data(array $over = []): array
    {
        return array_merge(['shop_name' => 'Rahim Store', 'phone' => '01711111111', 'credit_limit' => '5000', 'opening_due' => '0'], $over);
    }

    private function retailer(array $over = []): Retailer
    {
        return $this->svc()->create($this->data($over), $this->editor());
    }

    private function bal(Retailer $r): array
    {
        return app(RetailerBalance::class)->for([$r->id])[$r->id];
    }

    public function test_create_generates_code_and_normalises_phone_and_rejects_duplicate(): void
    {
        $a = $this->retailer(['phone' => '+88 017-1111-1111']);
        app('translator')->addLines(['retailers.errors.phone_taken' => 'Phone used by :name'], 'en'); // real text lives in lang/ (frontend)
        $b = $this->retailer(['shop_name' => 'Karim', 'phone' => '০১৭২২২২২২২২']);
        $this->assertSame('R-000001', $a->code);
        $this->assertSame('R-000002', $b->code);
        $this->assertSame('01711111111', $a->phone);
        $this->assertSame('01722222222', $b->phone);

        try {
            $this->svc()->create($this->data(['shop_name' => 'Other', 'phone' => '8801711111111']), $this->editor());
            $this->fail('duplicate phone accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Rahim Store', $e->errors()['phone'][0]);
        }

        $a->delete(); // soft-deleted code is never reused
        $this->assertSame('R-000003', $this->retailer(['shop_name' => 'C', 'phone' => '01733333333'])->code);
    }

    public function test_balance_with_opening_due_only(): void
    {
        $r = $this->retailer(['opening_due' => '1200.50', 'credit_limit' => '1000']);
        $this->assertSame('1200.50', $this->bal($r)['due']);
        $this->assertTrue($this->bal($r)['over_limit']);
        $this->assertSame('-200.50', $this->bal($r)['available_credit']);

        $adv = $this->retailer(['shop_name' => 'B', 'phone' => '01722222222', 'opening_due' => '-300', 'credit_limit' => '0']);
        $b = $this->bal($adv);
        $this->assertSame('-300.00', $b['due']);
        $this->assertFalse($b['over_limit']);

        $zero = $this->retailer(['shop_name' => 'C', 'phone' => '01733333333', 'opening_due' => '10', 'credit_limit' => '0']);
        $this->assertTrue($this->bal($zero)['over_limit']); // limit 0 with positive due
        $none = $this->retailer(['shop_name' => 'D', 'phone' => '01744444444', 'opening_due' => '0', 'credit_limit' => '0']);
        $this->assertFalse($this->bal($none)['over_limit']);
    }

    public function test_balance_sums_fake_sources(): void
    {
        $r = $this->retailer(['opening_due' => '500']);
        $reg = app(BalanceSourceRegistry::class);
        $reg->register(new FakeSource('1000.00', '0.00', 'invoiced'));
        $reg->register(new FakeSource('0.00', '400.00', 'paid'));
        $reg->register(new FakeSource('0.00', '100.00', 'credited'));

        $b = $this->bal($r);
        $this->assertSame('1000.00', $b['invoiced']);
        $this->assertSame('400.00', $b['paid']);
        $this->assertSame('100.00', $b['credited']);
        $this->assertSame('1000.00', $b['due']); // 500 + 1000 - 400 - 100
        $this->assertSame('4000.00', $b['available_credit']);
    }

    public function test_ledger_running_balance_matches_balance_and_hides_void(): void
    {
        $r = $this->retailer(['opening_due' => '500']);
        $r->update(['opening_date' => '2026-01-01']);
        app(BalanceSourceRegistry::class)->register(new FakeSource('1000.00', '0.00', 'invoiced'));

        $l = app(RetailerBalance::class)->ledger($r, Carbon::parse('2026-02-01'), Carbon::parse('2026-12-31'));
        $this->assertSame('500.00', $l['opening']);
        $this->assertCount(1, $l['rows']);
        $this->assertSame('1500.00', $l['rows'][0]['running']);
        $this->assertSame('1500.00', $l['closing']);
        $this->assertSame($this->bal($r)['due'], $l['closing']);

        $withVoid = app(RetailerBalance::class)->ledger($r, Carbon::parse('2026-02-01'), Carbon::parse('2026-12-31'), true);
        $this->assertCount(2, $withVoid['rows']);
        $this->assertSame('1500.00', $withVoid['closing']); // void never moves the balance
    }

    public function test_every_registered_source_runs_entries(): void
    {
        $r = $this->retailer(['opening_due' => '50']);
        app(BalanceSourceRegistry::class)->register(new FakeSource('10.00', '0.00'));
        foreach (app(BalanceSourceRegistry::class)->all() as $s) {
            $rows = iterator_to_array($s->entries($r->id, Carbon::parse('2000-01-01'), Carbon::parse('2099-01-01')), false);
            $this->assertContainsOnlyInstancesOf(LedgerEntry::class, $rows);
            $s instanceof \App\Domain\Invoices\InvoiceSource || $s instanceof \App\Domain\Payments\PaymentSource || $s instanceof \App\Domain\CreditNotes\CreditNoteSource || $this->assertNotEmpty($rows); // specs 012/013/014: no invoice, payment or credit note yet => no rows
        }
    }

    public function test_list_query_count_is_constant(): void
    {
        app(BalanceSourceRegistry::class)->register(new FakeSource('10.00', '0.00'));
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->svc()->search([], 50);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $this->retailer();
        $few = $count();
        foreach (range(2, 30) as $i) {
            $this->retailer(['shop_name' => "S$i", 'phone' => sprintf('0171%07d', $i)]);
        }
        $this->assertSame($few, $count());
        $this->assertCount(30, $this->svc()->search([], 50)->items());
    }

    public function test_search_filters_and_due_sort(): void
    {
        $a = $this->retailer(['shop_name' => 'Alpha', 'phone' => '01711111111', 'opening_due' => '100', 'credit_limit' => '50']);
        $b = $this->retailer(['shop_name' => 'Beta', 'phone' => '01722222222', 'opening_due' => '300', 'credit_limit' => '1000']);
        $c = $this->retailer(['shop_name' => 'Gamma', 'phone' => '01733333333', 'opening_due' => '-20']);

        $this->assertSame([$b->id, $a->id, $c->id], collect($this->svc()->search(['sort' => 'due', 'dir' => 'desc'])->items())->pluck('id')->all());
        $this->assertSame([$a->id, $b->id], collect($this->svc()->search(['has_due' => true])->items())->pluck('id')->sort()->values()->all());
        $this->assertSame([$a->id], collect($this->svc()->search(['over_limit' => true])->items())->pluck('id')->all());
        $this->assertSame([$b->id], collect($this->svc()->search(['q' => '0172'])->items())->pluck('id')->all());
        $b->update(['is_active' => false]);
        $this->assertCount(2, $this->svc()->search(['active' => true])->items());
    }

    public function test_credit_limit_needs_permission_and_is_audited(): void
    {
        $r = $this->retailer();
        $plain = $this->editor(false);

        try {
            $this->svc()->update($r, ['credit_limit' => '9999'], null, $plain);
            $this->fail('forged limit accepted');
        } catch (AuthorizationException) {
        }
        $this->assertSame('5000.00', (string) $r->fresh()->credit_limit);

        // same limit, other fields: allowed without the permission
        $this->svc()->update($r, ['shop_name' => 'Renamed', 'credit_limit' => '5000'], null, $plain);
        $this->assertSame('Renamed', $r->fresh()->shop_name);

        // create without the permission forces 0
        $c = $this->svc()->create($this->data(['phone' => '01755555555', 'credit_limit' => '777']), $plain);
        $this->assertSame('0.00', (string) $c->credit_limit);

        $this->svc()->update($r, ['credit_limit' => '9000'], null, $this->editor());
        $log = AuditLog::where('action', 'credit_limit.changed')->latest('id')->firstOrFail();
        $this->assertSame('5000.00', $log->old_values['credit_limit']);
        $this->assertSame('9000.00', $log->new_values['credit_limit']);
        $this->assertSame('retailer', $log->entity_type);
    }

    public function test_opening_due_change_needs_reason_and_is_audited_atomically(): void
    {
        $r = $this->retailer(['opening_due' => '100']);
        try {
            $this->svc()->update($r, ['opening_due' => '250'], '  ', $this->editor());
            $this->fail('no reason accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('opening_due_reason', $e->errors());
        }
        $this->assertSame('100.00', (string) $r->fresh()->opening_due);
        $this->assertSame(0, AuditLog::where('action', 'opening_due.changed')->count());

        $this->svc()->update($r, ['opening_due' => '250'], 'Ledger book correction', $this->editor());
        $log = AuditLog::where('action', 'opening_due.changed')->firstOrFail();
        $this->assertSame('100.00', $log->old_values['opening_due']);
        $this->assertSame('250.00', $log->new_values['opening_due']);
        $this->assertSame('Ledger book correction', $log->reason);
    }

    public function test_delete_blocked_by_activity_but_deactivate_and_picker_work(): void
    {
        $r = $this->retailer();
        $reg = app(BalanceSourceRegistry::class);
        $reg->register($fake = new FakeSource('10.00', '0.00'));

        try {
            $this->svc()->delete($r, $this->editor());
            $this->fail('deleted with activity');
        } catch (RetailerRuleException $e) {
            $this->assertSame('retailers.errors.has_activity', $e->getMessage());
        }
        $this->assertNotNull(Retailer::find($r->id));

        $this->assertCount(1, $this->svc()->picker('Rahim'));
        $this->svc()->setActive($r, false, $this->editor());
        $this->assertFalse($r->fresh()->is_active);
        $this->assertCount(0, $this->svc()->picker('Rahim'));
        $this->svc()->setActive($r, true, $this->editor());
        $this->assertCount(1, $this->svc()->picker('Rahim'));

        $free = $this->retailer(['shop_name' => 'Free', 'phone' => '01766666666']);
        // the fake is still registered, so build a service over an empty registry for the no-activity case
        $svc = new RetailerService(app(AuditService::class), app(RetailerBalance::class), new class extends BalanceSourceRegistry
        {
            public function all(): array
            {
                return [];
            }
        });
        $svc->delete($free, $this->editor());
        $this->assertSoftDeleted('retailers', ['id' => $free->id]);
        $this->assertSame(1, AuditLog::where('action', 'retailer.deleted')->count());
        $this->assertCount(0, $this->svc()->picker('Free'));
    }

    public function test_area_in_use_cannot_be_deleted(): void
    {
        $areas = app(AreaService::class);
        $u = $this->editor();
        $used = $areas->create('Mirpur', $u);
        $unused = $areas->create('Uttara', $u);
        $this->retailer(['area_id' => $used->id]);

        try {
            $areas->delete($used, $u);
            $this->fail('used area deleted');
        } catch (RetailerRuleException $e) {
            $this->assertSame('retailers.errors.area_in_use', $e->getMessage());
        }
        $areas->delete($unused, $u);
        $this->assertSoftDeleted('areas', ['id' => $unused->id]);

        $this->expectException(ValidationException::class); // unique name
        $areas->create('Mirpur', $u);
    }

    public function test_area_rename_audits(): void
    {
        $u = $this->editor();
        $a = app(AreaService::class)->create('Old', $u);
        app(AreaService::class)->rename($a, 'New', $u);
        $this->assertSame('New', Area::find($a->id)->name);
        $this->assertSame(1, AuditLog::where('action', 'area.updated')->count());
    }

    public function test_duplicate_name_same_area_warns_but_saves(): void
    {
        $area = app(AreaService::class)->create('Mirpur', $this->editor());
        $first = $this->retailer(['shop_name' => 'Rahim  Store', 'area_id' => $area->id]);

        $hint = $this->svc()->duplicateHint(' rahim store ', $area->id);
        $this->assertSame($first->id, $hint->id);
        $this->assertNull($this->svc()->duplicateHint('rahim store', null));
        $this->assertNull($this->svc()->duplicateHint('rahim store', $area->id, $first->id));

        $second = $this->retailer(['shop_name' => 'rahim store', 'phone' => '01799999999', 'area_id' => $area->id]);
        $this->assertNotNull($second->id);
    }

    public function test_routes_require_permissions(): void
    {
        $this->assertTrue(Route::has('retailers.index') && Route::has('retailers.create') && Route::has('retailers.edit') && Route::has('retailers.show'));
        $none = $this->userWith(['product.view']);
        $viewer = $this->userWith(['retailer.view']);
        $r = $this->retailer();

        foreach (['/retailers', '/retailers/create', "/retailers/{$r->id}/edit", "/retailers/{$r->id}"] as $url) {
            $this->actingAs($none)->get($url)->assertForbidden();
        }
        foreach (['/retailers/create', "/retailers/{$r->id}/edit"] as $url) {
            $this->actingAs($viewer)->get($url)->assertForbidden();
        }
    }

    public function test_guest_is_redirected(): void
    {
        $this->get('/retailers')->assertRedirect('/login');
    }
}
