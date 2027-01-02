<?php

namespace Tests\Feature;

use App\Domain\Suppliers\SupplierService;
use App\Livewire\Suppliers as Pages;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SuppliersUiTest extends TestCase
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

    private function supplier(array $over = []): Supplier
    {
        return app(SupplierService::class)->create($over + ['name' => 'Karim Traders', 'phone' => '01711111111', 'opening_due' => '0'], $this->editor());
    }

    public function test_all_pages_render_with_rows(): void
    {
        $u = $this->editor();
        $s = $this->supplier();
        Livewire::actingAs($u)->test(Pages\Index::class)->assertSee('Karim Traders')->assertSee($s->code);
        Livewire::actingAs($u)->test(Pages\Show::class, ['supplier' => $s->id])->assertSee('Karim Traders')->assertSee($s->code);
        Livewire::actingAs($u)->test(Pages\Form::class)->assertOk();
        Livewire::actingAs($u)->test(Pages\Form::class, ['supplier' => $s->id])->assertSet('name', 'Karim Traders');
    }

    public function test_opening_due_change_requires_reason_then_saves_with_audit(): void
    {
        $s = $this->supplier(['opening_due' => '100']);
        $u = $this->editor();
        $t = Livewire::actingAs($u)->test(Pages\Form::class, ['supplier' => $s->id])
            ->assertDontSee(__('suppliers.reason_hint'))
            ->set('openingDue', '250')->call('save')->assertHasErrors(['reason']);
        $this->assertEquals(100, $s->fresh()->opening_due);

        $t->set('reason', 'Correction')->call('save')->assertHasNoErrors();
        $this->assertEquals(250, $s->fresh()->opening_due);
        $this->assertSame(1, AuditLog::where('action', AuditAction::OPENING_DUE_CHANGED)->where('user_id', $u->id)->count());
    }

    public function test_similar_name_chip_shows_and_save_still_works(): void
    {
        $this->supplier(['name' => 'Same Name']);
        $t = Livewire::actingAs($this->editor())->test(Pages\Form::class)->set('name', 'Same  Name');
        $t->assertSeeHtml('role="status"')->assertSee(explode(':', __('suppliers.similar_hint'))[0]);
        $t->call('save')->assertHasNoErrors();
        $this->assertSame(2, Supplier::where('name', 'like', 'Same%Name')->count());
    }

    public function test_payable_and_advance_text_in_html(): void
    {
        $u = $this->editor();
        $due = $this->supplier(['name' => 'Due Co', 'phone' => '01722222222', 'opening_due' => '500']);
        $adv = $this->supplier(['name' => 'Adv Co', 'phone' => '01733333333', 'opening_due' => '-300']);

        Livewire::actingAs($u)->test(Pages\Index::class)
            ->assertSeeHtml(__('suppliers.payable'))
            ->assertSeeHtml(__('suppliers.advance'));
        Livewire::actingAs($u)->test(Pages\Show::class, ['supplier' => $due->id])
            ->assertSeeHtml(__('suppliers.due_card'))->assertSeeHtml(__('suppliers.payable'));
        Livewire::actingAs($u)->test(Pages\Show::class, ['supplier' => $adv->id])
            ->assertSeeHtml(__('suppliers.advance_card'))->assertSeeHtml(__('suppliers.advance'));
    }

    public function test_nav_entry_only_with_supplier_view(): void
    {
        $this->actingAs($this->userWith(['product.view']))->get('/account')->assertOk()->assertDontSee('href="/suppliers"', false);
        $this->actingAs($this->userWith(['supplier.view']))->get('/account')->assertOk()->assertSee('href="/suppliers"', false);
    }
}
