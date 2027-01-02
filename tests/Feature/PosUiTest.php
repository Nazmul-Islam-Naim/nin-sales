<?php

namespace Tests\Feature;

use App\Domain\Retailers\RetailerBalance;
use App\Domain\Stock\StockWriter;
use App\Livewire\Pos;
use App\Models\Account;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\StockLot;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

// contract: 016-pos v2
class PosUiTest extends TestCase
{
    use DatabaseMigrations; // same reason as PosTest: real level-0 connection for numbers and stock

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Account::where('type', 'cash')->exists() || Account::forceCreate(['name' => 'Cash', 'type' => 'cash', 'is_default' => true, 'is_active' => true]);
        $this->boss = $this->userWith(['pos.use', 'invoice.create', 'invoice.view', 'invoice.print', 'invoice.change_price', 'retailer.update', 'product.view_cost']);
        $this->actingAs($this->boss);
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

    /** @return array{0: Product, 1: ProductUnit} product and its piece unit (list 8) */
    private function product(string $sku = 'P1'): array
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => $sku, 'name_en' => "Soap $sku", 'name_bn' => "সাবান $sku", 'category_id' => $cat->id, 'is_active' => true]);
        $piece = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8, 'barcode' => "pc-$sku"]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => '4.4444']);

        return [$p, $piece];
    }

    private function lot(Product $p, string $qty): StockLot
    {
        return DB::transaction(fn () => app(StockWriter::class)->receive($p, $qty, null, 'opening', null, '4.4444'));
    }

    private function retailer(string $limit = '100000', bool $active = true, ?string $name = null): Retailer
    {
        return Retailer::create(['code' => 'R-'.uniqid(), 'shop_name' => $name ?? 'Shop '.uniqid(), 'phone' => '01'.random_int(100000000, 999999999), 'credit_limit' => $limit, 'opening_due' => '0', 'is_active' => $active]);
    }

    private function pos(?User $u = null): Testable
    {
        return Livewire::actingAs($u ?? $this->boss)->test(Pos\Index::class);
    }

    /** Call a component method and give back what the browser would receive. */
    private function rpc(Testable $c, string $method, mixed ...$args): mixed
    {
        $c->call($method, ...$args)->assertOk();

        return $c->effects['returns'][0];
    }

    /**
     * The payload pos.js sends: 2 pieces at list price (total 16.00) unless overridden.
     *
     * @return array<string, mixed>
     */
    private function cart(Retailer $r, ProductUnit $u, array $over = [], array $item = []): array
    {
        return array_merge([
            'retailer_id' => $r->id, 'token' => uniqid('tok-'),
            'items' => [array_merge(['unit_id' => $u->id, 'quantity' => '2', 'unit_price' => '8.00', 'discount' => ''], $item)],
            'discount_type' => 'amount', 'discount_value' => '', 'received' => '', 'confirmed' => false,
        ], $over);
    }

    private function assertNothingSaved(): void
    {
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, Payment::count());
    }

    // 1
    public function test_lookup_returns_the_exact_barcode_row_and_nothing_for_an_unknown_one(): void
    {
        [, $piece] = $this->product();
        $c = $this->pos();

        $rows = $this->rpc($c, 'lookup', 'pc-P1');

        $this->assertSame([$piece->id], array_column($rows, 'unit_id'));
        $this->assertTrue($rows[0]['exact']);
        $this->assertSame([], $this->rpc($c, 'lookup', '999999999999'));
    }

    // 3, 8
    public function test_save_creates_a_pos_invoice_and_returns_a_printable_url_and_next_token(): void
    {
        [$p, $piece] = $this->product();
        $lot = $this->lot($p, '10');
        $r = $this->retailer();
        $c = $this->pos();
        $token = $c->get('token');
        $this->assertNotSame('', $token);

        $res = $this->rpc($c, 'save', $this->cart($r, $piece, ['token' => $token, 'received' => '16.00']));

        $inv = Invoice::sole();
        $this->assertSame(['ok', $inv->id, $inv->invoice_no], [$res['status'], $res['invoice_id'], $res['invoice_no']]);
        $this->assertSame('pos', $inv->source);
        $this->assertSame('8.000', (string) $lot->fresh()->quantity);
        $this->assertSame(route('invoices.print', $inv->id), $res['print_url']);
        $this->assertNotEmpty($res['next_token']);
        $this->assertNotSame($token, $res['next_token']);
        $this->actingAs($this->boss)->get($res['print_url'])->assertOk()->assertSee($inv->invoice_no);
    }

    // 8
    public function test_save_gives_no_print_url_without_invoice_print(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');

        $res = $this->rpc($this->pos($this->userWith(['pos.use', 'invoice.create'])), 'save', $this->cart($this->retailer(), $piece));

        $this->assertSame('ok', $res['status']);
        $this->assertNull($res['print_url']);
    }

    // 4
    public function test_short_stock_returns_an_error_naming_the_product_and_saves_nothing(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '3');

        $res = $this->rpc($this->pos(), 'save', $this->cart($this->retailer(), $piece, ['received' => '10'], ['quantity' => '4']));

        $this->assertSame('error', $res['status']);
        $this->assertStringContainsString('সাবান P1 (available 3)', $res['message']);

        app()->setLocale('bn');
        $res = $this->rpc($this->pos(), 'save', $this->cart($this->retailer(), $piece, ['received' => '10'], ['quantity' => '4']));
        $this->assertStringContainsString('সাবান P1 (আছে ৩)', $res['message']);
        $this->assertNothingSaved();
    }

    // 5
    public function test_over_limit_returns_confirm_then_saves_when_confirmed(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $cart = $this->cart($this->retailer('10'), $piece);
        $c = $this->pos();

        $res = $this->rpc($c, 'save', $cart);

        $this->assertSame('confirm', $res['status']);
        $this->assertNotEmpty($res['message']);
        $this->assertStringNotContainsString('invoices.', $res['message']);
        $this->assertNothingSaved();

        $res = $this->rpc($c, 'save', ['confirmed' => true] + $cart);

        $this->assertSame('ok', $res['status']);
        $this->assertTrue(Invoice::sole()->over_limit);
    }

    // 6
    public function test_amount_received_is_recorded_up_to_the_total_and_the_rest_stays_due(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '100');
        $c = $this->pos();

        // total is 16.00; received => recorded as paid. Empty = all due, more than total = change, never payment.
        foreach (['10' => '10.00', '' => '0.00', '0' => '0.00', '16.00' => '16.00', '500' => '16.00', '১০' => '10.00', '1,000' => '16.00'] as $received => $paid) {
            $r = $this->retailer();

            $res = $this->rpc($c, 'save', $this->cart($r, $piece, ['received' => (string) $received]));

            $this->assertSame('ok', $res['status'], "received '$received'");
            $this->assertSame($paid, (string) Invoice::find($res['invoice_id'])->paid_amount, "received '$received'");
            $this->assertSame($paid, bcadd((string) Payment::where('invoice_id', $res['invoice_id'])->sum('amount'), '0', 2), "received '$received'");
            $this->assertSame(bcsub('16', $paid, 2), app(RetailerBalance::class)->for([$r->id])[$r->id]['due'], "received '$received'");
        }
    }

    // 6
    public function test_the_payment_cap_uses_the_total_after_line_and_invoice_discounts(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');

        // 16 - 1 line discount = 15, less 10% = 13.50
        $res = $this->rpc($this->pos(), 'save', $this->cart($this->retailer(), $piece, ['discount_type' => 'percent', 'discount_value' => '10', 'received' => '100'], ['discount' => '1']));

        $this->assertSame('ok', $res['status']);
        $inv = Invoice::sole();
        $this->assertSame(['13.50', '13.50'], [(string) $inv->total, (string) $inv->paid_amount]);
    }

    // 6
    public function test_an_unparsable_amount_received_is_rejected(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $r = $this->retailer();
        $c = $this->pos();

        foreach (['abc', '-5', '1.234'] as $received) {
            $res = $this->rpc($c, 'save', $this->cart($r, $piece, ['received' => $received]));

            $this->assertSame('error', $res['status'], $received);
            $this->assertArrayHasKey('received', $res['errors'], $received);
        }
        $this->assertNothingSaved();
    }

    // 7
    public function test_price_input_and_forged_price_need_change_price_permission(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $clerk = $this->userWith(['pos.use', 'invoice.create']);
        $this->pos()->assertSeeHtml('x-model="r.unit_price"');

        $c = $this->pos($clerk)->assertDontSeeHtml('x-model="r.unit_price"');
        $res = $this->rpc($c, 'save', $this->cart($this->retailer(), $piece, item: ['unit_price' => '1']));

        $this->assertSame('error', $res['status']);
        $this->assertArrayHasKey('items.0.unit_price', $res['errors']);
        $this->assertNothingSaved();
    }

    // 9
    public function test_quick_add_creates_and_returns_a_retailer_with_a_normalised_phone(): void
    {
        $res = $this->rpc($this->pos(), 'quickAdd', ['shop_name' => 'New Shop', 'phone' => '+৮৮০ ১৭১১-২২৩৩৪৪', 'area_id' => '', 'credit_limit' => '99999', 'opening_due' => '500']);

        $this->assertTrue($res['ok']);
        $r = Retailer::sole();
        $this->assertSame('01711223344', $r->phone);
        $this->assertSame(['0.00', '0.00'], [bcadd((string) $r->credit_limit, '0', 2), bcadd((string) $r->opening_due, '0', 2)], 'only name, phone and area are accepted');
        $this->assertSame(['id' => $r->id, 'name' => "New Shop ($r->code)", 'due' => '0.00', 'limit' => '0.00', 'available' => '0.00'], $res['retailer']);
    }

    // 9
    public function test_quick_add_rejects_bad_or_duplicate_data_by_field(): void
    {
        $this->retailer(name: 'Old')->update(['phone' => '01711223344']);
        $c = $this->pos();

        foreach ([
            'phone' => ['shop_name' => 'A', 'phone' => '12345'],
            'shop_name' => ['shop_name' => '  ', 'phone' => '01811223344'],
        ] as $field => $data) {
            $res = $this->rpc($c, 'quickAdd', $data);
            $this->assertFalse($res['ok'], $field);
            $this->assertSame([$field], array_keys($res['errors']));
        }

        $res = $this->rpc($c, 'quickAdd', ['shop_name' => 'B', 'phone' => '8801711223344']);
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('Old', $res['errors']['phone']);
        $this->assertSame(1, Retailer::count());
    }

    // 9
    public function test_quick_add_is_hidden_and_forbidden_without_retailer_update(): void
    {
        $this->pos()->assertSeeHtml('openQuickAdd()');

        $this->pos($this->userWith(['pos.use', 'invoice.create']))->assertDontSeeHtml('openQuickAdd()')
            ->call('quickAdd', ['shop_name' => 'A', 'phone' => '01711223344'])->assertForbidden();

        $this->assertSame(0, Retailer::count());
    }

    // 9
    public function test_retailer_picker_returns_only_active_matches_capped_at_eight(): void
    {
        foreach (range(1, 9) as $n) {
            $this->retailer(name: "Alpha $n");
        }
        $off = $this->retailer(active: false, name: 'Alpha 0');
        $c = $this->pos();

        $rows = $this->rpc($c, 'retailers', ' Alpha ');

        $this->assertCount(8, $rows);
        $this->assertSame(['id', 'code', 'shop_name', 'phone'], array_keys($rows[0]));
        $this->assertNotContains($off->id, array_column($rows, 'id'));
        $this->assertSame([], $this->rpc($c, 'retailers', '  '));
        $this->assertNull($this->rpc($c, 'retailerInfo', $off->id));
    }

    // 10
    public function test_a_restored_cart_gets_current_price_and_stock_and_is_revalidated_on_save(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        [$gone, $goneUnit] = $this->product('P2');
        $clerk = $this->userWith(['pos.use', 'invoice.create']);
        $stale = $this->cart($this->retailer(), $piece);
        $piece->update(['wholesale_price' => 9]);
        $gone->update(['is_active' => false]);
        $c = $this->pos($clerk);

        $rows = $this->rpc($c, 'refreshUnits', [(string) $piece->id, $goneUnit->id, 'junk', ['x']]);

        $this->assertSame([$piece->id], array_column($rows, 'unit_id'));
        $this->assertSame(['9.00', '10.000'], [$rows[0]['price'], $rows[0]['available_base']]);

        $res = $this->rpc($c, 'save', $stale); // still carries the old price
        $this->assertArrayHasKey('items.0.unit_price', $res['errors']);

        $res = $this->rpc($c, 'save', $this->cart($this->retailer(), $goneUnit));
        $this->assertArrayHasKey('items.0.product_unit_id', $res['errors']);
        $this->assertNothingSaved();
    }

    // 11
    public function test_saving_twice_with_the_same_token_makes_one_invoice_and_one_payment(): void
    {
        [$p, $piece] = $this->product();
        $lot = $this->lot($p, '2'); // the first save takes all the stock: the repeat must not report it short
        $cart = $this->cart($this->retailer(), $piece, ['received' => '16']);
        $c = $this->pos();

        $first = $this->rpc($c, 'save', $cart);
        $second = $this->rpc($c, 'save', $cart);

        $this->assertSame(['ok', 'ok'], [$first['status'], $second['status']]);
        $this->assertSame($first['invoice_id'], $second['invoice_id']);
        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame('0.000', (string) $lot->fresh()->quantity);
    }

    // 12
    public function test_page_and_menu_follow_permissions(): void
    {
        $seller = $this->userWith(['pos.use', 'invoice.create']);
        $none = $this->userWith(['product.view']);

        $this->actingAs($seller)->get('/pos')->assertOk()->assertSee('x-data="pos(', false);
        $this->actingAs($seller)->get('/account')->assertOk()->assertSee('href="/pos"', false);
        $this->actingAs($none)->get('/pos')->assertForbidden();
        $this->actingAs($none)->get('/account')->assertOk()->assertDontSee('href="/pos"', false);
        $this->pos($none)->assertForbidden();

        auth()->logout();
        $this->get('/pos')->assertRedirect('/login');
    }

    // 12
    public function test_every_component_method_rechecks_permissions(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $r = $this->retailer();
        $calls = [
            'lookup' => ['Soap'], 'refreshUnits' => [[$piece->id]], 'retailers' => ['Shop'], 'retailerInfo' => [$r->id],
            'quickAdd' => [['shop_name' => 'A', 'phone' => '01711223344']], 'save' => [$this->cart($r, $piece)],
        ];

        // either permission alone is not enough
        foreach ([['pos.use', 'retailer.update'], ['invoice.create', 'retailer.update']] as $keys) {
            $revoked = $this->userWith($keys);
            foreach ($calls as $method => $args) {
                $c = $this->pos(); // page was opened while permitted
                $this->actingAs($revoked);
                $c->call($method, ...$args)->assertForbidden();
            }
        }
        $this->assertNothingSaved();
        $this->assertSame(1, Retailer::count());
    }

    // 12
    public function test_cost_is_absent_from_page_state_and_responses_without_view_cost(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $r = $this->retailer();
        $seller = $this->userWith(['pos.use', 'invoice.create', 'invoice.view', 'invoice.print']);

        $page = $this->pos($seller);
        $blobs = [$page->html(), json_encode($page->snapshot), $this->actingAs($seller)->get('/pos')->getContent()];
        foreach ([['lookup', 'Soap'], ['refreshUnits', [$piece->id]], ['retailerInfo', $r->id], ['save', $this->cart($r, $piece)]] as [$method, $arg]) {
            $c = $this->pos($seller);
            $blobs[] = json_encode($this->rpc($c, $method, $arg)).json_encode($c->snapshot).json_encode($c->effects);
        }
        $this->assertSame('4.4444', (string) InvoiceItem::sole()->cost_at_sale, 'the sale did snapshot a cost');

        foreach ($blobs as $i => $blob) {
            foreach (['cost_at_sale', 'avg_cost', 'unit_cost', '4.4444'] as $needle) {
                $this->assertStringNotContainsString($needle, $blob, "blob $i leaks $needle");
            }
        }
    }

    public function test_no_raw_translation_keys_on_the_page_in_bn_and_en(): void
    {
        $this->assertSame(array_keys(require lang_path('en/pos.php')), array_keys(require lang_path('bn/pos.php')));

        foreach (['en', 'bn'] as $locale) {
            app()->setLocale($locale);

            // "pos.cart.", "pos.last." etc. never reach the HTML: pos.js builds its storage keys itself
            $this->assertDoesNotMatchRegularExpression('/(?<![\w-])(pos|invoices\.(title|fields|actions|warnings))\.[a-z_]+/', $this->pos()->html(), $locale);
        }
    }
}
