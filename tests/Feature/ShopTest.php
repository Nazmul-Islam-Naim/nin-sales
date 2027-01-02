<?php

namespace Tests\Feature;

use App\Domain\Settings\SettingService;
use App\Domain\Shop\WebsiteRequestService;
use App\Livewire\Settings\Website;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WebsiteRequest;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

// spec: 029-public-catalog-website
class ShopTest extends TestCase
{
    use RefreshDatabase;

    private User $boss;

    private Category $food;

    private Product $soap;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $this->boss = User::factory()->create(['is_super_admin' => true]);
        $this->food = Category::create(['name_en' => 'Food', 'name_bn' => 'খাবার']);
        $this->soap = $this->product('Soap', 'সাবান', Category::create(['name_en' => 'Care', 'name_bn' => 'যত্ন']));
        RateLimiter::clear('shop-ip:127.0.0.1');
    }

    private function product(string $en, string $bn, Category $cat, array $with = []): Product
    {
        $p = Product::create($with + ['sku' => 'SKU-'.$en, 'name_en' => $en, 'name_bn' => $bn, 'category_id' => $cat->id, 'min_stock' => '4321']);
        $p->forceFill(['avg_cost' => '37.7300'])->save();
        $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => '55.50', 'wholesale_price' => '41.17']);
        $p->units()->create(['unit_name' => 'Carton', 'qty_in_base' => 24, 'mrp' => '1300', 'wholesale_price' => '987.65']);

        return $p;
    }

    private function open(): void
    {
        app(SettingService::class)->set('website_enabled', '1', $this->boss);
    }

    private function unit(?Product $p = null, string $name = 'Piece'): ProductUnit
    {
        return ($p ?? $this->soap)->units()->where('unit_name', $name)->first();
    }

    private function add(ProductUnit $u, string $qty = '3', bool $more = true): TestResponse
    {
        return $this->post('/shop/list', ['unit_id' => $u->id, 'qty' => $qty] + ($more ? ['add' => '1'] : []));
    }

    private function send(array $with = []): TestResponse
    {
        $this->get('/shop/request')->assertOk();

        return $this->post('/shop/request', $with + [
            'type' => 'order', 'name' => 'Karim', 'phone' => '01712-345678', 'submit_token' => (string) Str::uuid(), 'sum' => (string) array_sum(session('shop.sum')),
        ]);
    }

    public function test_the_site_is_off_by_default(): void
    {
        foreach (['/shop', '/shop/products/'.$this->soap->id, '/shop/request', '/shop/request/done'] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->add($this->unit())->assertNotFound();
        $this->post('/shop/request')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/shop')->assertNotFound();
    }

    public function test_only_a_settings_manager_switches_it_and_it_is_audited(): void
    {
        $this->actingAs(User::factory()->create())->get('/settings/website')->assertForbidden();
        Livewire::actingAs($this->boss)->test(Website::class)->assertSet('enabled', false)->set('enabled', true)->call('save');

        $this->assertTrue(app(SettingService::class)->bool('website_enabled'));
        $this->assertSame(['website_enabled' => '1'], AuditLog::where('action', 'settings.changed')->sole()->new_values);
        $this->actingAs($this->boss)->get('/settings')->assertSee('/settings/website');
    }

    public function test_a_settings_manager_previews_the_closed_site_but_cannot_send(): void
    {
        $this->actingAs($this->boss)->get('/shop')->assertOk()->assertSee(__('shop.preview'))->assertSee('Soap');
        $this->add($this->unit())->assertSessionHas('shop_ok');
        $this->get('/shop/request')->assertSee(__('shop.preview_no_send'));
        $this->post('/shop/request')->assertNotFound();
        $this->open();
        $this->get('/shop')->assertDontSee(__('shop.preview'));
    }

    public function test_only_visible_products_appear(): void
    {
        $this->open();
        $hidden = [
            $this->product('Secret', 'গোপন', $this->food, ['show_on_website' => false]),
            $this->product('Retired', 'পুরোনো', $this->food, ['is_active' => false]),
            tap($this->product('Deleted', 'মোছা', $this->food))->delete(),
        ];
        $page = $this->get('/shop')->assertOk()->assertSee('Soap')->assertDontSee('Food'); // a category with nothing to show is left out
        foreach ($hidden as $p) {
            $page->assertDontSee($p->name_en);
            $this->get('/shop/products/'.$p->id)->assertNotFound();
            $this->add($this->unit($p))->assertSessionHasErrors('qty');
        }
    }

    public function test_category_includes_children_and_search_works_in_both_languages(): void
    {
        $this->open();
        $this->product('Biscuit', 'বিস্কুট', Category::create(['name_en' => 'Snacks', 'parent_id' => $this->food->id]));

        $this->get('/shop?category='.$this->food->id)->assertSee('Biscuit')->assertDontSee('Soap');
        $this->get('/shop?q=bisc')->assertSee('Biscuit')->assertDontSee('Soap');
        $this->withCookie('locale', 'bn')->get('/shop?q='.urlencode('সাবান'))->assertSee('সাবান')->assertDontSee('বিস্কুট')->assertSee('৫৫.৫০');
        $this->get('/shop?q=%25')->assertSee(__('shop.no_match', locale: 'bn'));
        $this->get('/shop?q[]=x&category=abc')->assertOk();
    }

    public function test_no_page_leaks_wholesale_price_cost_or_stock(): void
    {
        $this->open();
        $this->add($this->unit());
        foreach (['/shop', '/shop/products/'.$this->soap->id, '/shop/request'] as $url) {
            $html = $this->get($url)->assertOk()->assertSee('55.50')->getContent();
            foreach (['41.17', '987.65', '37.73', '4321', 'SKU-'] as $secret) {
                $this->assertStringNotContainsString($secret, $html, "$secret on $url");
            }
        }
    }

    public function test_the_list_adds_changes_and_removes(): void
    {
        $this->open();
        $u = $this->unit();
        $this->add($u, '2');
        $this->add($u, '১.৫');
        $this->assertSame([$u->id => '3.500'], session('shop.list'));
        $this->add($u, '7', false);
        $this->assertSame([$u->id => '7.000'], session('shop.list'));
        foreach (['-1', 'abc', '1.2345', '100000', ''] as $bad) {
            $this->add($u, $bad)->assertSessionHasErrors('qty');
        }
        $this->assertSame([$u->id => '7.000'], session('shop.list'));
        $this->add($u, '0', false);
        $this->assertSame([], session('shop.list'));
    }

    public function test_a_request_is_stored_with_a_price_snapshot_and_changes_nothing_else(): void
    {
        $this->open();
        $this->add($this->unit(), '3');
        $this->add($this->unit(name: 'Carton'), '2');
        $this->send(['type' => 'quotation', 'name' => 'করিম', 'phone' => '+৮৮০১৭১২৩৪৫৬৭৮', 'note' => '<b>hi</b>'])->assertRedirect('/shop/request/done');

        $r = WebsiteRequest::with('items')->sole();
        $this->assertSame(['quotation', 'করিম', '01712345678', 'new'], [$r->type, $r->name, $r->phone, $r->fresh()->status]);
        $this->assertSame([['Soap', 'Piece', '3.000', '55.50'], ['Soap', 'Carton', '2.000', '1300.00']], $r->items->map(fn ($i) => [$i->product_name, $i->unit_name, $i->qty, $i->mrp])->all());
        $this->get('/shop/request/done')->assertSee($r->reference);
        $this->get('/shop/request/done')->assertRedirect('/shop');
        $this->assertNull(session('shop.list'));
        $this->assertSame(0, Invoice::count() + StockMovement::count());

        $this->unit(name: 'Carton')->delete(); // a request never blocks editing the product
        $this->assertSame('Carton', $r->items()->whereNull('product_unit_id')->sole()->unit_name);
    }

    public function test_name_phone_and_a_product_are_required(): void
    {
        $this->open();
        $this->send()->assertSessionHasErrors('list');
        $this->add($this->unit());
        $this->send(['name' => '', 'phone' => '01212345678'])->assertSessionHasErrors(['name', 'phone']);
        $this->send(['name' => ['x'], 'phone' => ['x'], 'type' => 'gift'])->assertSessionHasErrors(['name', 'phone', 'type']);
        $this->assertSame(0, WebsiteRequest::count());
        $this->assertCount(1, session('shop.list'));
    }

    public function test_a_product_hidden_after_it_was_added_is_dropped(): void
    {
        $this->open();
        $this->add($this->unit());
        $this->soap->update(['show_on_website' => false]);
        $this->get('/shop/request')->assertSee(__('shop.list_empty'));
        $this->send()->assertSessionHasErrors('list');
    }

    public function test_wrong_sum_and_hidden_field_store_nothing(): void
    {
        $this->open();
        $this->add($this->unit());
        $this->send(['sum' => '99'])->assertSessionHasErrors('sum');
        $this->send(['sum' => ''])->assertSessionHasErrors('sum');
        $this->send(['website' => 'http://spam.test'])->assertRedirect('/shop/request/done');
        $this->assertSame(0, WebsiteRequest::count());
    }

    public function test_hourly_limits_per_phone_and_per_address(): void
    {
        $this->open();
        $u = $this->unit();
        foreach (range(1, WebsiteRequestService::PER_PHONE) as $_) {
            $this->add($u);
            $this->send()->assertSessionHasNoErrors();
        }
        $this->add($u);
        $this->send()->assertSessionHasErrors('list');
        foreach (range(WebsiteRequestService::PER_PHONE + 1, WebsiteRequestService::PER_IP) as $i) {
            $this->add($u);
            $this->send(['phone' => '0181234567'.($i % 10)])->assertSessionHasNoErrors();
        }
        $this->add($u);
        $this->send(['phone' => '01912345678'])->assertSessionHasErrors('list');
        $this->assertSame(WebsiteRequestService::PER_IP, WebsiteRequest::count());

        $this->travel(61)->minutes();
        $this->send()->assertSessionHasNoErrors();
    }

    public function test_the_same_form_sent_twice_makes_one_request(): void
    {
        $this->open();
        $this->add($this->unit());
        $token = (string) Str::uuid();
        $this->send(['submit_token' => $token]);
        $first = session('shop_reference');
        $this->send(['submit_token' => $token, 'sum' => 'x'])->assertRedirect('/shop/request/done');
        $this->assertSame($first, session('shop_reference'));
        $this->assertSame(1, WebsiteRequest::count());
    }

    public function test_bangla_and_english_texts_match(): void
    {
        $keys = fn (string $l) => array_keys(Arr::dot(require lang_path("$l/shop.php")));
        $this->assertSame($keys('en'), $keys('bn'));
    }
}
