<?php

namespace Tests\Feature;

use App\Domain\Reminders\ReminderRuleException;
use App\Domain\Reminders\ReminderService;
use App\Domain\Reminders\ReminderText;
use App\Domain\Reminders\SmsGateway;
use App\Domain\Settings\SettingService;
use App\Livewire\Reminders\History;
use App\Livewire\Reminders\Index;
use App\Livewire\Settings\Reminders as ReminderSettings;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\DueReminder;
use App\Models\Permission;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

// spec: 032-due-reminders
class DueRemindersTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $owner;

    private Retailer $karim;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2027-01-02 10:00:00');
        config(['services.sms.allow_local' => true]); // no name lookup in tests
        Http::preventStrayRequests();
        $this->staff = $this->userWith(['reminder.send']);
        $this->owner = $this->userWith(['settings.manage']);
        $this->actingAs($this->staff);
        $this->karim = $this->shop('Karim Store', '12500', '01712345678');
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

    private function shop(string $name, string $due, string $phone, ?int $area = null): Retailer
    {
        return Retailer::create(['code' => 'R-'.substr($phone, -6), 'shop_name' => $name, 'phone' => $phone, 'area_id' => $area, 'credit_limit' => '0', 'opening_due' => $due, 'is_active' => true]);
    }

    private function setUpSms(array $with = []): void
    {
        app(SettingService::class)->setMany($with + [
            'sms_enabled' => '1', 'sms_url' => 'https://sms.example.com/send', 'sms_phone_field' => 'number', 'sms_text_field' => 'msg', 'sms_phone_prefix' => '88',
            'sms_params' => Crypt::encryptString("api_key=TOP-SECRET\nsenderid=8809"), 'sms_success' => 'SUBMITTED', 'reminder_template' => 'Dear {shop}, due {due} Tk. {company} {date}', 'company_name' => 'Naim Traders',
        ], $this->owner);
    }

    private function send(?string $message = null, bool $repeat = false, ?User $by = null): DueReminder
    {
        return app(ReminderService::class)->sendSms($this->karim->id, $message, $repeat, $by ?? $this->staff)->fresh();
    }

    private function assertRule(string $key, callable $do): void
    {
        try {
            $do();
            $this->fail("Expected $key");
        } catch (ReminderRuleException $e) {
            $this->assertSame("reminders.errors.$key", $e->getMessage());
        }
    }

    public function test_list_shows_only_shops_that_owe_largest_first(): void
    {
        $area = Area::create(['name' => 'North']);
        $this->shop('Small', '100', '01811111111', $area->id);
        $this->shop('Nothing', '0', '01811111112');
        $this->shop('Advance', '-50', '01811111113');
        Livewire::test(Index::class)->assertSeeInOrder(['Karim Store', 'Small'])->assertDontSee('Nothing')->assertDontSee('Advance')
            ->set('minDue', '১,০০০')->assertSee('Karim Store')->assertDontSee('Small')
            ->set('minDue', '')->set('areaId', (string) $area->id)->assertSee('Small')->assertDontSee('Karim Store')
            ->set('areaId', '')->set('search', 'zzz')->assertSee(__('reminders.no_match'));
    }

    public function test_message_is_filled_and_digits_follow_its_language(): void
    {
        app(SettingService::class)->setMany(['company_name' => 'Naim Traders', 'company_phone' => '01700000000'], $this->owner);
        $t = app(ReminderText::class);
        $this->assertSame('Thanks, Naim Traders', $t->fill('Thanks, {company}', 'Karim', '5'));
        $this->assertSame('Karim owes 12,500 to Naim Traders, 01700000000, 02 Jan 2027', $t->fill('{shop} owes {due} to {company}, {phone}, {date}', 'Karim', '12500.00'));
        $this->assertStringContainsString('বাকি ১২,৫০০.৫০ টাকা', $t->fill('বাকি {due} টাকা', 'Karim', '12500.50'));
        $this->assertSame('{due}', $t->fill('{shop}', '{due}', '5')); // a shop name is never read as a template
        $this->assertSame([1, 2, 1, 2], array_map(ReminderText::parts(...), [str_repeat('a', 160), str_repeat('a', 161), str_repeat('ক', 70), str_repeat('ক', 71)]));
    }

    public function test_message_does_not_end_on_a_comma_without_a_company_name(): void
    {
        $this->assertSame('Thanks', app(ReminderText::class)->fill('Thanks, {company}', 'Karim', '5'));
    }

    public function test_whatsapp_opening_is_recorded_once(): void
    {
        Livewire::test(Index::class)->call('open', $this->karim->id)->assertSee('https://wa.me/8801712345678', false)->assertSee('Karim Store')->assertDontSee(__('reminders.sms'))
            ->call('openedWhatsapp', 'Please pay')->assertSet('openId', null);
        app(ReminderService::class)->openedWhatsapp($this->karim->id, 'Please pay', $this->staff); // the second of a double click
        $r = DueReminder::sole();
        $this->assertSame(['whatsapp', 'opened', 'Please pay', '12500.00', $this->staff->id], [$r->channel, $r->status, $r->message, $r->due_amount, $r->sent_by]);
    }

    public function test_sms_sends_the_configured_fields(): void
    {
        $this->setUpSms();
        Http::fake(['*' => Http::response('OK SUBMITTED for TOP-SECRET')]);
        $r = $this->send();
        Http::assertSent(fn ($q) => $q->method() === 'POST' && $q->url() === 'https://sms.example.com/send' && $q->data() === ['number' => '8801712345678', 'msg' => 'Dear Karim Store, due 12,500 Tk. Naim Traders 02 Jan 2027', 'api_key' => 'TOP-SECRET', 'senderid' => '8809']);
        $this->assertSame(['sent', 1, '200 OK SUBMITTED for ***'], [$r->status, $r->parts, $r->response]);
    }

    public function test_get_companies_work_too(): void
    {
        $this->setUpSms(['sms_method' => 'get', 'sms_phone_prefix' => '0', 'sms_success' => '']);
        Http::fake(['*' => Http::response('1000')]);
        $this->assertSame('sent', $this->send('Hi')->status);
        Http::assertSent(fn ($q) => $q->method() === 'GET' && str_contains($q->url(), 'number=01712345678') && str_contains($q->url(), 'msg=Hi'));
    }

    public function test_failures_are_told_apart(): void
    {
        $this->setUpSms();
        $n = 0;
        Http::fake(function () use (&$n) {
            return match (++$n) {
                1 => Http::response('Invalid api key TOP-SECRET'), // 200, but not the success text
                2 => Http::response('no', 401),
                3 => Http::response('busy', 503),
                4 => throw new ConnectionException('cURL error 7: refused for https://sms.example.com/send?api_key=TOP-SECRET'),
                5 => throw new ConnectionException('cURL error 28: timed out for https://sms.example.com/send?api_key=TOP-SECRET'),
            };
        });
        $got = [];
        for ($i = 0; $i < 5; $i++) {
            Carbon::setTestNow(now()->addMinutes(2));
            $got[] = $this->send(null, true)->status;
        }
        $this->assertSame(['failed', 'failed', 'unknown', 'failed', 'unknown'], $got);
        $this->assertSame(0, DueReminder::where('response', 'like', '%TOP-SECRET%')->count());
    }

    public function test_sms_is_absent_and_refused_until_set_up(): void
    {
        Livewire::test(Index::class)->assertSee(__('reminders.sms_off'))->assertDontSee(__('reminders.bulk'));
        $this->assertRule('sms_off', fn () => $this->send());
        $this->setUpSms(['sms_params' => 'not encrypted']); // as after a changed APP_KEY
        $this->assertRule('sms_off', fn () => $this->send());
        $this->assertSame(0, DueReminder::count());
    }

    public function test_a_second_one_the_same_day_warns_first(): void
    {
        $this->setUpSms();
        Http::fake(['*' => Http::response('SUBMITTED')]);
        $this->send();
        $this->assertRule('just_sent', fn () => $this->send(null, true));
        Carbon::setTestNow(now()->addMinutes(5));
        $this->assertRule('already_today', fn () => $this->send());
        Livewire::test(Index::class)->call('open', $this->karim->id)->assertSet('warned', true)->assertSee($this->staff->name)->call('sendSms')->assertHasNoErrors()->assertSet('openId', null);
        $this->assertSame(2, DueReminder::count());
        Carbon::setTestNow('2027-01-03 09:00:00');
        $this->assertSame('sent', $this->send()->status);
    }

    public function test_a_failed_one_does_not_block_and_a_stuck_one_reads_unknown(): void
    {
        $this->setUpSms();
        Http::fakeSequence()->push('bad')->push('SUBMITTED');
        $this->assertSame('failed', $this->send()->status);
        $r = $this->send();
        $r->update(['status' => 'sending']);
        $this->assertSame('sending', $r->state());
        Carbon::setTestNow(now()->addMinutes(3));
        $this->assertSame('unknown', $r->fresh()->state());
        Livewire::test(History::class)->set('status', 'unknown')->assertSee('Karim Store')->set('status', 'sending')->assertSee(__('reminders.history_empty'));
    }

    public function test_bulk_leaves_out_todays_shops_and_wrong_numbers(): void
    {
        $this->setUpSms();
        Http::fake(['*' => Http::response('SUBMITTED')]);
        $rahim = $this->shop('Rahim', '200', '01811111111');
        $land = $this->shop('Landline', '300', '01122222222');
        app(ReminderService::class)->openedWhatsapp($rahim->id, 'x', $this->staff);
        $c = Livewire::test(Index::class)->set('selected', [(string) $this->karim->id, (string) $rahim->id, (string) $land->id])->call('askBulk')
            ->assertViewHas('bulk', fn ($b) => $b['ids'] === [$this->karim->id] && $b['today'] === 1 && $b['phone'] === 1);
        $one = function (int $id) use ($c) {
            $c->call('sendOne', $id);

            return $c->effects['returns'][0]['status'];
        };
        $this->assertSame(['sent', 'skipped', 'skipped', 'skipped'], array_map($one, [$this->karim->id, $this->karim->id, $rahim->id, $land->id]));
        Http::assertSentCount(1);
    }

    public function test_a_shop_without_due_or_with_an_empty_message_is_refused(): void
    {
        $this->setUpSms();
        $paid = $this->shop('Paid', '0', '01811111111');
        $this->assertRule('no_due', fn () => app(ReminderService::class)->sendSms($paid->id, 'x', false, $this->staff));
        Livewire::test(Index::class)->call('open', $paid->id)->assertHasErrors('form')->assertSet('openId', null);
        Livewire::test(Index::class)->call('open', $this->karim->id)->set('message', '  ')->call('sendSms')->assertHasErrors('message')->set('message', str_repeat('x', 501))->call('sendSms')->assertHasErrors('message');
        Http::assertNothingSent();
    }

    public function test_the_key_is_encrypted_and_never_shown(): void
    {
        $this->actingAs($this->owner);
        $page = Livewire::test(ReminderSettings::class)->set('enabled', true)->set('url', 'https://sms.example.com/a')->call('save')->assertHasErrors('params')
            ->set('params', "api_key=TOP-SECRET\nsenderid = 99")->call('save')->assertHasNoErrors()->assertSet('params', '')->assertSee('api_key, senderid')->assertDontSee('TOP-SECRET');
        $this->assertTrue(app(SmsGateway::class)->ready());
        $this->assertSame(['api_key' => 'TOP-SECRET', 'senderid' => '99'], app(SmsGateway::class)->params());
        $this->assertStringNotContainsString('TOP-SECRET', Setting::pluck('value')->implode(' ').AuditLog::all()->toJson().$this->get('/settings/reminders')->assertOk()->getContent());

        // empty keeps it, but it never follows the address to another company
        $page->set('success', 'OK')->call('save')->assertHasNoErrors();
        $this->assertSame('TOP-SECRET', app(SmsGateway::class)->params()['api_key']);
        $page->set('url', 'https://evil.example.net/a')->call('save')->assertHasErrors('params');
        $this->assertSame('https://sms.example.com/a', app(SettingService::class)->string('sms_url'));
    }

    public function test_unsafe_addresses_are_refused(): void
    {
        config(['services.sms.allow_local' => false]);
        foreach (['http://8.8.8.8/x' => 'url_https', 'https://u:p@8.8.8.8/x' => 'url_https', 'nonsense' => 'url_https', 'https://127.0.0.1/x' => 'url_private', 'https://10.0.0.5/x' => 'url_private', 'https://169.254.169.254/latest' => 'url_private'] as $url => $why) {
            $this->assertSame("reminders.errors.$why", SmsGateway::urlError($url), $url);
        }
        $this->assertNull(SmsGateway::urlError('https://8.8.8.8/x'));
        $this->setUpSms(['sms_url' => 'https://192.168.1.1/x']); // saved some other way: still checked when sending
        $this->assertSame('failed', $this->send()->status);
        Http::assertNothingSent();
    }

    public function test_test_sms_uses_saved_details_and_is_limited(): void
    {
        $this->setUpSms();
        Http::fake(['*' => Http::response('SUBMITTED')]);
        $this->actingAs($this->owner);
        $c = Livewire::test(ReminderSettings::class)->set('testPhone', '123')->call('test')->assertHasErrors('testPhone')->set('testPhone', '+880 1712-345678');
        for ($i = 0; $i < 3; $i++) {
            $c->call('test')->assertHasNoErrors();
        }
        $c->call('test')->assertHasErrors('testPhone');
        Http::assertSentCount(3);
        $this->assertSame(0, DueReminder::count());
    }

    public function test_permissions(): void
    {
        $this->get('/reminders')->assertOk();
        $this->get('/reminders/history')->assertOk();
        $this->get('/settings/reminders')->assertForbidden();
        $other = $this->userWith(['retailer.view']);
        $this->actingAs($other)->get('/reminders')->assertForbidden();
        $this->get('/reminders/history')->assertForbidden();
        $this->get('/retailers/'.$this->karim->id)->assertOk()->assertDontSee('/reminders?', false);
        $this->actingAs($this->userWith(['retailer.view', 'reminder.send']))->get('/retailers/'.$this->karim->id)->assertSee('/reminders?', false);
        $this->get('/reminders?retailer='.$this->karim->id)->assertOk()->assertSee('wa.me/8801712345678', false);
        $this->expectException(AuthorizationException::class);
        app(ReminderService::class)->openedWhatsapp($this->karim->id, 'x', $other);
    }

    public function test_an_installed_shops_manager_gets_the_permission(): void
    {
        $manager = Role::where('name', 'Manager')->sole();
        $manager->permissions()->detach(Permission::where('key', 'reminder.send')->value('id'));
        $file = database_path('migrations/2027_01_08_000001_create_due_reminders_table.php');
        (require $file)->down();
        (require $file)->up();
        $this->assertTrue($manager->permissions()->where('key', 'reminder.send')->exists());
        $this->assertFalse(Role::where('name', 'Sales')->sole()->permissions()->where('key', 'reminder.send')->exists());
    }
}
