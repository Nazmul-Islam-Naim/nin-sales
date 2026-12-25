<?php

namespace Database\Seeders;

use App\Domain\Accounts\AccountService;
use App\Domain\Accounts\TransferService;
use App\Domain\CreditNotes\CreditNoteData;
use App\Domain\CreditNotes\CreditNoteService;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Payments\PaymentData;
use App\Domain\Payments\PaymentService;
use App\Domain\Printing\PrinterProfileService;
use App\Domain\Products\BrandService;
use App\Domain\Products\CategoryService;
use App\Domain\Products\ProductService;
use App\Domain\Purchases\PurchaseData;
use App\Domain\Purchases\PurchaseService;
use App\Domain\Purchases\SupplierPaymentService;
use App\Domain\Retailers\AreaService;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Retailers\RetailerService;
use App\Domain\Settings\CompanyService;
use App\Domain\Stock\DamageService;
use App\Domain\Stock\StockCountService;
use App\Domain\Stock\StockWriter;
use App\Domain\Suppliers\SupplierService;
use App\Domain\Users\UserService;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\StockLot;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Local demo data: about 8 weeks of purchases, sales, payments and returns, dated back from today.
 * Goes through the domain services, so stock, dues and balances agree with the documents.
 *
 * Run: php artisan db:seed --class=DemoSeeder
 * Never deletes or changes existing data: it stops when any retailer exists. All or nothing (one transaction).
 */
class DemoSeeder extends Seeder
{
    private User $admin;

    private Account $cash;

    private Account $bank;

    private Account $mfs;

    private Carbon $today;

    private ?string $password = null;

    /** @var array<string, User> */
    private array $users = [];

    /** @var list<array{p: Product, base: ProductUnit, pack: ProductUnit, per: int, cost: int, exp: bool, buy: int}> */
    private array $products = [];

    /** @var list<Supplier> */
    private array $suppliers = [];

    /** @var list<Retailer> */
    private array $retailers = [];

    /** @var list<Invoice> */
    private array $invoices = [];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoSeeder runs only in the local environment.');
        }
        if (Retailer::withTrashed()->exists()) {
            $this->command?->warn('Data already present, nothing was changed.');

            return;
        }
        if (! User::where('is_super_admin', true)->exists()) {
            $this->call(DatabaseSeeder::class);
        }
        $this->admin = User::where('is_super_admin', true)->first()
            ?? throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD in .env first.');

        mt_srand(42); // same data on every run
        $this->today = now()->copy();
        try {
            DB::transaction(function (): void {
                $this->actAs($this->admin);
                $this->settingsAndUsers();
                $this->accounts();
                $this->productMaster();
                $this->partners();
                $this->dailyTrade();
                $this->specialCases();
            });
        } finally {
            Carbon::setTestNow();
            mt_srand();
            Auth::forgetGuards();
        }
        $this->command?->info('Demo logins: manager, sales, sales2, accountant, delivery @example.com / '.$this->password());
    }

    private function password(): string
    {
        return $this->password ??= env('DEMO_PASSWORD') ?: Str::password(12, symbols: false);
    }

    private function actAs(User $user): void
    {
        Auth::setUser($user);
    }

    /** Moves the clock to that day (never past the real time), so audit rows and stock movements get matching dates. */
    private function travelTo(int $daysAgo, int $hour = 10, int $minute = 0): string
    {
        $time = $this->today->copy()->subDays($daysAgo)->setTime($hour, $minute);
        Carbon::setTestNow($time->gt($this->today) ? $this->today->copy() : $time);

        return $time->toDateString();
    }

    private function day(int $offset): string
    {
        return $this->today->copy()->addDays($offset)->toDateString();
    }

    /** Company, printer profile and one login per role. */
    private function settingsAndUsers(): void
    {
        $this->travelTo(56, 9);
        app(CompanyService::class)->save(['company_name' => 'নিন ডেমো ট্রেডার্স', 'company_address' => '১২ ডেমো রোড, মিরপুর, ঢাকা', 'company_phone' => '01700000000', 'invoice_footer' => 'ধন্যবাদ। ডেমো ডেটা।'], null, false, $this->admin);
        app(PrinterProfileService::class)->create(['name' => 'Office A4', 'paper' => 'a4', 'visible_fields' => ['previous_due', 'notes']], $this->admin);
        foreach ([['Manager', 'ডেমো ম্যানেজার', 'manager'], ['Sales', 'ডেমো সেলস ১', 'sales'], ['Sales', 'ডেমো সেলস ২', 'sales2'], ['Accountant', 'ডেমো হিসাবরক্ষক', 'accountant'], ['Delivery', 'ডেমো ডেলিভারি', 'delivery']] as $i => [$role, $name, $key]) {
            $u = app(UserService::class)->create($this->admin, ['name' => $name, 'email' => "$key@example.com", 'phone' => '0171000010'.$i, 'password' => $this->password(), 'role_ids' => [Role::where('name', $role)->firstOrFail()->id]])['user'];
            $u->forceFill(['must_change_password' => false])->save(); // demo logins usable at once
            $this->users[$key] = $u;
        }
        $old = app(UserService::class)->create($this->admin, ['name' => 'ডেমো সাবেক কর্মী', 'email' => 'former@example.com', 'password' => $this->password()])['user'];
        app(UserService::class)->deactivate($this->admin, $old, 'চাকরি ছেড়েছেন (ডেমো)');
    }

    /** Cash, a bank and a mobile banking account. */
    private function accounts(): void
    {
        $this->cash = Account::where('type', 'cash')->firstOrFail();
        app(AccountService::class)->update($this->cash, ['opening_balance' => '150000', 'opening_date' => $this->day(-56)], 'ডেমো শুরুর ব্যালেন্স', $this->admin);
        $this->bank = app(AccountService::class)->create(['name' => 'Demo Bank Current', 'bank_name' => 'Demo Bank', 'account_no' => '000-DEMO-001', 'opening_balance' => '800000', 'opening_date' => $this->day(-56)], $this->admin);
        $this->mfs = app(AccountService::class)->create(['name' => 'Demo Mobile Banking', 'bank_name' => 'Demo MFS', 'account_no' => '000-DEMO-002', 'opening_balance' => '25000', 'opening_date' => $this->day(-56)], $this->admin);
    }

    /** Categories, brands and products, including low stock, out of stock and inactive ones. */
    private function productMaster(): void
    {
        $cat = $brand = [];
        foreach ([['Grocery', 'মুদি', null], ['Beverage', 'পানীয়', null], ['Personal Care', 'ব্যক্তিগত যত্ন', null], ['Household', 'গৃহস্থালি', null], ['Biscuit & Snacks', 'বিস্কুট ও স্ন্যাকস', 'Grocery'], ['Spices', 'মসলা', 'Grocery']] as $i => [$en, $bn, $p]) {
            $cat[$en] = app(CategoryService::class)->create(['name_en' => $en, 'name_bn' => $bn, 'parent_id' => $p ? $cat[$p] : null, 'sort_order' => $i], $this->admin)->id;
        }
        foreach (['Demo Foods', 'Demo Fresh', 'Demo Care', 'Demo Home'] as $b) {
            $brand[$b] = app(BrandService::class)->create(['name' => $b], $this->admin)->id;
        }
        $defs = [
            ['Soybean Oil 1L', 'সয়াবিন তেল ১ লিটার', 'Grocery', 'Demo Fresh', 'pcs', 'carton', 12, 165, 178, 190, true, 60, 25],
            ['Miniket Rice 5kg', 'মিনিকেট চাল ৫ কেজি', 'Grocery', 'Demo Foods', 'bag', 'bundle', 5, 340, 365, 395, false, 30, 24],
            ['Refined Sugar 1kg', 'চিনি ১ কেজি', 'Grocery', 'Demo Fresh', 'pcs', 'carton', 20, 118, 126, 135, false, 80, 15],
            ['Iodized Salt 1kg', 'আয়োডিন লবণ ১ কেজি', 'Grocery', 'Demo Fresh', 'pcs', 'carton', 25, 33, 37, 42, false, 100, 16],
            ['Red Lentil 1kg', 'মসুর ডাল ১ কেজি', 'Grocery', 'Demo Foods', 'pcs', 'carton', 20, 125, 135, 148, true, 40, 12],
            ['Glucose Biscuit 60g', 'গ্লুকোজ বিস্কুট ৬০ গ্রাম', 'Biscuit & Snacks', 'Demo Foods', 'pcs', 'carton', 48, 8, 9, 10, true, 200, 25],
            ['Potato Chips 25g', 'পটেটো চিপস ২৫ গ্রাম', 'Biscuit & Snacks', 'Demo Foods', 'pcs', 'carton', 60, 12, 13.5, 15, true, 150, 15],
            ['Turmeric Powder 200g', 'হলুদ গুঁড়া ২০০ গ্রাম', 'Spices', 'Demo Foods', 'pcs', 'carton', 24, 72, 80, 90, true, 40, 8],
            ['Chilli Powder 200g', 'মরিচ গুঁড়া ২০০ গ্রাম', 'Spices', 'Demo Foods', 'pcs', 'carton', 24, 95, 105, 118, true, 40, 8],
            ['Mango Juice 250ml', 'আমের জুস ২৫০ মিলি', 'Beverage', 'Demo Fresh', 'pcs', 'carton', 24, 21, 23.5, 27, true, 100, 18],
            ['Mineral Water 500ml', 'মিনারেল ওয়াটার ৫০০ মিলি', 'Beverage', 'Demo Fresh', 'pcs', 'carton', 24, 13, 15, 20, true, 120, 20],
            ['Black Tea 400g', 'চা পাতা ৪০০ গ্রাম', 'Beverage', 'Demo Fresh', 'pcs', 'carton', 20, 190, 208, 230, true, 30, 8],
            ['Bath Soap 100g', 'গোসলের সাবান ১০০ গ্রাম', 'Personal Care', 'Demo Care', 'pcs', 'carton', 72, 46, 51, 58, false, 100, 7],
            ['Toothpaste 100g', 'টুথপেস্ট ১০০ গ্রাম', 'Personal Care', 'Demo Care', 'pcs', 'carton', 36, 78, 86, 98, true, 50, 7],
            ['Shampoo 180ml', 'শ্যাম্পু ১৮০ মিলি', 'Personal Care', 'Demo Care', 'pcs', 'carton', 24, 175, 192, 220, true, 25, 6],
            ['Detergent 1kg', 'ডিটারজেন্ট ১ কেজি', 'Household', 'Demo Home', 'pcs', 'carton', 12, 128, 140, 158, false, 40, 14],
            ['Dishwash Liquid 500ml', 'ডিশওয়াশ ৫০০ মিলি', 'Household', 'Demo Home', 'pcs', 'carton', 12, 98, 108, 125, false, 300, 6], // low stock on purpose
            ['Floor Cleaner 1L', 'ফ্লোর ক্লিনার ১ লিটার', 'Household', 'Demo Home', 'pcs', 'carton', 12, 165, 182, 210, false, 20, 0], // never bought: out of stock
            ['Old Pack Candle', 'মোমবাতি (বন্ধ)', 'Household', null, 'pcs', 'box', 10, 6, 7, 10, false, 0, 0], // inactive
        ];
        foreach ($defs as $i => $d) {
            [$en, $bn, $c, $b, $bu, $pu, $per, $cost, $ws, $mrp, $exp, $min, $buy] = $d;
            $p = app(ProductService::class)->create(['name_en' => $en, 'name_bn' => $bn, 'category_id' => $cat[$c], 'brand_id' => $b ? $brand[$b] : null, 'min_stock' => $min, 'track_expiry' => $exp], [
                ['unit_name' => $bu, 'qty_in_base' => 1, 'is_base' => true, 'mrp' => $mrp, 'wholesale_price' => $ws, 'barcode' => sprintf('2000000%05d1', $i + 1)],
                ['unit_name' => $pu, 'qty_in_base' => $per, 'is_base' => false, 'mrp' => $mrp * $per, 'wholesale_price' => $ws * $per, 'barcode' => sprintf('2000000%05d2', $i + 1)],
            ], null, $this->admin);
            $this->products[] = ['p' => $p, 'base' => $p->units->firstWhere('is_base', true), 'pack' => $p->units->firstWhere('is_base', false), 'per' => $per, 'cost' => $cost, 'exp' => $exp, 'buy' => $buy];
        }
        app(ProductService::class)->setActive($this->products[18]['p'], false, $this->admin);
    }

    /** Suppliers, areas and retailers. */
    private function partners(): void
    {
        foreach ([['Demo Foods Distribution', 'ডেমো করিম', 45000], ['Demo Fresh Supply', 'ডেমো রহিমা', 0], ['Demo Care Ltd', 'ডেমো সালাম', 18000], ['Demo Home Products', 'ডেমো নাসরিন', 0], ['Demo Closed Supplier', null, 0]] as $i => [$n, $cp, $due]) {
            $this->suppliers[] = app(SupplierService::class)->create(['name' => $n, 'contact_person' => $cp, 'phone' => '0181000000'.$i, 'address' => 'ঢাকা (ডেমো)', 'opening_due' => (string) $due, 'opening_date' => $this->day(-56)], $this->admin);
        }
        app(SupplierService::class)->setActive($this->suppliers[4], false, $this->admin);
        $area = [];
        foreach (['মিরপুর', 'উত্তরা', 'মোহাম্মদপুর', 'ধানমন্ডি'] as $a) {
            $area[] = app(AreaService::class)->create($a, $this->admin)->id;
        }
        foreach ([['মায়ের দোয়া স্টোর', 30000, 5000], ['ভাই ভাই জেনারেল স্টোর', 50000, 12000], ['আল মদিনা ট্রেডার্স', 80000, 0], ['বিসমিল্লাহ স্টোর', 40000, 3500], ['নিউ ঢাকা ডিপার্টমেন্টাল', 100000, 0], ['সততা স্টোর', 25000, 0], ['রূপালী ভ্যারাইটি', 35000, 8000], ['জনতা স্টোর', 5000, 4500], ['একতা মুদি ঘর', 30000, 0], ['সবুজ বাংলা স্টোর', 45000, 2000], ['মিতালী কনফেকশনারি', 20000, 0], ['বন্ধ দোকান (ডেমো)', 10000, 1500]] as $i => [$n, $lim, $due]) {
            $this->retailers[] = app(RetailerService::class)->create(['shop_name' => $n, 'owner_name' => 'ডেমো মালিক '.($i + 1), 'phone' => sprintf('019100000%02d', $i + 1), 'address' => 'দোকান '.($i + 1).' (ডেমো)', 'area_id' => $area[$i % 4], 'credit_limit' => (string) $lim, 'opening_due' => (string) $due, 'opening_date' => $this->day(-56)], $this->admin);
        }
        app(RetailerService::class)->setActive($this->retailers[11], false, $this->admin);
    }

    /** One round of purchases, one bill per supplier. */
    private function buy(int $ago, int $round): void
    {
        $groups = [0 => [1, 4, 5, 6, 7, 8], 1 => [0, 2, 3, 9, 10, 11], 2 => [12, 13, 14], 3 => [15, 16]];
        foreach ($groups as $si => $idx) {
            $date = $this->travelTo($ago - $si, 11, 15);
            $items = [];
            $total = 0;
            foreach ($idx as $k) {
                $x = $this->products[$k];
                $cost = round($x['cost'] * $x['per'] * ($round ? 1.03 : 1), 2);
                // juice: first lot already expired by today; chips: expires within the warning window
                $exp = ! $x['exp'] ? null : ($k === 9 && ! $round ? $this->day(-5) : ($k === 6 && $round ? $this->day(12) : $this->day(150 + 10 * $k + 60 * $round)));
                $items[] = ['product_unit_id' => $x['pack']->id, 'quantity' => (string) $x['buy'], 'unit_cost' => (string) $cost, 'expiry_date' => $exp];
                $total += $x['buy'] * $cost;
            }
            $paid = $si % 2 ? 0 : floor($total * 0.4);
            app(PurchaseService::class)->record(new PurchaseData($this->suppliers[$si]->id, $date, sprintf('SINV-%04d', $round * 4 + $si + 1), $round ? 'দ্বিতীয় চালান (ডেমো)' : null, $items, (string) $paid, $this->bank->id), $this->admin);
        }
    }

    /** One invoice with random lines, limited to what is in stock on that day. */
    private function sell(int $ago, int $h, Retailer $r, User $u, float $paidShare, ?array $discount = null, int $lines = 0): Invoice
    {
        $date = $this->travelTo($ago, $h, mt_rand(0, 59));
        $this->actAs($u);
        $items = [];
        $total = 0;
        $lines = $lines ?: mt_rand(2, 5);
        $keys = range(0, 16);
        shuffle($keys);
        foreach ($keys as $k) {
            if (count($items) >= $lines) {
                break;
            }
            $x = $this->products[$k];
            $asPack = mt_rand(0, 2) === 0;
            $unit = $asPack ? $x['pack'] : $x['base'];
            $q = $asPack ? 1 : mt_rand(3, 15);
            if ((float) app(StockWriter::class)->availableForSale($x['p']) < $q * ($asPack ? $x['per'] : 1)) {
                continue;
            }
            $items[] = ['product_unit_id' => $unit->id, 'quantity' => (string) $q, 'unit_price' => (string) $unit->wholesale_price];
            $total += $q * $unit->wholesale_price;
        }
        [$dt, $dv] = $discount ?? [null, '0'];
        $total -= $dt === 'percent' ? $total * $dv / 100 : (float) $dv;
        $paid = number_format(floor($total * $paidShare), 2, '.', '');

        return app(InvoiceService::class)->create(new InvoiceData($r->id, $date, $items, $dt, (string) $dv, $paid, mt_rand(0, 3) ? $this->cash->id : $this->mfs->id, null, null, true), $u);
    }

    /** Day by day purchases, sales and collections. */
    private function dailyTrade(): void
    {
        for ($ago = 55; $ago >= 0; $ago--) {
            if ($ago === 55) {
                $this->buy(55, 0);
            }
            if ($ago === 24) {
                $this->buy(24, 1);
            }
            if ($ago > 51) {
                continue;
            }
            $count = $ago === 0 ? 2 : mt_rand(0, 2);
            for ($j = 0; $j < $count; $j++) {
                $r = $this->retailers[mt_rand(0, 10)];
                if ($r->is($this->retailers[7]) && $ago > 5) {
                    $r = $this->retailers[4]; // keep the small-limit shop for the over-limit case
                }
                $u = [$this->users['sales'], $this->users['sales2'], $this->admin][mt_rand(0, 2)];
                $disc = [null, null, ['percent', '2'], ['amount', '50']][mt_rand(0, 3)];
                $this->invoices[] = $this->sell($ago, 12 + $j * 3, $r, $u, [0, 0.5, 1, 0.3][mt_rand(0, 3)], $disc);
            }
            if ($ago % 6 === 0) { // collections against current due
                $date = $this->travelTo($ago, 18, 10);
                $this->actAs($this->users['accountant']);
                $due = app(RetailerBalance::class)->for(array_map(fn ($r) => $r->id, $this->retailers));
                $done = 0;
                foreach ($this->retailers as $r) {
                    if ($done >= 2 || $r->is($this->retailers[7]) || (float) $due[$r->id]['due'] < 3000) {
                        continue;
                    }
                    app(PaymentService::class)->collect(new PaymentData($r->id, (string) floor($due[$r->id]['due'] * 0.6), [$this->cash->id, $this->bank->id, $this->mfs->id][$done], $date, 'বাকি আদায় (ডেমো)'), $this->users['accountant']);
                    $done++;
                }
            }
        }
        $this->actAs($this->admin);
    }

    /** Over-limit, void, reversed, returned, damaged and counted records. */
    private function specialCases(): void
    {
        $this->travelTo(3, 15);
        $this->invoices[] = $this->sell(3, 15, $this->retailers[7], $this->admin, 0, null, 5); // over the credit limit
        $this->travelTo(2, 16);
        $this->actAs($this->admin);
        $toVoid = $this->sell(2, 16, $this->retailers[2], $this->admin, 0.5);
        app(InvoiceService::class)->void($toVoid, 'ভুল দোকানে ইনভয়েস (ডেমো)', $this->admin);
        $adv = app(PaymentService::class)->collect(new PaymentData($this->retailers[10]->id, '5000', $this->cash->id, $this->travelTo(2, 17), 'ভুল এন্ট্রি (ডেমো)', null, true), $this->admin);
        app(PaymentService::class)->reverse($adv, 'ভুল এন্ট্রি (ডেমো)', $this->admin);

        $cn = app(CreditNoteService::class);
        $notes = [];
        foreach ([[10, 'restock'], [15, 'damage'], [20, 'restock']] as $k => [$ix, $mode]) {
            $inv = $this->invoices[$ix];
            $it = InvoiceItem::where('invoice_id', $inv->id)->orderBy('id')->first();
            $notes[] = $cn->create(new CreditNoteData($inv->id, [['invoice_item_id' => $it->id, 'quantity' => '1', 'restock' => $mode]], $mode === 'damage' ? 'প্যাকেট ছেঁড়া (ডেমো)' : 'অতিরিক্ত পণ্য ফেরত (ডেমো)', $this->travelTo(2 - $k, 11)), $this->admin);
        }
        $cn->void($notes[2], 'ভুল ক্রেডিট নোট (ডেমো)', $this->admin);

        $sp = app(SupplierPaymentService::class);
        $sp->create($this->suppliers[0]->id, '30000', $this->bank->id, $this->travelTo(20, 13), null, 'আগের বাকি পরিশোধ (ডেমো)', $this->admin);
        $sp->create($this->suppliers[1]->id, '60000', $this->bank->id, $this->travelTo(12, 13), null, null, $this->admin);
        $rev = $sp->create($this->suppliers[2]->id, '5000', $this->cash->id, $this->travelTo(8, 13), null, null, $this->admin);
        $sp->reverse($rev, 'ডাবল এন্ট্রি (ডেমো)', $this->admin);

        $tr = app(TransferService::class);
        $tr->create(['from_account_id' => $this->cash->id, 'to_account_id' => $this->bank->id, 'amount' => '40000', 'transfer_date' => $this->travelTo(18, 17), 'note' => 'ব্যাংকে জমা (ডেমো)'], $this->admin);
        $tr->create(['from_account_id' => $this->mfs->id, 'to_account_id' => $this->bank->id, 'amount' => '10000', 'transfer_date' => $this->travelTo(9, 17)], $this->admin);
        $v = $tr->create(['from_account_id' => $this->bank->id, 'to_account_id' => $this->cash->id, 'amount' => '7000', 'transfer_date' => $this->travelTo(4, 17)], $this->admin)['transfer'];
        $tr->void($v, 'ভুল পরিমাণ (ডেমো)', $this->admin);

        $dm = app(DamageService::class);
        $dm->create($this->products[0]['p']->id, null, '3', 'broken', 'বোতল ভাঙা (ডেমো)', $this->travelTo(14, 12), $this->admin);
        $lot = StockLot::where('product_id', $this->products[9]['p']->id)->whereDate('expiry_date', $this->day(-5))->where('quantity', '>', 10)->first();
        $lot && $dm->create($this->products[9]['p']->id, $lot->id, '10', 'expired', 'মেয়াদ শেষ, আংশিক (ডেমো)', $this->travelTo(1, 12), $this->admin);

        $sc = app(StockCountService::class);
        $w = app(StockWriter::class);
        $d = $this->travelTo(1, 14);
        $row = $sc->addRow($this->products[3]['p']->id, bcsub($w->currentStock($this->products[3]['p']), '2', 3), 'গণনায় ২টি কম (ডেমো)', $d, $this->admin);
        $sc->adjust($row, $this->admin);
        $sc->addRow($this->products[15]['p']->id, bcadd($w->currentStock($this->products[15]['p']), '1', 3), 'গণনায় ১টি বেশি, অমীমাংসিত (ডেমো)', $d, $this->admin);
        $sc->addRow($this->products[12]['p']->id, $w->currentStock($this->products[12]['p']), null, $d, $this->admin);
    }
}
