<?php

namespace Tests\Feature;

use App\Domain\Purchases\PurchaseData;
use App\Domain\Purchases\PurchaseRuleException;
use App\Domain\Purchases\PurchaseService;
use App\Domain\Purchases\StockMovementWriter;
use App\Domain\Products\ProductUsage;
use App\Domain\Stock\DamageService;
use App\Domain\Stock\InsufficientStock;
use App\Domain\Stock\StockCountService;
use App\Domain\Stock\StockMovementQuery;
use App\Domain\Stock\StockQuery;
use App\Domain\Stock\StockRuleException;
use App\Domain\Stock\StockWriter;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Damage;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\StockCount;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use LogicException;
use Tests\TestCase;

/** SQLite ignores FOR UPDATE; this grammar leaves a visible marker so the test can see where a lock was requested. */
class LockMarkingGrammar extends SQLiteGrammar
{
    protected function compileLock(\Illuminate\Database\Query\Builder $query, $value)
    {
        return $value ? ' /* LOCK-FOR-UPDATE */' : '';
    }
}

class StockTest extends TestCase
{
    use DatabaseMigrations; // not RefreshDatabase: the transaction-required rule needs a real level-0 connection

    private StockWriter $w;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->w = app(StockWriter::class);
        $this->boss = $this->userWith(['stock.view', 'stock.adjust', 'damage.create', 'product.view_cost', 'purchase.create', 'purchase.void', 'purchase.view']);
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

    private function product(string $sku = 'P1', string $min = '0', bool $expiry = false): Product
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => $sku, 'name_en' => $sku, 'category_id' => $cat->id, 'track_expiry' => $expiry, 'min_stock' => $min]);
        $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
        $p->units()->create(['unit_name' => 'Carton', 'qty_in_base' => 12, 'is_base' => false, 'mrp' => 120, 'wholesale_price' => 100]);

        return $p;
    }

    private function recv(Product $p, string $qty, ?string $exp = null, string $cost = '5', string $type = 'opening'): StockLot
    {
        return DB::transaction(fn () => $this->w->receive($p, $qty, $exp, $type, null, $cost));
    }

    private function issue(Product $p, string $qty, bool $neg = false, ?StockLot $lot = null): array
    {
        return DB::transaction(fn () => $this->w->issue($p, $qty, 'sale', null, null, $neg, $lot));
    }

    private function stock(Product $p): string
    {
        return $this->w->currentStock($p);
    }

    private function q(StockLot $l): string
    {
        return (string) $l->fresh()->quantity;
    }

    // 1
    public function test_increase_creates_then_tops_up_the_lot_with_one_positive_movement_each(): void
    {
        $p = $this->product();
        $a = $this->recv($p, '10', '2027-01-01');
        $b = $this->recv($p, '5', '2027-01-01');
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, StockLot::count());
        $this->assertSame('15.000', $this->q($a));
        $this->assertSame('15.000', $this->stock($p));
        $this->assertSame(2, StockMovement::count());
        $m = StockMovement::orderBy('id')->first();
        $this->assertSame('10.000', (string) $m->quantity);
        $this->assertSame($a->id, $m->stock_lot_id);
        $this->assertSame($this->boss->id, $m->created_by);
        $this->recv($p, '1', '2027-02-01');
        $this->assertSame(2, StockLot::count());
        $this->assertSame('16.000', $this->stock($p));
    }

    // 2
    public function test_decrease_is_fefo_with_no_expiry_lots_last_and_oldest_first(): void
    {
        $p = $this->product();
        $noExpiryOld = StockLot::create(['product_id' => $p->id, 'expiry_date' => null, 'quantity' => 4, 'unit_cost' => 1]);
        $noExpiryNew = StockLot::create(['product_id' => $p->id, 'expiry_date' => null, 'quantity' => 4, 'unit_cost' => 1]);
        $late = $this->recv($p, '5', '2027-06-01');
        $early = $this->recv($p, '3', '2027-01-01');

        $order = $this->w->lotsFor($p)->pluck('id')->all();
        $this->assertSame([$early->id, $late->id, $noExpiryOld->id, $noExpiryNew->id], $order);

        DB::transaction(fn () => $this->w->issue($p, '9', 'sale', null));
        $this->assertSame('0.000', $this->q($early));
        $this->assertSame('0.000', $this->q($late)); // 3 from early, 5 from late, 1 from the oldest no-expiry
        $this->assertSame('3.000', $this->q($noExpiryOld));
        $this->assertSame('4.000', $this->q($noExpiryNew));
        $sales = StockMovement::where('type', 'sale')->orderBy('id')->get();
        $this->assertCount(3, $sales); // one movement per lot touched
        $this->assertSame(['-3.000', '-5.000', '-1.000'], $sales->map(fn ($m) => (string) $m->quantity)->all());
    }

    // 3
    public function test_insufficient_stock_throws_and_changes_nothing_but_allow_negative_notes_it(): void
    {
        $p = $this->product('Soap');
        $lot = $this->recv($p, '5', '2027-01-01');
        $moves = StockMovement::count();
        try {
            $this->issue($p, '8');
            $this->fail('InsufficientStock expected');
        } catch (InsufficientStock $e) {
            $this->assertSame('stock.errors.insufficient', $e->getMessage());
            $this->assertSame('3.000', $e->short);
            $this->assertSame('Soap', $e->params['product']);
        }
        $this->assertSame('5.000', $this->q($lot));
        $this->assertSame($moves, StockMovement::count());

        $this->issue($p, '8', true);
        $this->assertSame('-3.000', $this->stock($p));
        $neg = StockMovement::where('type', 'sale')->where('quantity', '-3.000')->first();
        $this->assertNotNull($neg);
        $this->assertStringContainsString('allowed negative', $neg->note);
    }

    // 4: SQLite cannot run two requests in parallel, so the proof is that the lots are read with FOR UPDATE inside the transaction before any write.
    public function test_lots_are_locked_for_update_before_they_are_changed(): void
    {
        $p = $this->product();
        $this->recv($p, '5', '2027-01-01');
        $conn = DB::connection();
        $conn->setQueryGrammar(new LockMarkingGrammar($conn));
        $conn->enableQueryLog();
        $this->issue($p, '2');
        $log = collect($conn->getQueryLog())->pluck('query');
        $lock = $log->search(fn ($q) => str_contains($q, 'from "stock_lots"') && str_contains($q, 'LOCK-FOR-UPDATE'));
        $write = $log->search(fn ($q) => str_starts_with($q, 'update "stock_lots"'));
        $this->assertIsInt($lock);
        $this->assertIsInt($write);
        $this->assertLessThan($write, $lock);
    }

    // 5
    public function test_writer_outside_a_transaction_throws(): void
    {
        $p = $this->product();
        $this->assertSame(0, DB::transactionLevel());
        foreach ([
            fn () => $this->w->receive($p, '1', null, 'opening', null, '1'),
            fn () => $this->w->issue($p, '1', 'sale', null),
            fn () => $this->w->increase($p->units()->first(), '1', null, new \App\Models\PurchaseItem),
        ] as $call) {
            try {
                $call();
                $this->fail('LogicException expected');
            } catch (LogicException $e) {
                $this->assertStringContainsString('transaction', $e->getMessage());
            }
        }
        $this->assertSame(0, StockMovement::count());
    }

    // 6
    public function test_movements_cannot_be_updated_or_deleted_and_no_route_writes_them(): void
    {
        $p = $this->product();
        $this->recv($p, '5');
        $m = StockMovement::first();
        foreach ([fn () => $m->update(['note' => 'x']), fn () => $m->delete(), fn () => $m->forceDelete(), fn () => StockMovement::query()->update(['note' => 'x']), fn () => StockMovement::query()->delete(), function () use ($m) {
            $m->note = 'y';
            $m->save();
        }] as $f) {
            try {
                $f();
                $this->fail('LogicException expected');
            } catch (LogicException) {
            }
        }
        $this->assertNull(StockMovement::first()->note);
        $writes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'stock') && array_diff($r->methods(), ['GET', 'HEAD']));
        $this->assertCount(0, $writes);
    }

    // 7
    public function test_count_row_stores_system_qty_and_adjust_makes_one_movement_audit_and_cannot_repeat(): void
    {
        $p = $this->product();
        $lot = $this->recv($p, '10', '2027-03-01');
        $svc = app(StockCountService::class);
        $date = $svc->startSession('2026-12-15');
        $row = $svc->addRow($p->id, '7', 'broken box', $date, $this->boss);
        $this->assertSame('10.000', (string) $row->system_qty);
        $this->assertSame('-3.000', (string) $row->difference);
        $this->recv($p, '5', '2027-03-01'); // stock moves after the count entry: system_qty stays as entered
        $this->assertSame('10.000', (string) $row->fresh()->system_qty);

        $moves = StockMovement::count();
        $svc->adjust($row, $this->boss);
        $this->assertSame($moves + 1, StockMovement::count());
        $m = StockMovement::latest('id')->first();
        $this->assertSame('adjustment', $m->type);
        $this->assertSame('-3.000', (string) $m->quantity);
        $this->assertSame(['stock_count', $row->id], [$m->ref_type, $m->ref_id]);
        $this->assertTrue($row->fresh()->adjusted);
        $this->assertSame('12.000', $this->q($lot));
        $log = AuditLog::where('action', 'stock.adjusted')->firstOrFail();
        $this->assertSame('stock_count', $log->entity_type);
        $this->assertSame('15.000', $log->old_values['quantity']);
        $this->assertSame('12.000', $log->new_values['quantity']);

        try {
            $svc->adjust($row, $this->boss);
            $this->fail('already adjusted');
        } catch (StockRuleException $e) {
            $this->assertSame('stock.errors.already_adjusted', $e->getMessage());
        }
        $this->assertSame($moves + 1, StockMovement::count());
    }

    public function test_count_increase_goes_to_earliest_open_lot_else_no_expiry_lot_and_adjust_all_counts_rows(): void
    {
        $svc = app(StockCountService::class);
        $p = $this->product('A');
        $late = $this->recv($p, '2', '2027-09-01');
        $early = $this->recv($p, '2', '2027-02-01');
        $q = $this->product('B');
        $ra = $svc->addRow($p->id, '10', null, '2026-12-15', $this->boss); // +6
        $rb = $svc->addRow($q->id, '4', null, '2026-12-15', $this->boss); // +4, no lots yet
        $svc->addRow($this->product('C')->id, '0', null, '2026-12-15', $this->boss); // difference 0, skipped

        $this->assertSame(2, $svc->adjustAll('2026-12-15', $this->boss));
        $this->assertSame('8.000', $this->q($early));
        $this->assertSame('2.000', $this->q($late));
        $lotB = StockLot::where('product_id', $q->id)->firstOrFail();
        $this->assertNull($lotB->expiry_date);
        $this->assertSame('4.000', (string) $lotB->quantity);
        $this->assertSame(0, $svc->adjustAll('2026-12-15', $this->boss));
        $this->assertCount(3, $svc->rows('2026-12-15'));
    }

    // 8
    public function test_only_stock_adjust_can_count_and_adjust(): void
    {
        $p = $this->product();
        $this->recv($p, '3');
        $svc = app(StockCountService::class);
        $row = $svc->addRow($p->id, '1', null, '2026-12-15', $this->boss);
        $viewer = $this->userWith(['stock.view']);
        foreach ([fn () => $svc->adjust($row, $viewer), fn () => $svc->adjustAll('2026-12-15', $viewer), fn () => $svc->addRow($p->id, '1', null, '2026-12-15', $viewer)] as $f) {
            try {
                $f();
                $this->fail('AuthorizationException expected');
            } catch (AuthorizationException) {
            }
        }
        $this->assertFalse($row->fresh()->adjusted);
        $this->assertSame(1, StockMovement::count());
    }

    // 9
    public function test_damage_takes_from_the_chosen_lot_stores_cost_and_needs_permission(): void
    {
        $p = $this->product();
        $a = $this->recv($p, '10', '2027-01-01', '4');
        $b = $this->recv($p, '10', '2027-06-01', '6');
        $svc = app(DamageService::class);

        $d = $svc->create($p->id, $b->id, '3', 'broken', 'dropped', '2026-12-15', $this->boss);
        $this->assertSame('7.000', $this->q($b));
        $this->assertSame('10.000', $this->q($a));
        $this->assertSame('6.0000', (string) $d->unit_cost);
        $this->assertSame($b->id, $d->stock_lot_id);
        $m = StockMovement::where('type', 'damage')->firstOrFail();
        $this->assertSame(['damage', $d->id, '-3.000'], [$m->ref_type, $m->ref_id, (string) $m->quantity]);
        $this->assertSame(1, AuditLog::where('action', 'stock.adjusted')->count());

        $f = $svc->create($p->id, null, '12', 'lost', null, '2026-12-15', $this->boss); // FEFO: 10 from a (4), 2 from b (6)
        $this->assertSame('4.3333', (string) $f->unit_cost); // (10*4 + 2*6) / 12
        $this->assertNull($f->stock_lot_id);
        $this->assertSame(2, StockMovement::where('type', 'damage')->where('ref_id', $f->id)->count());

        try {
            $svc->create($p->id, $a->id, '99', 'other', null, '2026-12-15', $this->boss);
            $this->fail('InsufficientStock expected');
        } catch (InsufficientStock) {
        }
        $this->assertSame(2, Damage::count()); // failed damage rolled back
        $this->expectException(AuthorizationException::class);
        $svc->create($p->id, null, '1', 'lost', null, '2026-12-15', $this->userWith(['stock.view']));
    }

    public function test_stock_value_is_hidden_without_view_cost(): void
    {
        $p = $this->product();
        $this->recv($p, '10', null, '2.5');
        $q = app(StockQuery::class);
        $this->assertSame('25.00', $q->stockValue($this->boss));
        $this->assertNull($q->stockValue($this->userWith(['stock.view'])));
    }

    // 10
    public function test_low_stock_expiring_expired_and_status(): void
    {
        $q = app(StockQuery::class);
        $low = $this->product('LOW', '10');
        $this->recv($low, '10');
        $out = $this->product('OUT', '5');
        $ok = $this->product('OK', '5');
        $this->recv($ok, '6');
        $this->product('NOMIN', '0');
        $inactive = $this->product('OFF', '5');
        $inactive->update(['is_active' => false]);

        $this->assertEqualsCanonicalizing(['LOW', 'OUT'], $q->lowStock()->pluck('sku')->all());
        $this->assertSame('low', $q->status($low, '10.000'));
        $this->assertSame('out', $q->status($out, '0.000'));
        $this->assertSame('ok', $q->status($ok, '6.000'));
        $this->assertSame('ok', $q->status($this->product('Z'), '1.000'));

        $p = $this->product('EXP');
        $soon = $this->recv($p, '2', '2027-01-10'); // 26 days away
        $this->recv($p, '2', '2027-03-01'); // beyond 30 days
        $gone = $this->recv($p, '2', '2026-12-01');
        $emptyOld = $this->recv($p, '2', '2026-11-01');
        $this->issue($p, '2', false, $emptyOld); // expired but empty: not listed
        $this->assertSame([$soon->id], $q->expiringSoon()->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$soon->id], $q->expiringSoon(30)->pluck('id')->all());
        $this->assertCount(2, $q->expiringSoon(90));
        $this->assertSame([$gone->id], $q->expired()->pluck('id')->all());
        $this->assertSame([['unit_name' => 'Carton', 'qty' => '4'], ['unit_name' => 'Piece', 'qty' => '5']], $q->breakdown($p, '53.000'));
        $this->assertSame([['unit_name' => 'Piece', 'qty' => '5.5']], $q->breakdown($p, '5.500'));
    }

    public function test_totals_use_a_constant_number_of_queries_and_search_filters(): void
    {
        $ids = [];
        foreach (range(1, 12) as $i) {
            $p = $this->product("T$i");
            $this->recv($p, (string) $i, '2027-01-0'.min($i, 9));
            $ids[] = $p->id;
        }
        DB::enableQueryLog();
        $one = app(StockQuery::class)->totals([$ids[0]]);
        $n1 = count(DB::getQueryLog());
        DB::flushQueryLog();
        $all = app(StockQuery::class)->totals($ids);
        $this->assertSame($n1, count(DB::getQueryLog()));
        $this->assertSame(1, $n1);
        $this->assertSame('1.000', $one[$ids[0]]['qty']);
        $this->assertSame('12.000', $all[$ids[11]]['qty']);
        $this->assertSame(1, $all[$ids[3]]['lots']);
        $this->assertSame('2027-01-04', $all[$ids[3]]['nearest_expiry']);

        $page = app(StockQuery::class)->search(['q' => 'T1'], 50); // T1, T10, T11, T12
        $this->assertSame(4, $page->total());
        $this->assertSame('1.000', $page->items()[0]->stock_qty);
        $this->assertSame(1, $page->items()[0]->lot_count);
        $this->assertSame(0, app(StockQuery::class)->search(['status' => 'out'])->total());
        $this->assertSame(12, app(StockMovementQuery::class)->search([])->total());
        $this->assertSame(1, app(StockMovementQuery::class)->search(['product_id' => $ids[0]])->total());
    }

    // 11
    public function test_stock_verify_passes_on_consistent_data_and_flags_a_corrupted_lot(): void
    {
        $p = $this->product();
        $lot = $this->recv($p, '10');
        $this->issue($p, '4');
        $this->artisan('stock:verify')->assertExitCode(0);

        DB::table('stock_lots')->where('id', $lot->id)->update(['quantity' => 99]);
        $this->artisan('stock:verify')->expectsOutputToContain("product {$p->id}: lots 99.000, movements 6.000")->assertExitCode(1);
        $this->assertSame('99.000', $this->q($lot)); // never writes
    }

    // 12
    public function test_purchase_record_and_void_end_to_end_with_the_real_writer(): void
    {
        $this->assertInstanceOf(StockWriter::class, app(StockMovementWriter::class));
        $p = $this->product('Soap');
        $carton = $p->units()->where('unit_name', 'Carton')->first();
        $base = $p->units()->where('is_base', true)->first();
        $s = Supplier::create(['code' => 'S1', 'name' => 'Acme', 'opening_due' => 0, 'is_active' => true]);
        $svc = app(PurchaseService::class);
        $buy = fn (array $items) => $svc->record(new PurchaseData(supplierId: $s->id, date: '2026-12-01', supplierInvoiceNo: null, note: null, items: $items), $this->boss);

        $this->recv($p, '5'); // earlier level: 5
        $pur = $buy([['product_unit_id' => $carton->id, 'quantity' => '2', 'unit_cost' => '120', 'expiry_date' => null]]);
        $this->assertSame('29.000', $this->stock($p)); // 5 + 24
        $lot = StockLot::where('purchase_item_id', $pur->items->first()->id)->firstOrFail();
        $this->assertSame('10.0000', (string) $lot->unit_cost);
        $m = StockMovement::where('type', 'purchase')->firstOrFail();
        $this->assertSame(['purchase', $pur->id], [$m->ref_type, $m->ref_id]);

        $svc->void($pur, 'wrong supplier', $this->boss);
        $this->assertSame('5.000', $this->stock($p)); // back to the earlier level
        $this->assertSame('0.000', $this->q($lot));
        $v = StockMovement::where('type', 'purchase_void')->firstOrFail();
        $this->assertSame(['-24.000', $lot->id], [(string) $v->quantity, $v->stock_lot_id]);
        $this->artisan('stock:verify')->assertExitCode(0);

        // sold since: void refused, names listed, nothing moves
        $pur2 = $buy([['product_unit_id' => $base->id, 'quantity' => '10', 'unit_cost' => '3', 'expiry_date' => null]]);
        $this->issue($p, '12'); // stock 15 -> 3, purchase brought 10
        $moves = StockMovement::count();
        try {
            $svc->void($pur2, 'oops', $this->boss);
            $this->fail('void must be refused');
        } catch (PurchaseRuleException $e) {
            $this->assertSame('purchases.errors.stock_short', $e->getMessage());
            $this->assertSame('Soap', $e->params['products']);
        }
        $this->assertSame($moves, StockMovement::count());
        $this->assertSame('active', $pur2->fresh()->status);
    }

    public function test_fefo_and_purchase_void_takes_from_the_purchases_own_lot(): void
    {
        $p = $this->product('Milk', '0', true);
        $base = $p->units()->where('is_base', true)->first();
        $s = Supplier::create(['code' => 'S2', 'name' => 'Dairy', 'opening_due' => 0, 'is_active' => true]);
        $svc = app(PurchaseService::class);
        $buy = fn (string $qty, string $exp) => $svc->record(new PurchaseData(supplierId: $s->id, date: '2026-12-01', supplierInvoiceNo: null, note: null, items: [['product_unit_id' => $base->id, 'quantity' => $qty, 'unit_cost' => '2', 'expiry_date' => $exp]]), $this->boss);

        $late = $buy('10', '2027-09-01');
        $early = $buy('10', '2027-02-01');
        $lotLate = StockLot::where('purchase_item_id', $late->items->first()->id)->firstOrFail();
        $lotEarly = StockLot::where('purchase_item_id', $early->items->first()->id)->firstOrFail();

        // a sale (FEFO) eats 4 from the early lot; voiding the LATE purchase must still empty the late lot, not FEFO-take from the early one
        $this->issue($p, '4');
        $this->assertSame('6.000', $this->q($lotEarly));
        $svc->void($late, 'mistake', $this->boss);
        $this->assertSame('0.000', $this->q($lotLate));
        $this->assertSame('6.000', $this->q($lotEarly));
        $this->assertSame($lotLate->id, StockMovement::where('type', 'purchase_void')->firstOrFail()->stock_lot_id);

        // FEFO spill: voiding the early purchase after 4 sold, 6 left in its own lot, needs 10 -> short, refused
        $this->expectException(PurchaseRuleException::class);
        $svc->void($early, 'mistake', $this->boss);
    }

    public function test_purchase_void_spills_to_fefo_when_own_lot_is_short_but_total_stock_is_enough(): void
    {
        $p = $this->product('Tea', '0', true);
        $base = $p->units()->where('is_base', true)->first();
        $s = Supplier::create(['code' => 'S3', 'name' => 'Leaf', 'opening_due' => 0, 'is_active' => true]);
        $svc = app(PurchaseService::class);
        $buy = fn (string $qty, string $exp) => $svc->record(new PurchaseData(supplierId: $s->id, date: '2026-12-01', supplierInvoiceNo: null, note: null, items: [['product_unit_id' => $base->id, 'quantity' => $qty, 'unit_cost' => '2', 'expiry_date' => $exp]]), $this->boss);
        $a = $buy('10', '2027-02-01');
        $b = $buy('10', '2027-09-01');
        $this->issue($p, '4'); // FEFO: 4 from a's lot
        $svc->void($a, 'x', $this->boss); // 6 from a's own lot, 4 spill to b's lot
        $this->assertSame('6.000', $this->stock($p));
        $this->assertSame(2, StockMovement::where('type', 'purchase_void')->count());
        $this->artisan('stock:verify')->assertExitCode(0);
    }

    public function test_stock_history_locks_product_usage_and_routes_are_guarded(): void
    {
        $p = $this->product();
        $usage = app(ProductUsage::class);
        $this->assertFalse($usage->hasTransactions($p));
        $this->recv($p, '1');
        $this->assertTrue($usage->hasTransactions($p));

        // 13 (permission side only; the pages are the UI agent's)
        $nobody = $this->userWith([]);
        foreach (['/stock', '/stock/movements', '/stock/counts', '/stock/damages'] as $url) {
            $this->actingAs($nobody)->get($url)->assertForbidden();
        }
        foreach (['stock.index', 'stock.movements', 'stock.counts', 'stock.damages'] as $name) {
            $this->assertTrue(Route::has($name));
        }
        $this->actingAs($this->userWith(['stock.view']))->get('/stock/counts')->assertForbidden();
        $this->actingAs($this->userWith(['stock.view']))->get('/stock/damages')->assertForbidden();
    }
}
