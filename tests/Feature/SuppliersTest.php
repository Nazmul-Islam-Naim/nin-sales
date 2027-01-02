<?php

namespace Tests\Feature;

use App\Domain\Retailers\LedgerEntry;
use App\Domain\Suppliers\SupplierBalance;
use App\Domain\Suppliers\SupplierBalanceSource;
use App\Domain\Suppliers\SupplierBalanceSourceRegistry;
use App\Domain\Suppliers\SupplierOpeningDueSource;
use App\Domain\Suppliers\SupplierRuleException;
use App\Domain\Suppliers\SupplierService;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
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

/** Stand-in for the purchase (debit), supplier payment and supplier return (credit) sources of later specs. */
class FakeSupplierSource implements SupplierBalanceSource
{
    public function __construct(private string $debit, private string $credit, private string $kind = 'paid', private bool $activity = true) {}

    public function kind(): string
    {
        return $this->kind;
    }

    public function totals(array $ids): array
    {
        return array_fill_keys($ids, ['debit' => $this->debit, 'credit' => $this->credit]);
    }

    public function hasActivity(int $supplierId): bool
    {
        return $this->activity;
    }

    public function entries(int $supplierId, Carbon $from, Carbon $to): iterable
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

class SuppliersTest extends TestCase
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

    private function editor(): User
    {
        return $this->userWith(['supplier.view', 'supplier.update']);
    }

    private function svc(): SupplierService
    {
        return app(SupplierService::class);
    }

    private function supplier(array $over = []): Supplier
    {
        return $this->svc()->create(array_merge(['name' => 'Acme Traders', 'opening_due' => '0'], $over), $this->editor());
    }

    private function bal(Supplier $s): array
    {
        return app(SupplierBalance::class)->for([$s->id])[$s->id];
    }

    public function test_create_generates_codes_and_rejects_duplicate_name(): void
    {
        $a = $this->supplier(['name' => '  Acme Traders ']);
        $b = $this->supplier(['name' => 'Beta', 'phone' => '+88 017-1111-1111']);
        $this->assertSame('S-000001', $a->code);
        $this->assertSame('S-000002', $b->code);
        $this->assertSame('Acme Traders', $a->name);
        $this->assertSame('01711111111', $b->phone);

        app('translator')->addLines(['suppliers.errors.name_taken' => 'Name used by :name'], 'en'); // real text lives in lang/ (frontend)
        try {
            $this->supplier(['name' => ' ACME traders']);
            $this->fail('duplicate accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Acme Traders', $e->errors()['name'][0]);
        }

        $a->delete(); // soft-deleted name stays reserved and the code is never reused
        $this->assertSame('S-000003', $this->supplier(['name' => 'Gamma'])->code);
        $this->expectException(ValidationException::class);
        $this->supplier(['name' => 'acme traders']);
    }

    public function test_balance_with_opening_due_only_and_advance(): void
    {
        $this->assertSame('1200.50', $this->bal($this->supplier(['opening_due' => '1200.50']))['due']);
        $adv = $this->bal($this->supplier(['name' => 'B', 'opening_due' => '-300']));
        $this->assertSame('-300.00', $adv['due']); // negative = advance with the supplier
        $this->assertSame('-300.00', $adv['opening_due']);
    }

    public function test_balance_sums_fake_sources_with_payable_sign(): void
    {
        $s = $this->supplier(['opening_due' => '100']);
        $reg = app(SupplierBalanceSourceRegistry::class);
        $reg->register(new FakeSupplierSource('5000.00', '0.00', 'purchased'));
        $reg->register(new FakeSupplierSource('0.00', '2000.00', 'paid'));
        $reg->register(new FakeSupplierSource('0.00', '500.00', 'returned'));

        $b = $this->bal($s);
        $this->assertSame('5000.00', $b['purchased']);
        $this->assertSame('2000.00', $b['paid']);
        $this->assertSame('500.00', $b['returned']);
        $this->assertSame('2600.00', $b['due']); // 100 + 5000 - 2000 - 500, positive = payable

        $over = $this->supplier(['name' => 'Over', 'opening_due' => '-9000']);
        $this->assertSame('-6500.00', $this->bal($over)['due']); // still an advance
    }

    public function test_ledger_closing_equals_balance_and_hides_void(): void
    {
        $s = $this->supplier(['opening_due' => '500']);
        $s->update(['opening_date' => '2026-01-01']);
        app(SupplierBalanceSourceRegistry::class)->register(new FakeSupplierSource('1000.00', '0.00', 'purchased'));
        $svc = app(SupplierBalance::class);

        $l = $svc->ledger($s, Carbon::parse('2026-02-01'), Carbon::parse('2026-12-31'));
        $this->assertSame('500.00', $l['opening']);
        $this->assertCount(1, $l['rows']);
        $this->assertSame('1500.00', $l['rows'][0]['running']);
        $this->assertSame($this->bal($s)['due'], $l['closing']);

        $withVoid = $svc->ledger($s, Carbon::parse('2026-02-01'), Carbon::parse('2026-12-31'), true);
        $this->assertCount(2, $withVoid['rows']);
        $this->assertSame('1500.00', $withVoid['closing']);
    }

    public function test_every_registered_source_runs_entries(): void
    {
        $s = $this->supplier(['opening_due' => '50']);
        app(SupplierBalanceSourceRegistry::class)->register(new FakeSupplierSource('10.00', '0.00'));
        $sources = app(SupplierBalanceSourceRegistry::class)->all();
        $this->assertCount(5, $sources); // opening due, purchase and payment (spec 010), debit note (spec 018), fake
        foreach ($sources as $src) {
            $rows = iterator_to_array($src->entries($s->id, Carbon::parse('2000-01-01'), Carbon::parse('2099-01-01')), false);
            $this->assertContainsOnlyInstancesOf(LedgerEntry::class, $rows);
            if ($src instanceof SupplierOpeningDueSource || $src instanceof FakeSupplierSource) {
                $this->assertNotEmpty($rows); // purchase, payment and debit note sources have no rows for this supplier
            }
        }
    }

    public function test_list_query_count_is_constant(): void
    {
        app(SupplierBalanceSourceRegistry::class)->register(new FakeSupplierSource('10.00', '0.00'));
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->svc()->search([], 50);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $this->supplier();
        $few = $count();
        foreach (range(2, 30) as $i) {
            $this->supplier(['name' => "S$i"]);
        }
        $this->assertSame($few, $count());
        $this->assertCount(30, $this->svc()->search([], 50)->items());
    }

    public function test_search_filters_and_due_sort(): void
    {
        $a = $this->supplier(['name' => 'Alpha', 'phone' => '01711111111', 'opening_due' => '100']);
        $b = $this->supplier(['name' => 'Beta', 'phone' => '01722222222', 'opening_due' => '300']);
        $c = $this->supplier(['name' => 'Gamma', 'opening_due' => '-20']);

        $ids = fn (array $f) => collect($this->svc()->search($f)->items())->pluck('id')->all();
        $this->assertSame([$b->id, $a->id, $c->id], $ids(['sort' => 'due', 'dir' => 'desc']));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $ids(['has_due' => true]));
        $this->assertSame([$b->id], $ids(['q' => '0172']));
        $this->assertSame([$c->id], $ids(['q' => 'S-000003']));
        $b->update(['is_active' => false]);
        $this->assertCount(2, $this->svc()->search(['active' => true])->items());
    }

    public function test_opening_due_change_needs_reason_and_is_audited_atomically(): void
    {
        $s = $this->supplier(['opening_due' => '100']);
        try {
            $this->svc()->update($s, ['opening_due' => '250'], '  ', $this->editor());
            $this->fail('no reason accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('opening_due_reason', $e->errors());
        }
        $this->assertSame('100.00', (string) $s->fresh()->opening_due);
        $this->assertSame(0, AuditLog::where('action', 'opening_due.changed')->count());

        $this->svc()->update($s, ['opening_due' => '250'], 'Ledger book correction', $this->editor());
        $log = AuditLog::where('action', 'opening_due.changed')->firstOrFail();
        $this->assertSame('100.00', $log->old_values['opening_due']);
        $this->assertSame('250.00', $log->new_values['opening_due']);
        $this->assertSame('Ledger book correction', $log->reason);
        $this->assertSame('supplier', $log->entity_type);

        // other field changes need no reason
        $this->svc()->update($s, ['address' => 'Dhaka'], null, $this->editor());
        $this->assertSame(1, AuditLog::where('action', 'supplier.updated')->count());
    }

    public function test_write_needs_update_permission(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->svc()->create(['name' => 'X'], $this->userWith(['supplier.view']));
    }

    public function test_delete_blocked_by_activity_but_deactivate_and_picker_work(): void
    {
        $s = $this->supplier();
        app(SupplierBalanceSourceRegistry::class)->register(new FakeSupplierSource('10.00', '0.00'));

        try {
            $this->svc()->delete($s, $this->editor());
            $this->fail('deleted with activity');
        } catch (SupplierRuleException $e) {
            $this->assertSame('suppliers.errors.has_activity', $e->getMessage());
        }
        $this->assertNotNull(Supplier::find($s->id));

        $this->assertCount(1, $this->svc()->picker('Acme'));
        $this->svc()->setActive($s, false, $this->editor());
        $this->assertFalse($s->fresh()->is_active);
        $this->assertCount(0, $this->svc()->picker('Acme'));
        $this->svc()->setActive($s, true, $this->editor());
        $this->assertCount(1, $this->svc()->picker('Acme'));

        $free = $this->supplier(['name' => 'Free']);
        $svc = new SupplierService(app(AuditService::class), app(SupplierBalance::class), new class extends SupplierBalanceSourceRegistry
        {
            public function all(): array
            {
                return [];
            }
        });
        $svc->delete($free, $this->editor());
        $this->assertSoftDeleted('suppliers', ['id' => $free->id]);
        $this->assertSame(1, AuditLog::where('action', 'supplier.deleted')->count());
        $this->assertCount(0, $this->svc()->picker('Free'));
    }

    public function test_similar_name_warns_but_saves(): void
    {
        $first = $this->supplier(['name' => 'Acme  Traders']);

        $this->assertSame($first->id, $this->svc()->similarHint('acmetraders')->id);
        $this->assertSame($first->id, $this->svc()->similarHint('ACME TRADERS')->id);
        $this->assertNull($this->svc()->similarHint('acme  traders'), 'exact match is a rejection, not a hint');
        $this->assertNull($this->svc()->similarHint('acmetraders', $first->id));
        $this->assertNull($this->svc()->similarHint('Different'));

        $this->assertNotNull($this->supplier(['name' => 'AcmeTraders'])->id);
    }

    public function test_routes_require_permissions(): void
    {
        $this->assertTrue(Route::has('suppliers.index') && Route::has('suppliers.create') && Route::has('suppliers.edit') && Route::has('suppliers.show'));
        $none = $this->userWith(['product.view']);
        $viewer = $this->userWith(['supplier.view']);
        $s = $this->supplier();

        foreach (['/suppliers', '/suppliers/create', "/suppliers/{$s->id}/edit", "/suppliers/{$s->id}"] as $url) {
            $this->actingAs($none)->get($url)->assertForbidden();
        }
        foreach (['/suppliers/create', "/suppliers/{$s->id}/edit"] as $url) {
            $this->actingAs($viewer)->get($url)->assertForbidden();
        }
    }

    public function test_guest_is_redirected(): void
    {
        $this->get('/suppliers')->assertRedirect('/login');
    }
}
