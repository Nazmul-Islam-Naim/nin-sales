<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\CreditNotes\ActiveCreditNoteCheck;
use App\Domain\CreditNotes\CreditNoteData;
use App\Domain\CreditNotes\CreditNoteRuleException;
use App\Domain\CreditNotes\CreditNoteService;
use App\Domain\CreditNotes\CreditNoteSource;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceReturnCheck;
use App\Domain\Invoices\InvoiceRuleException;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Retailers\BalanceSourceRegistry;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Stock\StockWriter;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Damage;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\StockLot;
use App\Models\StockMovement;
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

class CnLockMarkingGrammar extends SQLiteGrammar
{
    protected function compileLock(Builder $query, $value)
    {
        return $value ? ' /* LOCK-FOR-UPDATE */' : '';
    }
}

class CnFailingAudit extends AuditService
{
    public function __construct() {}

    public function record(string $action, ?Model $subject, array $before = [], array $after = [], ?string $reason = null): void
    {
        throw new RuntimeException('audit down');
    }
}

class CreditNotesTest extends TestCase
{
    use DatabaseMigrations;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->boss = $this->userWith(['credit_note.view', 'credit_note.create', 'credit_note.void', 'invoice.view', 'invoice.create', 'invoice.void', 'invoice.change_price', 'product.view_cost', 'stock.view']);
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

    private function svc(): CreditNoteService
    {
        return app(CreditNoteService::class);
    }

    private function retailer(string $opening = '0'): Retailer
    {
        return Retailer::create(['code' => 'R-'.uniqid(), 'shop_name' => 'Shop '.uniqid(), 'phone' => '01'.random_int(100000000, 999999999), 'credit_limit' => '1000000', 'opening_due' => $opening, 'is_active' => true]);
    }

    /** @return array{0: Product, 1: ProductUnit, 2: ProductUnit, 3: StockLot} piece (base, price 8), carton (12 pieces, price 90), one lot of 100 pieces at cost 5 */
    private function product(string $name = 'Soap'): array
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => 'P'.uniqid(), 'name_en' => $name, 'category_id' => $cat->id, 'is_active' => true]);
        $piece = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
        $carton = $p->units()->create(['unit_name' => 'Carton', 'qty_in_base' => 12, 'is_base' => false, 'mrp' => 120, 'wholesale_price' => 90]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => '5']);
        $lot = DB::transaction(fn () => app(StockWriter::class)->receive($p, '100', null, 'opening', null, '5'));

        return [$p, $piece, $carton, $lot];
    }

    /** @param list<array{0: ProductUnit, 1: string, 2?: string}> $rows unit, quantity, optional price */
    private function invoice(Retailer $r, array $rows, array $over = []): Invoice
    {
        $items = array_map(fn ($x) => ['product_unit_id' => $x[0]->id, 'quantity' => $x[1], 'unit_price' => $x[2] ?? (string) $x[0]->wholesale_price, 'discount_amount' => '0'], $rows);

        return app(InvoiceService::class)->create(new InvoiceData(...array_merge(['retailerId' => $r->id, 'date' => '2026-12-15', 'items' => $items], $over)), $this->boss);
    }

    /** @param list<array{0: int|InvoiceItem, 1: string, 2?: string}> $rows */
    private function ret(Invoice $inv, array $rows, array $over = [], ?User $by = null): CreditNote
    {
        $items = array_map(fn ($x) => ['invoice_item_id' => $x[0] instanceof InvoiceItem ? $x[0]->id : $x[0], 'quantity' => $x[1], 'restock' => $x[2] ?? 'restock'], $rows);

        return $this->svc()->create(new CreditNoteData(...array_merge(['invoiceId' => $inv->id, 'items' => $items], $over)), $by ?? $this->boss);
    }

    private function item(Invoice $inv, int $n = 0): InvoiceItem
    {
        return InvoiceItem::where('invoice_id', $inv->id)->orderBy('id')->get()[$n];
    }

    private function due(Retailer $r): string
    {
        return app(RetailerBalance::class)->for([$r->id])[$r->id]['due'];
    }

    private function qty(StockLot $l): string
    {
        return (string) $l->fresh()->quantity;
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

    private function counter(): int
    {
        return (int) DB::table('number_counters')->where('name', 'credit_note')->value('last_value');
    }

    // 1
    public function test_returning_3_of_10_lowers_the_due_and_puts_the_original_lot_back(): void
    {
        [, $piece, , $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '10']]);
        $this->assertSame('80.00', $this->due($r));
        $this->assertSame('90.000', $this->qty($lot));

        $cn = $this->ret($inv, [[$this->item($inv), '3']], ['reason' => ' wrong ']);

        $this->assertSame(['CN-000001', 'active', '24.00', '24.00', '0.00', 'wrong', '2026-12-15'], [$cn->credit_note_no, $cn->status, (string) $cn->subtotal, (string) $cn->total, (string) $cn->vat_total, $cn->reason, $cn->note_date->toDateString()]);
        $this->assertSame([$r->id, $inv->id, $this->boss->id], [$cn->retailer_id, $cn->invoice_id, $cn->created_by]);
        $ci = $cn->items->sole();
        $this->assertSame(['3.000', '3.000', '8.00', '24.00', 'restock'], [(string) $ci->quantity, (string) $ci->base_qty, (string) $ci->unit_price, (string) $ci->line_total, $ci->restock]);
        $this->assertSame('56.00', $this->due($r));
        $this->assertSame('93.000', $this->qty($lot));
        $m = StockMovement::where('type', 'return_in')->sole();
        $this->assertSame([$lot->id, '3.000', 'credit_note', $cn->id], [$m->stock_lot_id, (string) $m->quantity, $m->ref_type, $m->ref_id]);
        $this->assertSame(0, AuditLog::where('entity_type', 'credit_note')->count()); // no audit on creation
    }

    public function test_the_invoice_discount_is_shared_proportionally_and_the_last_return_takes_the_remainder(): void
    {
        [, $a] = $this->product('A');
        [, $b] = $this->product('B');
        $r = $this->retailer();
        // lines 100 and 50, invoice discount 15 -> total 135; net 90 and 45
        $inv = $this->invoice($r, [[$a, '10', '10'], [$b, '5', '10']], ['discountType' => 'amount', 'discountValue' => '15']);
        $this->assertSame('135.00', (string) $inv->total);
        [$i1, $i2] = [$this->item($inv, 0), $this->item($inv, 1)];

        $p = $this->svc()->preview($inv->id, [['invoice_item_id' => $i1->id, 'quantity' => '3'], ['invoice_item_id' => $i2->id, 'quantity' => '5']], $this->boss);
        $this->assertSame(['27.00', '45.00', '72.00', '63.00'], [$p['lines'][0]['credit'], $p['lines'][1]['credit'], $p['total'], $p['due_after']]);

        $this->assertSame('27.00', (string) $this->ret($inv, [[$i1, '3']])->total);
        $this->assertSame('27.00', (string) $this->ret($inv, [[$i1, '3']])->total);
        $last = $this->ret($inv, [[$i1, '4'], [$i2, '5']]);
        $this->assertSame(['36.00', '45.00', '81.00'], [(string) $last->items[0]->line_total, (string) $last->items[1]->line_total, (string) $last->total]);
        $this->assertSame('0.00', $this->due($r)); // the retailer got back exactly what was billed
        $this->assertSame('135.00', bcadd((string) CreditNote::sum('total'), '0', 2));
    }

    public function test_awkward_rounding_never_credits_more_than_paid(): void
    {
        [, $a] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$a, '3', '3.33']], ['discountType' => 'amount', 'discountValue' => '1']); // 9.99 - 1.00 = 8.99
        $this->assertSame('8.99', (string) $inv->total);
        $it = $this->item($inv);
        $got = [];
        for ($i = 0; $i < 3; $i++) {
            $got[] = (string) $this->ret($inv, [[$it, '1']])->total;
        }
        $this->assertSame(['3.00', '3.00', '2.99'], $got);
        $this->assertSame('8.99', bcadd((string) CreditNote::sum('total'), '0', 2));
        $this->assertSame('0.00', $this->due($r));

        // a voided note frees its share again; the remainder stays bounded by what was paid
        $this->svc()->void(CreditNote::where('credit_note_no', 'CN-000003')->sole(), 'x', $this->boss);
        $this->assertSame('2.99', (string) $this->ret($inv, [[$it, '1']])->total);
    }

    // 2
    public function test_returning_more_than_the_remaining_including_earlier_notes_is_rejected(): void
    {
        [, $piece, , $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '10']]);
        $it = $this->item($inv);
        $this->ret($inv, [[$it, '8']]);
        $before = $this->counter();

        $e = $this->errors(fn () => $this->ret($inv, [[$it, '3']]));
        $this->assertArrayHasKey('items.0.quantity', $e);
        app()->setLocale('bn');
        $this->assertStringEndsWith('সর্বোচ্চ ২।', $this->errors(fn () => $this->ret($inv, [[$it, '3']]))['items.0.quantity'][0]);
        app()->setLocale('en');
        $this->assertSame(1, CreditNote::count());
        $this->assertSame($before, $this->counter());
        $this->assertSame('98.000', $this->qty($lot));
        $this->assertSame([['invoice_item_id' => $it->id, 'sold' => '10.000', 'returned' => '8.000', 'remaining' => '2.000']], $this->svc()->returnable($inv, $this->boss));
        $this->assertSame([], $this->svc()->preview($inv->id, [['invoice_item_id' => $it->id, 'quantity' => '3']], $this->boss)['lines']); // lenient: skipped

        $this->ret($inv, [[$it, '2']]); // exactly the rest is fine
        $this->assertSame('0.000', $this->svc()->returnable($inv, $this->boss)[0]['remaining']);
    }

    public function test_bad_input_is_rejected(): void
    {
        [, $piece] = $this->product();
        [, $other] = $this->product('Other');
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '10']]);
        $foreign = $this->invoice($r, [[$other, '1']]);
        $it = $this->item($inv);

        $this->assertArrayHasKey('items', $this->errors(fn () => $this->ret($inv, [])));
        $this->assertArrayHasKey('items', $this->errors(fn () => $this->ret($inv, [[$it, '0']])));
        foreach (['abc', '-1', '1.2345', '1,5'] as $bad) {
            $this->assertArrayHasKey('items.0.quantity', $this->errors(fn () => $this->ret($inv, [[$it, $bad]])), $bad);
        }
        $this->assertArrayHasKey('items.0.invoice_item_id', $this->errors(fn () => $this->ret($inv, [[$this->item($foreign), '1']])));
        $this->assertArrayHasKey('items.1.invoice_item_id', $this->errors(fn () => $this->ret($inv, [[$it, '1'], [$it, '1']])));
        $this->assertArrayHasKey('items.0.restock', $this->errors(fn () => $this->ret($inv, [[$it, '1', 'burn']])));
        $this->assertArrayHasKey('date', $this->errors(fn () => $this->ret($inv, [[$it, '1']], ['date' => '2026-12-16'])));
        $this->assertArrayHasKey('date', $this->errors(fn () => $this->ret($inv, [[$it, '1']], ['date' => '2026-02-31'])));
        $this->assertArrayHasKey('reason', $this->errors(fn () => $this->ret($inv, [[$it, '1']], ['reason' => str_repeat('x', 256)])));
        $this->assertSame(0, CreditNote::count());
        $this->assertSame(0, $this->counter());
        $this->assertSame('2026-12-15', $this->ret($inv, [[$it, '1']], ['date' => '2026-12-15'])->note_date->toDateString());

        $p = $this->svc()->preview($inv->id, [['invoice_item_id' => $it->id, 'quantity' => 'junk'], ['invoice_item_id' => 999999, 'quantity' => '1'], ['invoice_item_id' => $it->id, 'quantity' => '1']], $this->boss);
        $this->assertCount(1, $p['lines']);
        $this->assertSame('1.000', $p['lines'][0]['base_qty']);
    }

    // 3
    public function test_a_damage_return_records_a_damage_at_the_sale_cost_and_leaves_stock_alone(): void
    {
        [$p, $piece, , $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '10']]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => '9']); // cost moves later: the sale snapshot still rules
        $moves = StockMovement::count();

        $cn = $this->ret($inv, [[$this->item($inv), '4', 'damage']]);

        $this->assertSame('90.000', $this->qty($lot));
        $this->assertSame($moves, StockMovement::count());
        $this->assertSame('48.00', $this->due($r));
        $d = Damage::sole();
        $this->assertSame(
            [$p->id, $lot->id, '4.000', '5.0000', 'other', 'Return from CN-000001', $cn->id, null, '2026-12-15', $this->boss->id],
            [$d->product_id, $d->stock_lot_id, (string) $d->quantity, (string) $d->unit_cost, $d->reason, $d->note, $d->credit_note_id, $d->voided_at, $d->damage_date->toDateString(), $d->created_by],
        );
        $this->assertSame('damage', $cn->items->sole()->restock);
    }

    // 4
    public function test_a_credit_bigger_than_the_due_leaves_an_advance_and_no_account_change(): void
    {
        [, $piece] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '10']], ['paidAmount' => '80']);
        $this->assertSame('0.00', $this->due($r));
        $cash = Account::where('type', 'cash')->where('is_default', true)->firstOrFail();
        $bal = fn () => app(AccountBalance::class)->for([$cash->id])[$cash->id]['balance'];
        $this->assertSame('80.00', $bal());
        $payments = DB::table('payments')->count();

        $p = $this->svc()->preview($inv->id, [['invoice_item_id' => $this->item($inv)->id, 'quantity' => '3']], $this->boss);
        $this->assertSame(['0.00', '-24.00', true], [$p['due_before'], $p['due_after'], $p['advance']]);
        $this->ret($inv, [[$this->item($inv), '3']]);

        $this->assertSame('-24.00', $this->due($r));
        $this->assertSame('80.00', $bal());
        $this->assertSame($payments, DB::table('payments')->count());
    }

    // 5
    public function test_a_void_invoice_cannot_get_a_credit_note_and_an_invoice_with_an_active_note_cannot_be_voided(): void
    {
        $this->assertInstanceOf(ActiveCreditNoteCheck::class, app(InvoiceReturnCheck::class));
        [, $piece, , $lot] = $this->product();
        $r = $this->retailer();
        $gone = $this->invoice($r, [[$piece, '2']]);
        app(InvoiceService::class)->void($gone, 'oops', $this->boss);
        $this->assertArrayHasKey('invoice_id', $this->errors(fn () => $this->ret($gone, [[$this->item($gone), '1']])));
        $this->assertSame(0, CreditNote::count());

        $inv = $this->invoice($r, [[$piece, '10']]);
        $cn = $this->ret($inv, [[$this->item($inv), '3']]);
        $this->assertTrue(app(InvoiceReturnCheck::class)->hasActiveCreditNote($inv));
        try {
            app(InvoiceService::class)->void($inv, 'x', $this->boss);
            $this->fail('InvoiceRuleException expected');
        } catch (InvoiceRuleException $e) {
            $this->assertSame('invoices.errors.has_credit_note', $e->getMessage());
        }
        $this->assertSame('active', $inv->fresh()->status);

        $this->svc()->void($cn, 'back', $this->boss);
        $this->assertFalse(app(InvoiceReturnCheck::class)->hasActiveCreditNote($inv));
        app(InvoiceService::class)->void($inv, 'now fine', $this->boss);
        $this->assertSame('void', $inv->fresh()->status);
        $this->assertSame('100.000', $this->qty($lot));
    }

    // 6
    public function test_numbers_are_gapless_lock_the_counter_before_writing_and_a_failed_save_gives_the_number_back(): void
    {
        [, $piece] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '50']]);
        $it = $this->item($inv);
        $conn = DB::connection();
        $conn->setQueryGrammar(new CnLockMarkingGrammar($conn));
        $conn->enableQueryLog();
        $this->ret($inv, [[$it, '1']]);
        $log = collect($conn->getQueryLog())->pluck('query');
        $lock = $log->search(fn ($q) => str_contains($q, 'from "number_counters"') && str_contains($q, 'LOCK-FOR-UPDATE'));
        $bump = $log->search(fn ($q) => str_starts_with($q, 'update "number_counters"'));
        $insert = $log->search(fn ($q) => str_starts_with($q, 'insert into "credit_notes"'));
        $this->assertIsInt($lock);
        $this->assertIsInt($bump);
        $this->assertIsInt($insert);
        $this->assertLessThan($bump, $lock);
        $this->assertLessThan($insert, $bump);

        for ($i = 0; $i < 19; $i++) {
            $this->ret($inv, [[$it, '1']]);
        }
        $this->assertSame(array_map(fn ($n) => sprintf('CN-%06d', $n), range(1, 20)), CreditNote::orderBy('id')->pluck('credit_note_no')->all());

        StockMovement::creating(fn () => throw new RuntimeException('stock down'));
        $this->assertThrows(fn () => $this->ret($inv, [[$it, '1']]), RuntimeException::class);
        $this->assertSame(20, $this->counter());
        $this->assertSame(20, CreditNote::count());
    }

    // 7
    public function test_void_restores_the_due_takes_stock_back_cancels_damage_audits_and_cannot_repeat(): void
    {
        [, $piece, , $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '10']]);
        $it = $this->item($inv);
        $cn = $this->ret($inv, [[$it, '3']]);
        $dm = $this->ret($inv, [[$it, '2', 'damage']]);
        $this->assertSame('40.00', $this->due($r));
        $this->assertSame('93.000', $this->qty($lot));

        $clerk = $this->userWith(['credit_note.view', 'credit_note.create']);
        $this->assertThrows(fn () => $this->svc()->void($cn, 'x', $clerk), AuthorizationException::class);
        foreach (['', '   ', str_repeat('x', 256)] as $bad) {
            $this->assertArrayHasKey('reason', $this->errors(fn () => $this->svc()->void($cn, $bad, $this->boss)));
        }
        $this->assertSame('active', $cn->fresh()->status);

        $out = $this->svc()->void($cn, ' wrong item ', $this->boss);
        $f = $cn->fresh();
        $this->assertSame('void', $out->status);
        $this->assertSame(['void', 'wrong item', $this->boss->id], [$f->status, $f->void_reason, $f->voided_by]);
        $this->assertNotNull($f->voided_at);
        $this->assertSame('64.00', $this->due($r)); // 80 - 16 (only the damage note left)
        $this->assertSame('90.000', $this->qty($lot)); // 93 - 3 taken back
        $adj = StockMovement::where('type', 'adjustment')->sole();
        $this->assertSame(['-3.000', 'credit_note', $cn->id, 'Void CN-000001'], [(string) $adj->quantity, $adj->ref_type, $adj->ref_id, $adj->note]);
        $log = AuditLog::where('action', AuditAction::CREDIT_NOTE_VOIDED)->sole();
        $this->assertSame(['credit_note', $cn->id, 'wrong item'], [$log->entity_type, $log->entity_id, $log->reason]);
        $this->assertSame(['24.00', $r->id, $inv->invoice_no], [$log->new_values['total'], $log->new_values['retailer_id'], $log->new_values['invoice_no']]);

        $this->assertNull(Damage::sole()->voided_at);
        $this->svc()->void($dm, 'also', $this->boss);
        $this->assertNotNull(Damage::sole()->voided_at);
        $this->assertSame('80.00', $this->due($r));

        try {
            $this->svc()->void($cn, 'again', $this->boss);
            $this->fail('CreditNoteRuleException expected');
        } catch (CreditNoteRuleException $e) {
            $this->assertSame('credit_notes.errors.already_void', $e->key);
        }
        $this->assertSame(2, AuditLog::where('action', AuditAction::CREDIT_NOTE_VOIDED)->count());
    }

    public function test_void_is_refused_when_the_returned_stock_is_gone(): void
    {
        [, $piece, , $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '10']]);
        $cn = $this->ret($inv, [[$this->item($inv), '3']]);
        DB::table('stock_lots')->where('id', $lot->id)->update(['quantity' => '1.000']); // sold on elsewhere
        $moves = StockMovement::count();

        try {
            $this->svc()->void($cn, 'x', $this->boss);
            $this->fail('CreditNoteRuleException expected');
        } catch (CreditNoteRuleException $e) {
            $this->assertSame('credit_notes.errors.stock_taken', $e->key);
        }
        $this->assertSame('active', $cn->fresh()->status);
        $this->assertSame('1.000', $this->qty($lot));
        $this->assertSame($moves, StockMovement::count());
        $this->assertSame(0, AuditLog::where('action', AuditAction::CREDIT_NOTE_VOIDED)->count());
    }

    // 8
    public function test_no_edit_or_delete_route_or_action_and_the_models_refuse_every_write_but_void(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^credit-notes(/|$)#', $route->uri())) {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $route->uri());
                $this->assertDoesNotMatchRegularExpression('/edit|destroy|delete|update/', str_replace(['credit-notes', 'credit_note'], 'cn', $route->uri().' '.$route->getName())); // "credit" itself contains "edit"
            }
        }
        foreach (['credit-notes.index', 'credit-notes.create', 'credit-notes.show'] as $name) {
            $this->assertTrue(Route::has($name), $name);
        }
        $this->assertSame('/credit-notes/create', route('credit-notes.create', [], false));
        foreach (array_merge(glob(app_path('Livewire/CreditNotes/*.php')) ?: [], glob(app_path('Domain/CreditNotes/*.php'))) as $f) {
            $this->assertDoesNotMatchRegularExpression('/function\s+(edit|update|delete|destroy)(\(|[A-Z_])/', file_get_contents($f), basename($f));
        }

        [, $piece] = $this->product();
        $inv = $this->invoice($this->retailer(), [[$piece, '10']]);
        $cn = $this->ret($inv, [[$this->item($inv), '3']]);
        $ci = $cn->items->sole();
        foreach ([
            fn () => $cn->update(['total' => '1']),
            fn () => $cn->delete(),
            fn () => $cn->forceDelete(),
            fn () => ($cn->total = '1') && $cn->save(),
            fn () => CreditNote::query()->update(['total' => '1']),
            fn () => CreditNote::query()->delete(),
            fn () => $ci->update(['quantity' => '1']),
            fn () => $ci->delete(),
            fn () => CreditNoteItem::query()->delete(),
        ] as $write) {
            $this->assertThrows($write, LogicException::class);
        }
        $this->assertSame('24.00', (string) $cn->fresh()->total);
        $cn->markVoided('r', $this->boss->id); // the one allowed path
        $this->assertThrows(fn () => $cn->markVoided('again', $this->boss->id), LogicException::class);
    }

    // 9
    public function test_a_stock_failure_rolls_the_whole_credit_note_back(): void
    {
        [, $piece, , $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '10']]);
        StockMovement::creating(fn () => throw new RuntimeException('stock down'));

        $this->assertThrows(fn () => $this->ret($inv, [[$this->item($inv), '3']]), RuntimeException::class);
        $this->assertSame([0, 0, 0], [CreditNote::count(), CreditNoteItem::count(), $this->counter()]);
        $this->assertSame('90.000', $this->qty($lot));
        $this->assertSame('80.00', $this->due($r));
    }

    public function test_a_damage_failure_rolls_the_whole_credit_note_back(): void
    {
        [, $piece, , $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '5'], [$piece, '5']]);
        [$restock, $damaged] = [$this->item($inv, 0), $this->item($inv, 1)];
        Damage::creating(fn () => throw new RuntimeException('damage down'));

        $this->assertThrows(fn () => $this->ret($inv, [[$restock, '2'], [$damaged, '2', 'damage']]), RuntimeException::class);
        $this->assertSame([0, 0, 0, 0], [CreditNote::count(), CreditNoteItem::count(), Damage::count(), $this->counter()]);
        $this->assertSame('90.000', $this->qty($lot)); // the earlier restock line is rolled back too
        $this->assertSame('80.00', $this->due($r));
    }

    public function test_an_audit_failure_rolls_the_void_back(): void
    {
        [, $piece, , $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '10']]);
        $cn = $this->ret($inv, [[$this->item($inv), '3']]);
        $this->app->instance(AuditService::class, new CnFailingAudit);
        $this->app->forgetInstance(CreditNoteService::class);

        $this->assertThrows(fn () => app(CreditNoteService::class)->void($cn, 'x', $this->boss), RuntimeException::class);
        $f = $cn->fresh();
        $this->assertSame(['active', null, null, null], [$f->status, $f->void_reason, $f->voided_by, $f->voided_at]);
        $this->assertSame('93.000', $this->qty($lot)); // the stock take-back rolled back too
        $this->assertSame('56.00', $this->due($r));
    }

    // 10
    public function test_the_same_idempotency_token_saves_once(): void
    {
        [, $piece, , $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$piece, '10']]);
        $it = $this->item($inv);
        $a = $this->ret($inv, [[$it, '3']], ['idempotencyToken' => 'tok-1']);
        $b = $this->ret($inv, [[$it, '3']], ['idempotencyToken' => 'tok-1']);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, CreditNote::count());
        $this->assertSame(1, $this->counter());
        $this->assertSame('93.000', $this->qty($lot));
        $this->assertSame('56.00', $this->due($r));
        $this->ret($inv, [[$it, '3']], ['idempotencyToken' => 'tok-2']);
        $this->assertSame(2, CreditNote::count());
    }

    // 11
    public function test_cartons_and_pieces_convert_correctly(): void
    {
        [, $piece, $carton, $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, [[$carton, '2']]); // 24 pieces, 180
        $it = $this->item($inv);
        $this->assertSame(['76.000', '2.000', '24.000'], [$this->qty($lot), (string) $it->quantity, (string) $it->base_qty]);

        $one = $this->ret($inv, [[$it, '1']]);
        $this->assertSame(['12.000', '90.00', '88.000'], [(string) $one->items[0]->base_qty, (string) $one->total, $this->qty($lot)]);
        $half = $this->ret($inv, [[$it, '0.5']]); // 6 pieces, 45
        $this->assertSame(['6.000', '45.00', '94.000'], [(string) $half->items[0]->base_qty, (string) $half->total, $this->qty($lot)]);
        $rest = $this->ret($inv, [[$it, '0.5']]); // completes: the remainder rule closes quantity, credit and base exactly
        $this->assertSame(['6.000', '45.00', '100.000', '0.00'], [(string) $rest->items[0]->base_qty, (string) $rest->total, $this->qty($lot), $this->due($r)]);
        $this->assertSame('24.000', bcadd((string) CreditNoteItem::sum('base_qty'), '0', 3));

        $pieces = $this->invoice($r, [[$piece, '10']]);
        $this->assertSame('10.000', (string) $this->ret($pieces, [[$this->item($pieces), '10']])->items[0]->base_qty);
    }

    public function test_an_item_without_a_lot_is_received_back_at_the_sale_cost(): void
    {
        [$p, $piece] = $this->product();
        $inv = $this->invoice($this->retailer(), [[$piece, '10']]);
        $it = $this->item($inv);
        DB::table('invoice_items')->where('id', $it->id)->update(['stock_lot_id' => null]);

        $cn = $this->ret($inv, [[$it, '3']]);

        $this->assertSame('93.000', app(StockWriter::class)->currentStock($p));
        $this->assertSame('3.000', (string) StockMovement::where('type', 'return_in')->where('ref_id', $cn->id)->sole()->quantity);
        $this->svc()->void($cn, 'x', $this->boss); // no lot to aim at: FEFO take-back
        $this->assertSame('90.000', app(StockWriter::class)->currentStock($p));
    }

    // 12 (backend side)
    public function test_every_method_and_route_checks_its_permission(): void
    {
        [, $piece] = $this->product();
        $inv = $this->invoice($this->retailer(), [[$piece, '10']]);
        $cn = $this->ret($inv, [[$this->item($inv), '3']]);
        $none = $this->userWith(['stock.view']);
        $it = $this->item($inv)->id;

        $this->assertThrows(fn () => $this->ret($inv, [[$it, '1']], [], $none), AuthorizationException::class);
        $this->assertThrows(fn () => $this->svc()->preview($inv->id, [], $none), AuthorizationException::class);
        $this->assertThrows(fn () => $this->svc()->returnable($inv, $none), AuthorizationException::class);
        $this->assertThrows(fn () => $this->svc()->search([], $none), AuthorizationException::class);
        $this->assertThrows(fn () => $this->svc()->find($cn->id, $none), AuthorizationException::class);
        $this->assertThrows(fn () => $this->svc()->void($cn, 'x', $this->userWith(['credit_note.view', 'credit_note.create'])), AuthorizationException::class);
        $this->assertSame(1, CreditNote::count());

        $this->assertCount(1, $this->svc()->returnable($inv, $this->userWith(['credit_note.view']))); // view alone is enough here
        foreach (['/credit-notes', '/credit-notes/create', '/credit-notes/'.$cn->credit_note_no] as $url) {
            $this->actingAs($none)->get($url)->assertForbidden();
        }
        $this->actingAs($this->userWith(['credit_note.view']))->get('/credit-notes/create')->assertForbidden();
        $this->actingAs($this->userWith(['credit_note.create']))->get('/credit-notes')->assertForbidden();
    }

    // sources
    public function test_the_credit_note_source_feeds_the_balance_and_the_ledger_including_the_last_day(): void
    {
        $this->assertContains(CreditNoteSource::class, array_map('get_class', app(BalanceSourceRegistry::class)->all()));
        [, $piece] = $this->product();
        $r = $this->retailer('100');
        $inv = $this->invoice($r, [[$piece, '10']]);
        $it = $this->item($inv);
        $a = $this->ret($inv, [[$it, '1']], ['date' => '2026-12-01']);
        $b = $this->ret($inv, [[$it, '2']], ['date' => '2026-12-15']);
        $gone = $this->ret($inv, [[$it, '3']], ['date' => '2026-12-10']);
        $this->svc()->void($gone, 'x', $this->boss);

        $bal = app(RetailerBalance::class)->for([$r->id])[$r->id];
        $this->assertSame('24.00', $bal['credited']);
        $this->assertSame('156.00', $bal['due']); // 100 + 80 - 24
        $src = new CreditNoteSource;
        $this->assertSame('credited', $src->kind());
        $this->assertSame(['debit' => '0.00', 'credit' => '24.00'], $src->totals([$r->id])[$r->id]);
        $other = $this->retailer();
        $this->assertSame([], $src->totals([$other->id]));
        $this->assertTrue($src->hasActivity($r->id));
        $this->assertFalse($src->hasActivity($other->id));

        $all = iterator_to_array($src->entries($r->id, Carbon::create(1970, 1, 1), Carbon::parse('2026-12-31')), false);
        $this->assertSame(['Credit note CN-000001', 'Credit note CN-000003', 'Credit note CN-000002'], array_map(fn ($e) => $e->description, $all));
        $this->assertSame([false, true, false], array_map(fn ($e) => $e->isVoid, $all));
        $this->assertSame(['0.00', '8.00', 'credit_note', $a->id], [$all[0]->debit, $all[0]->credit, $all[0]->sourceType, $all[0]->sourceId]);
        $last = iterator_to_array($src->entries($r->id, Carbon::parse('2026-12-10'), Carbon::parse('2026-12-15')), false);
        $this->assertSame([$gone->id, $b->id], array_map(fn ($e) => $e->sourceId, $last)); // both ends inclusive
        $this->assertCount(1, iterator_to_array($src->entries($r->id, Carbon::parse('2026-12-15'), Carbon::parse('2026-12-15')), false));
    }

    // 12 cost
    public function test_cost_is_not_exposed_without_the_cost_permission(): void
    {
        [, $piece] = $this->product();
        $inv = $this->invoice($this->retailer(), [[$piece, '10']]);
        $cn = $this->ret($inv, [[$this->item($inv), '3', 'damage']]);
        $viewer = $this->userWith(['credit_note.view']);

        $found = $this->svc()->find($cn->credit_note_no, $viewer);
        $plain = $found->items->sole()->invoiceItem;
        $this->assertArrayNotHasKey('cost_at_sale', $plain->getAttributes());
        $this->assertStringNotContainsString('cost_at_sale', json_encode($found->toArray()));
        $this->assertArrayNotHasKey('avg_cost', $plain->unit->product->getAttributes());

        $withCost = $this->svc()->find($cn->id, $this->boss)->items->sole()->invoiceItem;
        $this->assertSame('5.0000', (string) $withCost->cost_at_sale);
        $this->assertSame($cn->id, $this->svc()->find((string) $cn->id, $viewer)->id);
        $this->assertSame($inv->invoice_no, $found->invoice->invoice_no);
    }

    public function test_search_filters(): void
    {
        [, $piece] = $this->product();
        $a = $this->retailer();
        $b = $this->retailer();
        $ia = $this->invoice($a, [[$piece, '10']]);
        $ib = $this->invoice($b, [[$piece, '10']]);
        $n1 = $this->ret($ia, [[$this->item($ia), '1']], ['date' => '2026-12-01']);
        $n2 = $this->ret($ib, [[$this->item($ib), '1']], ['date' => '2026-12-10']);
        $n3 = $this->ret($ia, [[$this->item($ia), '1']], ['date' => '2026-12-15']);
        $this->svc()->void($n3, 'x', $this->boss);
        $ids = fn (array $f) => collect($this->svc()->search($f, $this->boss)->items())->pluck('id')->all();

        $this->assertSame([$n3->id, $n2->id, $n1->id], $ids([]));
        $this->assertSame([$n3->id, $n1->id], $ids(['retailer_id' => $a->id]));
        $this->assertSame([$n3->id], $ids(['status' => 'void']));
        $this->assertSame([$n2->id], $ids(['q' => 'CN-000002']));
        $this->assertSame([$n3->id, $n2->id], $ids(['from' => '2026-12-10', 'to' => '2026-12-15']));
        $this->assertSame([$n2->id, $n1->id], $ids(['to' => '2026-12-10']));
    }
}
