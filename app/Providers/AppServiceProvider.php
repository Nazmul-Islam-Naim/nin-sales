<?php

namespace App\Providers;

use App\Domain\Accounts\AccountBalanceSourceRegistry;
use App\Domain\Accounts\TransferSource;
use App\Domain\CreditNotes\ActiveCreditNoteCheck;
use App\Domain\CreditNotes\CreditNoteSource;
use App\Domain\Expenses\ExpenseAccountSource;
use App\Domain\Invoices\InvoiceDeliveryCheck;
use App\Domain\Invoices\InvoiceReturnCheck;
use App\Domain\Invoices\InvoiceSource;
use App\Domain\Invoices\NoInvoiceDeliveryCheck;
use App\Domain\Invoices\PaymentRecorder;
use App\Domain\Payments\InvoicePaymentRecorder;
use App\Domain\Payments\PaymentAccountSource;
use App\Domain\Payments\PaymentSource;
use App\Domain\Products\ProductUsage;
use App\Domain\Purchases\NoPurchaseReturnCheck;
use App\Domain\Purchases\PurchaseProductUsage;
use App\Domain\Purchases\PurchaseReturnCheck;
use App\Domain\Purchases\PurchaseSource;
use App\Domain\Purchases\StockMovementWriter;
use App\Domain\Purchases\SupplierPaymentAccountSource;
use App\Domain\Purchases\SupplierPaymentSource;
use App\Domain\Retailers\BalanceSourceRegistry;
use App\Domain\Retailers\OpeningDueSource;
use App\Domain\Settings\SettingService;
use App\Domain\Stock\StockWriter;
use App\Domain\Suppliers\SupplierBalanceSourceRegistry;
use App\Domain\Suppliers\SupplierOpeningDueSource;
use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Damage;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LoginLog;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StockCount;
use App\Models\StockLot;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ProductUsage::class, PurchaseProductUsage::class); // spec 006 seam; spec 010 purchases are the first user (invoices/stock extend it later)
        $this->app->bind(StockMovementWriter::class, StockWriter::class); // spec 011 real writer; NoStockMovementWriter stays as the spec 010 stub
        $this->app->bind(PurchaseReturnCheck::class, NoPurchaseReturnCheck::class); // spec 018 rebinds
        $this->app->bind(PaymentRecorder::class, InvoicePaymentRecorder::class); // spec 013 (NoPaymentRecorder stays as the old stub)
        $this->app->bind(InvoiceReturnCheck::class, ActiveCreditNoteCheck::class); // spec 014 (NoInvoiceReturnCheck stays as the old stub)
        $this->app->bind(InvoiceDeliveryCheck::class, NoInvoiceDeliveryCheck::class); // spec 019 rebinds
        // spec 007: later specs (invoice, payment, credit note) call ->register() on this registry from their own provider
        $this->app->singleton(BalanceSourceRegistry::class, function () {
            $r = new BalanceSourceRegistry;
            $r->register(new OpeningDueSource);
            $r->register(new InvoiceSource); // spec 012
            $r->register(new PaymentSource); // spec 013
            $r->register(new CreditNoteSource); // spec 014

            return $r;
        });
        // spec 008: purchase, supplier payment and supplier return specs register their sources here
        $this->app->singleton(SupplierBalanceSourceRegistry::class, function () {
            $r = new SupplierBalanceSourceRegistry;
            $r->register(new SupplierOpeningDueSource);
            $r->register(new PurchaseSource);
            $r->register(new SupplierPaymentSource);

            return $r;
        });
        // spec 009: collection, payment, expense, income, owner and salary specs register their sources here
        $this->app->singleton(AccountBalanceSourceRegistry::class, function () {
            $r = new AccountBalanceSourceRegistry;
            $r->register(new TransferSource);
            $r->register(new SupplierPaymentAccountSource);
            $r->register(new PaymentAccountSource); // spec 013
            $r->register(new ExpenseAccountSource); // spec 017

            return $r;
        });
        $this->app->singleton(SettingService::class); // request-local cache lives on the instance
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // audit_logs.entity_type stores these aliases, never class names; add each new model here.
        Relation::enforceMorphMap([
            'user' => User::class, 'role' => Role::class, 'permission' => Permission::class,
            'audit_log' => AuditLog::class, 'login_log' => LoginLog::class, 'setting' => Setting::class,
            'product' => Product::class, 'product_unit' => ProductUnit::class, 'category' => Category::class, 'brand' => Brand::class,
            'retailer' => Retailer::class, 'area' => Area::class,
            'supplier' => Supplier::class,
            'account' => Account::class, 'account_transfer' => AccountTransfer::class,
            'expense' => Expense::class, 'expense_category' => ExpenseCategory::class,
            'purchase' => Purchase::class, 'purchase_item' => PurchaseItem::class, 'stock_lot' => StockLot::class, 'stock_count' => StockCount::class, 'damage' => Damage::class, 'supplier_payment' => SupplierPayment::class,
            'invoice' => Invoice::class, 'invoice_item' => InvoiceItem::class, 'payment' => Payment::class,
            'credit_note' => CreditNote::class, 'credit_note_item' => CreditNoteItem::class,
            'credit_note' => CreditNote::class, 'credit_note_item' => CreditNoteItem::class,
        ]);

        // docs/deploy.md: behind a proxy set TRUSTED_PROXIES so the real client IP is logged and throttled
        $proxies = config('auth_login.trusted_proxies');
        if ($proxies) {
            TrustProxies::at($proxies === '*' ? '*' : explode(',', $proxies));
        }

        // Every `module.action` ability is a permission gate. Super Admin passes all, unseeded keys are denied.
        // ponytail: resolved lazily instead of looping the permissions table, so boot never touches the DB.
        Gate::before(function ($user, string $ability) {
            if (! preg_match('/^[a-z_]+\.[a-z_]+$/', $ability)) {
                return null;
            }

            return $user->is_super_admin ? true : Permissions::allows($user, $ability);
        });
    }
}
