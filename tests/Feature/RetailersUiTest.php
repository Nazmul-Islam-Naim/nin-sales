<?php

namespace Tests\Feature;

use App\Domain\Retailers\RetailerService;
use App\Livewire\Retailers as Pages;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RetailersUiTest extends TestCase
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

    private function retailer(array $over = []): Retailer
    {
        return app(RetailerService::class)->create($over + ['shop_name' => 'Rahim Store', 'phone' => '01711111111', 'credit_limit' => '5000', 'opening_due' => '0'], $this->editor());
    }

    public function test_all_pages_render_with_rows(): void
    {
        $u = $this->editor();
        $r = $this->retailer(['shop_name' => 'Rahim Store']);
        Livewire::actingAs($u)->test(Pages\Index::class)->assertSee('Rahim Store')->assertSee($r->code);
        Livewire::actingAs($u)->test(Pages\Show::class, ['retailer' => $r->id])->assertSee('Rahim Store')->assertSee($r->code);
        Livewire::actingAs($u)->test(Pages\Form::class)->assertOk();
        Livewire::actingAs($u)->test(Pages\Form::class, ['retailer' => $r->id])->assertSet('shopName', 'Rahim Store');
        Area::create(['name' => 'Mirpur']);
        Livewire::actingAs($u)->test(Pages\AreaModal::class)->call('show')->assertSee('Mirpur');
    }

    public function test_credit_limit_readonly_and_forged_value_ignored_without_permission(): void
    {
        $r = $this->retailer(['credit_limit' => '5000']);
        $u = $this->editor(false);

        $t = Livewire::actingAs($u)->test(Pages\Form::class, ['retailer' => $r->id]);
        $this->assertMatchesRegularExpression('/<input[^>]*name="creditLimit"[^>]*readonly|<input[^>]*readonly[^>]*name="creditLimit"/', $t->html());
        $t->set('creditLimit', '999999')->set('shopName', 'Renamed')->call('save')->assertHasNoErrors();

        $r->refresh();
        $this->assertSame('Renamed', $r->shop_name);
        $this->assertEquals(5000, $r->credit_limit);
        $this->assertSame(0, AuditLog::where('action', 'like', '%credit_limit%')->where('created_at', '>=', now()->subMinute())->where('user_id', $u->id)->count());
    }

    public function test_credit_limit_editable_with_permission(): void
    {
        $r = $this->retailer(['credit_limit' => '5000']);
        $t = Livewire::actingAs($this->editor())->test(Pages\Form::class, ['retailer' => $r->id]);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="creditLimit"[^>]*readonly/', $t->html());
        $t->set('creditLimit', '7000')->call('save')->assertHasNoErrors();
        $this->assertEquals(7000, $r->fresh()->credit_limit);
    }

    public function test_opening_due_change_requires_reason(): void
    {
        $r = $this->retailer(['opening_due' => '100']);
        $t = Livewire::actingAs($this->editor())->test(Pages\Form::class, ['retailer' => $r->id])
            ->assertDontSee(__('retailers.reason_hint'))
            ->set('openingDue', '250')->call('save')->assertHasErrors(['reason']);
        $this->assertEquals(100, $r->fresh()->opening_due);

        $t->set('reason', 'Correction')->call('save')->assertHasNoErrors();
        $this->assertEquals(250, $r->fresh()->opening_due);
    }

    public function test_over_limit_and_advance_show_text_in_html(): void
    {
        $u = $this->editor();
        $over = $this->retailer(['shop_name' => 'Over Shop', 'phone' => '01722222222', 'credit_limit' => '100', 'opening_due' => '500']);
        $adv = $this->retailer(['shop_name' => 'Adv Shop', 'phone' => '01733333333', 'opening_due' => '-300']);

        Livewire::actingAs($u)->test(Pages\Index::class)
            ->assertSeeHtml(__('retailers.over_limit'))
            ->assertSeeHtml(__('retailers.advance'));
        Livewire::actingAs($u)->test(Pages\Show::class, ['retailer' => $over->id])->assertSeeHtml(__('retailers.over_limit_warning'));
        Livewire::actingAs($u)->test(Pages\Show::class, ['retailer' => $adv->id])->assertSeeHtml(__('retailers.advance'));
    }

    public function test_nav_entry_only_with_retailer_view(): void
    {
        $this->actingAs($this->userWith(['product.view']))->get('/account')->assertOk()->assertDontSee('href="/retailers"', false);
        $this->actingAs($this->userWith(['retailer.view']))->get('/account')->assertOk()->assertSee('href="/retailers"', false);
    }

    public function test_duplicate_chip_shows_and_save_still_works(): void
    {
        $a = Area::create(['name' => 'Mirpur']);
        $this->retailer(['shop_name' => 'Same Name', 'area_id' => $a->id]);
        $t = Livewire::actingAs($this->editor())->test(Pages\Form::class)
            ->set('shopName', 'Same Name')->set('areaId', (string) $a->id)->set('phone', '01744444444');
        $t->assertSeeHtml('role="status"')->assertSee(explode(':', __('retailers.duplicate_hint'))[0]);
        $t->call('save')->assertHasNoErrors();
        $this->assertSame(2, Retailer::where('shop_name', 'Same Name')->count());
    }
}
