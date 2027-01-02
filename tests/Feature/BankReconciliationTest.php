<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Imports\SheetWriter;
use App\Domain\Payments\PaymentData;
use App\Domain\Payments\PaymentService;
use App\Domain\Purchases\SupplierPaymentService;
use App\Domain\Reconciliation\ReconciliationException;
use App\Domain\Reconciliation\ReconciliationService;
use App\Domain\Reconciliation\StatementParser;
use App\Domain\Reconciliation\StatementService;
use App\Livewire\Reconciliation\Index;
use App\Livewire\Reconciliation\Upload;
use App\Models\Account;
use App\Models\BankMatch;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// spec: 034-bank-reconciliation
class BankReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private const CSV = "City Bank PLC\nStatement of account 0123\n\nDate,Particulars,Cheque No,Withdrawal,Deposit,Balance\n,Opening balance,,,,\"5,000.00\"\n01/01/2027,Cash deposit Karim,,,\"1,000.00\",\"6,000.00\"\n02/01/2027,CHARGE SMS,,115.00,,\"5,885.00\"\n03/01/2027,Cheque paid,900001,2000.00,,3885.00\nTotal,,,2115.00,1000.00,\n";

    private User $boss;

    private Account $bank;

    private Retailer $karim;

    private Supplier $mill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        Storage::fake('local');
        Carbon::setTestNow('2027-01-10 10:00:00');
        $this->boss = $this->userWith(['account.view', 'account.reconcile', 'payment.view', 'payment.create', 'payment.reverse', 'supplier_payment.view', 'supplier_payment.create']);
        $this->actingAs($this->boss);
        $this->bank = Account::create(['name' => 'City Bank', 'type' => 'bank', 'opening_balance' => '5000', 'is_active' => true]);
        $this->karim = Retailer::create(['code' => 'R-1', 'shop_name' => 'Karim Store', 'phone' => '01712345678', 'credit_limit' => '0', 'opening_due' => '50000', 'is_active' => true]);
        $this->mill = Supplier::create(['code' => 'S-1', 'name' => 'Rice Mill', 'opening_due' => '50000', 'is_active' => true]);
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

    private function load(string $csv, ?Account $a = null): array
    {
        $svc = app(StatementService::class);
        $token = $svc->stash(UploadedFile::fake()->createWithContent('jan.csv', $csv), $this->boss);
        $g = StatementParser::guess($svc->rows($token, $this->boss)['rows']);

        return $svc->save(($a ?? $this->bank)->id, $token, $g['header'], $g['roles'], $g['order'], $this->boss);
    }

    private function simple(string ...$rows): array
    {
        return $this->load("Date,Description,Debit,Credit\n".implode("\n", $rows));
    }

    private function receive(string $amount, string $date, ?string $ref = null): Payment
    {
        return app(PaymentService::class)->collect(new PaymentData($this->karim->id, $amount, $this->bank->id, $date, reference: $ref), $this->boss);
    }

    private function month(): array
    {
        return app(ReconciliationService::class)->overview($this->bank->id, Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31'), $this->boss);
    }

    private function pair(int $line, string ...$keys): void
    {
        app(ReconciliationService::class)->match($line, $keys, $this->boss);
    }

    private function assertRule(string $key, callable $work): void
    {
        try {
            $work();
        } catch (ReconciliationException $e) {
            $this->assertSame('reconciliation.errors.'.$key, $e->getMessage());

            return;
        }
        $this->fail("no $key");
    }

    public static function dates(): array
    {
        return [
            ['02/01/2027', 'dmy', '2027-01-02'], ['02/01/2027', 'mdy', '2027-02-01'], ['2-Jan-27', 'dmy', '2027-01-02'], ['02 January 2027 14:05', 'dmy', '2027-01-02'], ['Jan 2, 2027', 'dmy', '2027-01-02'],
            ['2027-01-02 10:11:12', 'mdy', '2027-01-02'], ['০২/০১/২০২৭', 'dmy', '2027-01-02'], ['46389', 'dmy', '2027-01-02'], ['46389.75', 'dmy', '2027-01-02'],
            ['31/02/2027', 'dmy', null], ['13/13/2027', 'dmy', null], ['Total', 'dmy', null], ['', 'dmy', null], ['12345', 'dmy', null],
        ];
    }

    #[DataProvider('dates')]
    public function test_dates(string $text, string $order, ?string $want): void
    {
        $this->assertSame($want, StatementParser::date($text, $order));
    }

    public static function amounts(): array
    {
        return [
            ['1,234.50', '1234.50'], ['(500.00)', '-500.00'], ['-20', '-20.00'], ['20-', '-20.00'], ['1,00,000', '100000.00'], ['৳ ১,২৫০.৫', '1250.50'], ['BDT 10', '10.00'], ['75.00 Cr', '75.00'], ['75.00 DR', '-75.00'],
            ['', '0.00'], ['-', '0.00'], ['0', '0.00'], ['30.005', '30.01'], ['abc', null], ['1.2.3', null],
        ];
    }

    #[DataProvider('amounts')]
    public function test_amounts(string $text, ?string $want): void
    {
        $this->assertSame($want, StatementParser::money($text));
    }

    public function test_table_is_found_between_address_and_total(): void
    {
        $r = $this->load(self::CSV);
        $this->assertSame(3, $r['added']);
        $lines = BankStatementLine::orderBy('position')->get();
        $this->assertSame(['2027-01-01', '2027-01-02', '2027-01-03'], $lines->map(fn ($l) => $l->line_date->toDateString())->all());
        $this->assertSame([['1000.00', '0.00'], ['0.00', '115.00'], ['0.00', '2000.00']], $lines->map(fn ($l) => [$l->amount_in, $l->amount_out])->all());
        $this->assertSame(['900001', '3885.00'], [$lines[2]->reference, $lines[2]->balance]);
        $this->assertSame([], Storage::disk('local')->allFiles('statements'));
    }

    public function test_signed_amount_and_type_columns_and_newest_first(): void
    {
        $signed = StatementParser::parse([1 => ['Date', 'Details', 'Amount', 'Balance'], 2 => ['03/01/2027', 'b', '-50', '950'], 3 => ['01/01/2027', 'a', '1000', '1000']], 1, [0 => 'date', 1 => 'description', 2 => 'amount', 3 => 'balance'], 'dmy');
        $this->assertSame([['2027-01-01', '1000.00', '0.00'], ['2027-01-03', '0.00', '50.00']], array_map(fn ($l) => [$l['date'], $l['in'], $l['out']], $signed['lines']));
        $this->assertSame('ok', $signed['balance']);
        $typed = StatementParser::parse([2 => ['01/01/2027', '70', 'Dr'], 3 => ['01/01/2027', '80', 'CR'], 4 => ['01/01/2027', '90', '??']], 1, [0 => 'date', 1 => 'amount', 2 => 'type'], 'dmy');
        $this->assertSame([['0.00', '70.00'], ['80.00', '0.00']], array_map(fn ($l) => [$l['in'], $l['out']], $typed['lines']));
        $this->assertSame([4], $typed['skipped']);
    }

    public function test_swapped_columns_and_unreadable_rows_are_reported(): void
    {
        $rows = [1 => ['Date', 'In', 'Out', 'Balance'], 2 => ['01/01/2027', '100', '', '100'], 3 => ['02/01/2027', '', '30', '70'], 4 => ['someday', '5', '', ''], 5 => ['03/01/2027', 'x', '', ''], 6 => ['thank you', '', '', ''], 7 => ['Grand Total', '105', '30', ''], 8 => ['', 'মোট', '', '70']];
        $good = StatementParser::parse($rows, 1, [0 => 'date', 1 => 'in', 2 => 'out', 3 => 'balance'], 'dmy');
        $this->assertSame(['ok', [4, 5], 2], [$good['balance'], $good['skipped'], count($good['lines'])]);
        $this->assertSame('wrong', StatementParser::parse($rows, 1, [0 => 'date', 1 => 'out', 2 => 'in', 3 => 'balance'], 'dmy')['balance']);
        foreach (['need_date' => [1 => 'in', 2 => 'out'], 'need_amount' => [0 => 'date', 1 => 'in'], 'amount_or_both' => [0 => 'date', 1 => 'in', 2 => 'amount'], 'role_twice' => [0 => 'date', 1 => 'in', 2 => 'in']] as $key => $roles) {
            $this->assertSame('reconciliation.errors.'.$key, StatementParser::missing($roles));
        }
    }

    public function test_same_and_overlapping_files_add_only_new_lines(): void
    {
        $this->assertSame(2, $this->simple('01/01/2027,Fee,10,', '01/01/2027,Fee,10,')['added']); // two real fees on one day
        $again = $this->simple('01/01/2027,Fee,10,', '01/01/2027,Fee,10,');
        $this->assertSame([null, 0, 2], array_values($again));
        $this->assertSame([1, 2], array_slice(array_values($this->simple('01/01/2027,Fee,10,', '01/01/2027,Fee,10,', '05/01/2027,Fee,10,')), 1));
        $this->assertSame([3, 2], [BankStatementLine::count(), BankStatement::count()]);
    }

    public function test_excel_file_and_remembered_columns(): void
    {
        Carbon::setTestNow(); // Livewire drops uploads that look a day old
        $path = tempnam(sys_get_temp_dir(), 'st').'.xlsx';
        app(SheetWriter::class)->write($path, [['name' => 'x', 'rows' => [['My Bank'], ['Kobe', 'Ki', 'Ashlo', 'Gelo'], ['01/02/2027', 'a', '100', ''], ['01/03/2027', 'b', '', '40']]]]);
        $file = fn () => UploadedFile::fake()->createWithContent('feb.xlsx', file_get_contents($path));
        $page = Livewire::test(Upload::class)->set('accountId', (string) $this->bank->id)->set('file', $file())->call('read')->assertHasNoErrors()->assertSet('remembered', false)->assertSee(__('reconciliation.errors.need_date'));
        $page->set('header', 2)->set('roles.0', 'date')->set('roles.1', 'description')->set('roles.2', 'in')->set('roles.3', 'out')->set('order', 'mdy')->assertDontSee(__('reconciliation.errors.need_date'))->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(['2027-01-02', '2027-01-03'], BankStatementLine::orderBy('id')->get()->map(fn ($l) => $l->line_date->toDateString())->all());
        Livewire::test(Upload::class)->set('accountId', (string) $this->bank->id)->set('file', $file())->call('read')->assertSet('remembered', true)->assertSet('order', 'mdy')->assertSet('roles.2', 'in')->call('save')->assertHasErrors('file');
        unlink($path);
    }

    public function test_suggestions_change_nothing_until_confirmed(): void
    {
        $near = $this->receive('1000', '2027-01-03');
        $this->receive('1000', '2027-01-09'); // too far away
        app(SupplierPaymentService::class)->create($this->mill->id, '1000', $this->bank->id, '2027-01-01', null, null, $this->boss); // other direction
        $this->load(self::CSV);
        $before = app(AccountBalance::class)->for([$this->bank->id]);
        $o = $this->month();
        $this->assertSame(['payment:'.$near->id], array_column($o['suggestions'], 'key'));
        $this->assertTrue($o['suggestions'][0]['sure']);
        $this->assertSame([2, 2, 0], [$o['lines']->count(), count($o['entries']), BankMatch::count()]);
        $this->pair($o['suggestions'][0]['line']->id, 'payment:'.$near->id);
        $o = $this->month();
        $this->assertSame([0, 1, 2, 2], [count($o['suggestions']), $o['matched']->count(), $o['lines']->count(), count($o['entries'])]);
        $this->assertEquals($before, app(AccountBalance::class)->for([$this->bank->id]));
        $this->assertSame(['3885.00', '5000.00'], [$o['bank'], $o['book']]); // the book on 3 January: 5000 + 1000 - 1000
    }

    public function test_transaction_number_wins_and_equal_candidates_are_marked(): void
    {
        $this->receive('500', '2027-01-04');
        $named = $this->receive('500', '2027-01-06', 'BKX77Q');
        $this->simple('04/01/2027,From bkx77q Karim,,500');
        $s = $this->month()['suggestions'];
        $this->assertSame([['payment:'.$named->id, true]], array_map(fn ($x) => [$x['key'], $x['sure']], $s));

        $this->receive('70', '2027-01-08');
        $this->receive('70', '2027-01-08');
        $this->simple('08/01/2027,x,,70');
        $s = array_values(array_filter($this->month()['suggestions'], fn ($x) => $x['line']->amount() === '70.00'));
        $this->assertSame([1, false], [count($s), $s[0]['sure']]);
    }

    public function test_manual_match_needs_the_exact_sum_and_free_entries(): void
    {
        $a = $this->receive('300', '2027-01-02');
        $b = $this->receive('200', '2027-01-03');
        $c = $this->receive('500', '2026-10-01');
        $this->simple('09/01/2027,Deposit,,500', '09/01/2027,Other,,300');
        [$five, $three] = BankStatementLine::orderBy('position')->pluck('id')->all();
        $this->assertSame(['payment:'.$b->id, 'payment:'.$a->id], array_keys(app(ReconciliationService::class)->candidates($five, $this->boss)));
        $this->assertRule('sum', fn () => $this->pair($five, 'payment:'.$a->id));
        $this->assertRule('sum', fn () => $this->pair($five));
        $this->assertRule('entry_gone', fn () => $this->pair($five, 'payment:'.$c->id));
        $this->assertRule('entry_gone', fn () => $this->pair($five, 'payment:999'));
        $this->pair($five, 'payment:'.$a->id, 'payment:'.$b->id);
        $this->assertRule('already', fn () => $this->pair($five, 'payment:'.$a->id, 'payment:'.$b->id));
        $this->assertRule('already', fn () => $this->pair($three, 'payment:'.$a->id));
        app(ReconciliationService::class)->unmatch($five, $this->boss);
        $this->pair($three, 'payment:'.$a->id);
        $this->assertSame(1, BankMatch::count());
    }

    public function test_reversed_payment_brings_the_line_back(): void
    {
        $p = $this->receive('1000', '2027-01-01');
        $this->load(self::CSV);
        $line = BankStatementLine::orderBy('position')->value('id');
        $this->pair($line, 'payment:'.$p->id);
        app(PaymentService::class)->reverse($p, 'wrong', $this->boss);
        $o = $this->month();
        $this->assertSame([0, 3], [$o['matched']->count(), $o['lines']->count()]);
        Livewire::test(Index::class)->assertSee(__('reconciliation.broken'))->call('unmatch', $line)->assertDontSee(__('reconciliation.broken'));
    }

    public function test_screen_confirms_one_all_and_picks_by_hand(): void
    {
        $a = $this->receive('1000', '2027-01-01');
        app(SupplierPaymentService::class)->create($this->mill->id, '2000', $this->bank->id, '2027-01-03', null, null, $this->boss);
        $this->load(self::CSV);
        $pairs = array_map(fn ($s) => [$s['line']->id, $s['key']], $this->month()['suggestions']);
        $this->assertCount(2, $pairs);
        Livewire::test(Index::class)->assertSet('accountId', (string) $this->bank->id)->assertSet('from', '2027-01-01')->assertSee('CHARGE SMS')->call('confirmAll', [...$pairs, [999, 'payment:1']]);
        $this->assertSame(2, BankMatch::count());
        Livewire::test(Index::class)->call('unmatch', $pairs[0][0])->call('pick', $pairs[0][0])->call('matchPicked')->assertHasErrors('picked')
            ->set('picked', ['payment:'.$a->id])->call('matchPicked')->assertHasNoErrors()->assertSet('lineId', 0);
        $this->assertSame(2, BankMatch::count());
        Livewire::test(Index::class)->set('from', 'x')->assertSee(__('reconciliation.errors.range'));
    }

    public function test_deleting_a_statement_touches_no_entry(): void
    {
        $p = $this->receive('1000', '2027-01-01');
        $s = $this->load(self::CSV)['statement'];
        $this->pair(BankStatementLine::orderBy('position')->value('id'), 'payment:'.$p->id);
        Livewire::test(Upload::class)->call('askDelete', $s->id)->call('delete');
        $this->assertSame([0, 0, 0, 1], [BankStatement::count(), BankStatementLine::count(), BankMatch::count(), Payment::where('status', 'active')->count()]);
        $this->assertSame(3, $this->load(self::CSV)['added']);
    }

    public function test_permission_accounts_and_foreign_tokens(): void
    {
        $this->load(self::CSV);
        $line = BankStatementLine::value('id');
        $token = app(StatementService::class)->stash(UploadedFile::fake()->createWithContent('a.csv', self::CSV), $this->boss);
        $other = $this->userWith(['account.reconcile']);
        $this->assertRule('upload_again', fn () => app(StatementService::class)->rows($token, $other));
        $this->assertRule('upload_again', fn () => app(StatementService::class)->rows('../../.env', $this->boss));
        $cash = Account::where('type', 'cash')->firstOrFail();
        $this->assertRule('account', fn () => $this->load(self::CSV, $cash));

        $this->actingAs($viewer = $this->userWith(['account.view']));
        $this->get('/bank-reconciliation')->assertForbidden();
        $this->get('/bank-reconciliation/upload')->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(ReconciliationService::class)->match($line, ['payment:1'], $viewer);
    }

    public function test_wrong_files_are_explained(): void
    {
        Livewire::test(Upload::class)->call('read')->assertHasErrors('file')
            ->set('file', UploadedFile::fake()->createWithContent('a.pdf', 'x'))->call('read')->assertHasErrors('file')
            ->set('file', UploadedFile::fake()->createWithContent('a.xlsx', 'not a zip'))->call('read')->assertHasErrors('file')->assertSet('token', '');
    }

    public function test_pages_open_in_both_languages_with_equal_keys(): void
    {
        $this->load(self::CSV);
        foreach (['bn', 'en'] as $l) {
            $this->boss->forceFill(['language' => $l])->save();
            foreach (['/bank-reconciliation' => 'CHARGE SMS', '/bank-reconciliation/upload' => 'jan.csv'] as $url => $text) {
                $html = $this->get($url)->assertOk()->assertSee($text)->getContent();
                $this->assertStringNotContainsString('reconciliation.', strip_tags($html));
            }
        }
        $flat = fn (string $l) => array_keys(Arr::dot(require lang_path("$l/reconciliation.php")));
        $this->assertSame($flat('en'), $flat('bn'));
    }
}
