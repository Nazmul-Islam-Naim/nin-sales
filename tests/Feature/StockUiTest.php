<?php

namespace Tests\Feature;

use App\Domain\Stock\DamageService;
use App\Domain\Stock\StockCountService;
use App\Domain\Stock\StockWriter;
use App\Livewire\Products as PR;
use App\Livewire\Stock as S;
use App\Models\Category;
use App\Models\Damage;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockCount;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class StockUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-15 10:00:00');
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

    private function boss(): User
    {
        return $this->userWith(['stock.view', 'stock.adjust', 'damage.create', 'product.view', 'product.view_cost']);
    }

    private function product(string $name = 'Widget', string $min = '0'): Product
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => 'P'.uniqid(), 'name_en' => $name, 'category_id' => $cat->id, 'track_expiry' => false, 'min_stock' => $min]);
        $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);

        return $p;
    }

    private function recv(Product $p, string $qty, ?string $exp = null, string $cost = '5'): StockLot
    {
        $this->actingAs($this->boss());

        return DB::transaction(fn () => app(StockWriter::class)->receive($p, $qty, $exp, 'opening', null, $cost));
    }

    /** @return list<string> */
    private function locales(): array
    {
        return ['en', 'bn'];
    }

    private function assertNoRawKeys(string $html, string $ctx): void
    {
        $this->assertDoesNotMatchRegularExpression('/\bstock\.(errors|fields|actions|status|title|subtitle|tabs|types|reasons|sources|warnings|empty|toast)\./', $html, "raw key ($ctx)");
    }

    public function test_pages_render_with_lots_and_movements_in_bn_and_en_without_raw_keys(): void
    {
        $u = $this->boss();
        $p = $this->product('Widget', '5');
        $this->recv($p, '10', '2027-01-10');
        $this->recv($p, '3');
        app(StockCountService::class)->addRow($p->id, '7', 'recount', '2026-12-15', $u);
        $this->actingAs($u);
        $this->actingAs($u);
        app(DamageService::class)->create($p->id, null, '2', 'broken', null, '2026-12-15', $u);

        foreach ($this->locales() as $loc) {
            app()->setLocale($loc);
            foreach ([S\Index::class, S\Movements::class, S\Counts::class, S\Damages::class] as $cls) {
                $html = Livewire::actingAs($u)->test($cls)->assertOk()->assertSee('Widget')->html();
                $this->assertNoRawKeys($html, "$cls $loc");
            }
            $html = Livewire::actingAs($u)->test(PR\Index::class)->assertOk()->assertSee('Widget')->html();
            $this->assertNoRawKeys($html, "products index $loc");
            $html = Livewire::actingAs($u)->test(PR\Show::class, ['product' => $p->id])->assertOk()->assertSee('Widget')->html();
            $this->assertNoRawKeys($html, "products show $loc");
        }
        // 11 stock after 13 received, 2 damaged
        app()->setLocale('en');
        Livewire::actingAs($u)->test(S\Index::class)->assertSee('11');
    }

    public function test_forbidden_without_permission_and_no_nav_entry(): void
    {
        $none = $this->userWith(['product.view']);
        foreach ([S\Index::class, S\Movements::class, S\Counts::class, S\Damages::class] as $cls) {
            Livewire::actingAs($none)->test($cls)->assertForbidden();
        }
        $viewer = $this->userWith(['stock.view']);
        Livewire::actingAs($viewer)->test(S\Index::class)->assertOk();
        Livewire::actingAs($viewer)->test(S\Movements::class)->assertOk();
        Livewire::actingAs($viewer)->test(S\Counts::class)->assertForbidden();
        Livewire::actingAs($viewer)->test(S\Damages::class)->assertForbidden();

        $this->actingAs($none)->get('/account')->assertOk()->assertDontSee('href="/stock"', false);
        $this->actingAs($viewer)->get('/account')->assertOk()->assertSee('href="/stock"', false);
    }

    public function test_products_pages_hide_stock_without_stock_view(): void
    {
        $p = $this->product('Gadget Item');
        $this->recv($p, '10');
        $without = $this->userWith(['product.view']);
        $with = $this->userWith(['product.view', 'stock.view']);
        $label = __('products.stock');
        Livewire::actingAs($without)->test(PR\Index::class)->assertOk()->assertDontSee($label);
        Livewire::actingAs($with)->test(PR\Index::class)->assertOk()->assertSee($label);
        Livewire::actingAs($without)->test(PR\Show::class, ['product' => $p->id])->assertOk()->assertDontSee(__('stock.title.lots'));
        Livewire::actingAs($with)->test(PR\Show::class, ['product' => $p->id])->assertOk()->assertSee(__('stock.title.lots'));
    }

    public function test_counts_invalid_quantity_shows_bangla_message_and_saves_nothing(): void
    {
        app()->setLocale('bn');
        $p = $this->product();
        $this->recv($p, '5');
        $msg = __('stock.errors.counted_invalid');
        $this->assertStringNotContainsString('stock.errors', $msg);

        foreach (['', 'abc', '-1', '1.2345'] as $bad) {
            $c = Livewire::actingAs($this->boss())->test(S\Counts::class)
                ->call('pickProduct', $p->id)->set('countedQty', $bad)->call('addRow')
                ->assertHasErrors('countedQty')->assertSee($msg);
            $this->assertNoRawKeys($c->html(), "counted '$bad'");
        }
        $this->assertSame(0, StockCount::count());
        // no product picked
        Livewire::actingAs($this->boss())->test(S\Counts::class)->set('countedQty', '3')->call('addRow')
            ->assertHasErrors('productId')->assertSee(__('stock.errors.product_required'));
    }

    public function test_counts_add_row_adjust_one_and_adjusted_row_has_no_button(): void
    {
        $u = $this->boss();
        $p = $this->product();
        $lot = $this->recv($p, '10');

        $c = Livewire::actingAs($u)->test(S\Counts::class)
            ->call('pickProduct', $p->id)->set('countedQty', '7')->call('addRow')->assertHasNoErrors()
            ->assertSeeHtml('wire:click="open(\'one\'')
            ->assertSee(__('stock.actions.adjust_all'));
        $row = StockCount::firstOrFail();
        $this->assertSame('10.000', (string) $row->system_qty);

        $c->call('open', 'one', $row->id)->assertSet('dialog', 'one')->assertSee(__('stock.warnings.adjust_text'))
            ->call('confirm')->assertSet('dialog', '')->assertSet('dialogError', '');
        $this->assertTrue($row->fresh()->adjusted);
        $this->assertSame('7.000', (string) $lot->fresh()->quantity);
        $this->assertSame(1, StockMovement::where('type', 'adjustment')->count());

        $c->assertDontSeeHtml('wire:click="open(\'one\'')->assertDontSee(__('stock.actions.adjust_all'))->assertSee(__('stock.status.adjusted'));
    }

    public function test_counts_adjust_all_dialog_lists_rows_and_confirm_adjusts_every_one(): void
    {
        $u = $this->boss();
        $a = $this->product('Alpha');
        $b = $this->product('Beta');
        $la = $this->recv($a, '10');
        $lb = $this->recv($b, '4');
        $svc = app(StockCountService::class);
        $svc->addRow($a->id, '8', null, '2026-12-15', $u);
        $svc->addRow($b->id, '9', null, '2026-12-15', $u);

        Livewire::actingAs($u)->test(S\Counts::class)
            ->call('open', 'all')->assertSet('dialog', 'all')
            ->assertSee(__('stock.title.adjust_all'))->assertSee('Alpha')->assertSee('Beta')
            ->call('closeDialog')->assertSet('dialog', '');
        $this->assertSame(0, StockMovement::where('type', 'adjustment')->count());

        Livewire::actingAs($u)->test(S\Counts::class)->call('open', 'all')->call('confirm')->assertSet('dialog', '')
            ->assertDontSee(__('stock.actions.adjust_all'));
        $this->assertSame('8.000', (string) $la->fresh()->quantity);
        $this->assertSame('9.000', (string) $lb->fresh()->quantity);
        $this->assertSame(0, StockCount::where('adjusted', false)->count());
    }

    public function test_counts_adjust_actions_forbidden_without_stock_adjust(): void
    {
        $viewer = $this->userWith(['stock.view', 'damage.create']);
        Livewire::actingAs($viewer)->test(S\Damages::class)->assertOk();
        $this->actingAs($viewer)->get('/stock/counts')->assertForbidden();
    }

    public function test_damage_more_than_stock_shows_not_enough_message_in_bn_and_en(): void
    {
        $p = $this->product('Soap');
        $lot = $this->recv($p, '5');
        foreach ($this->locales() as $loc) {
            app()->setLocale($loc);
            $c = Livewire::actingAs($this->boss())->test(S\Damages::class)
                ->call('toggleForm')->call('pickProduct', $p->id)->set('quantity', '99')->set('reasonCode', 'broken')
                ->call('save')->assertHasErrors('form');
            $html = $c->html();
            $this->assertNoRawKeys($html, "damage $loc");
            $this->assertStringNotContainsString('stock.errors.insufficient', $html);
            $expected = $loc === 'bn' ? 'যথেষ্ট নয়' : 'Not enough stock for Soap';
            $this->assertStringContainsString($expected, $html, "message ($loc)");
            $this->assertStringContainsString('Soap', $html);
        }
        $this->assertSame('5.000', (string) $lot->fresh()->quantity);
        $this->assertSame(0, Damage::count());
    }

    public function test_damage_validation_messages_and_successful_save(): void
    {
        $p = $this->product('Soap');
        $lot = $this->recv($p, '5', null, '4');
        $c = Livewire::actingAs($this->boss())->test(S\Damages::class)->call('toggleForm')->call('save')
            ->assertHasErrors(['productId', 'quantity', 'reasonCode']);
        $this->assertNoRawKeys($c->html(), 'damage validation');

        $c->call('pickProduct', $p->id)->set('lotId', (string) $lot->id)->set('quantity', '2')->set('reasonCode', 'lost')->call('save')
            ->assertHasNoErrors()->assertSet('formOpen', false);
        $this->assertSame('3.000', (string) $lot->fresh()->quantity);
        $this->assertSame(1, Damage::count());
    }

    public function test_damage_loss_value_only_with_view_cost(): void
    {
        $p = $this->product('Soap');
        $this->recv($p, '10', null, '4');
        app(DamageService::class)->create($p->id, null, '3', 'broken', null, '2026-12-15', $this->boss());
        $loss = __('stock.fields.loss');

        Livewire::actingAs($this->userWith(['damage.create']))->test(S\Damages::class)->assertOk()->assertSee('Soap')->assertDontSee($loss);
        Livewire::actingAs($this->userWith(['damage.create', 'product.view_cost']))->test(S\Damages::class)->assertSee($loss)->assertSee('12');
    }

    public function test_products_index_runs_a_constant_number_of_queries_for_stock(): void
    {
        $u = $this->boss();
        $count = function () use ($u): int {
            $n = 0;
            DB::listen(function ($q) use (&$n) { // only stock queries: the per-product avg_cost lookup belongs to spec 006
                if (str_contains($q->sql, 'stock_')) {
                    $n++;
                }
            });
            Livewire::actingAs($u)->test(PR\Index::class)->assertOk();

            return $n;
        };
        foreach (range(1, 3) as $i) {
            $this->recv($this->product("A$i", '5'), '4');
        }
        $few = $count();
        foreach (range(1, 9) as $i) {
            $this->recv($this->product("B$i", '5'), '4');
        }
        $many = $count();
        $this->assertSame($few, $many, "stock queries with 3 products: $few, with 12: $many");
    }
}
