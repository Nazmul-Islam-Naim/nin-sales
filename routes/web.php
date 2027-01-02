<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\ImportFileController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\ShopController;
use App\Http\Middleware\CanAny;
use App\Http\Middleware\LandOnAllowedPage;
use App\Http\Middleware\NoStore;
use App\Http\Middleware\ShopOpen;
use App\Livewire\Accounts;
use App\Livewire\CashBook;
use App\Livewire\Cheques;
use App\Livewire\CreditApprovals;
use App\Livewire\CreditNotes;
use App\Livewire\Dashboard;
use App\Livewire\Deliveries;
use App\Livewire\Expenses;
use App\Livewire\Imports;
use App\Livewire\Inbox;
use App\Livewire\Invoices;
use App\Livewire\OtherMoney;
use App\Livewire\Payments;
use App\Livewire\Pos;
use App\Livewire\Products;
use App\Livewire\Purchases;
use App\Livewire\Quotations;
use App\Livewire\Reconciliation;
use App\Livewire\Reminders;
use App\Livewire\Reports;
use App\Livewire\Retailers;
use App\Livewire\Salary;
use App\Livewire\Settings;
use App\Livewire\Stock;
use App\Livewire\SupplierPayments;
use App\Livewire\SupplierReturns;
use App\Livewire\Suppliers;
use App\Livewire\Trips;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class);
Route::post('/locale', [LocaleController::class, 'update']);

// Public catalog, no login (spec 029)
Route::middleware(ShopOpen::class)->prefix('shop')->name('shop.')->group(function () {
    Route::get('/', [ShopController::class, 'index'])->name('index');
    Route::get('/products/{product}', [ShopController::class, 'show'])->name('show')->whereNumber('product');
    Route::post('/list', [ShopController::class, 'updateList'])->name('list');
    Route::get('/request', [ShopController::class, 'form'])->name('request');
    Route::post('/request', [ShopController::class, 'submit'])->name('submit');
    Route::get('/request/done', [ShopController::class, 'done'])->name('done');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware(['auth', NoStore::class])->group(function () {
    Route::get('/', Dashboard\Index::class)->name('dashboard')->middleware(LandOnAllowedPage::class); // spec 028
    Route::post('/logout', [LoginController::class, 'destroy']);
    Route::get('/account', [AccountController::class, 'show']);
    Route::put('/account/password', [AccountController::class, 'password']);
    Route::put('/account/preferences', [AccountController::class, 'preferences']);
    Route::get('/session/ping', [AccountController::class, 'ping']);

    Route::middleware('can:role.manage')->group(function () {
        Route::view('/roles', 'roles.index');
        Route::view('/roles/create', 'roles.edit', ['role' => null]);
        // Plain id (not model binding) so authorization runs before the 404 lookup.
        Route::get('/roles/{role}', fn (string $role) => view('roles.edit', ['role' => Role::findOrFail($role)->id]))->whereNumber('role');
    });

    Route::middleware('can:user.manage')->group(function () {
        Route::view('/users', 'users.index');
        Route::view('/users/create', 'users.form', ['user' => null]);
        Route::get('/users/{user}/edit', fn (string $user) => view('users.form', ['user' => User::findOrFail($user)->id]))->whereNumber('user');
    });

    // Read-only: GET pages only, never a write route (spec 005).
    Route::middleware('can:audit.view')->group(function () {
        Route::view('/audit-log', 'audit.index');
        Route::view('/audit-log/logins', 'audit.logins');
    });

    // Hub: settings.view or settings.manage; each child page has its own permission (Livewire actions re-check).
    Route::get('/settings', Settings\Hub::class)->name('settings.index')->middleware(CanAny::class.':settings.view,settings.manage');
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('/settings/company', Settings\Company::class)->name('settings.company');
        Route::get('/settings/reminders', Settings\Reminders::class)->name('settings.reminders');
        Route::get('/settings/credit', Settings\Credit::class)->name('settings.credit');
        Route::get('/settings/website', Settings\Website::class)->name('settings.website');
        Route::get('/settings/security', Settings\Security::class)->name('settings.security');
    });
    // Printing (spec 015). Fixed path (test) before the parameterised ones; the controller records each real print.
    Route::get('/settings/printer/test', [PrintController::class, 'test'])->name('settings.printer.test')->middleware('can:settings.printer');
    Route::get('/settings/vat', Settings\Vat::class)->name('settings.vat')->middleware('can:settings.vat');
    Route::get('/settings/vat/categories', Settings\VatCategories::class)->name('settings.vat.categories')->middleware('can:settings.vat');
    Route::get('/settings/printer', Settings\Printer::class)->name('settings.printer')->middleware('can:settings.printer');
    Route::get('/invoices/{invoice}/print', [PrintController::class, 'invoice'])->name('invoices.print')->middleware('can:invoice.print');
    Route::get('/payments/{payment}/receipt', [PrintController::class, 'receipt'])->name('payments.receipt')->middleware('can:invoice.print');
    Route::get('/credit-notes/{credit_note}/print', [PrintController::class, 'creditNote'])->name('credit-notes.print')->middleware('can:invoice.print');

    Route::middleware('can:settings.backup')->group(function () {
        Route::get('/settings/backup', Settings\Backup::class)->name('settings.backup');
        Route::get('/settings/backup/{name}/download', [BackupController::class, 'download'])->name('settings.backup.download');
    });

    // Fixed paths first so /products/{product} never swallows them. Livewire actions re-check permissions.
    Route::middleware('can:product.view')->get('/products', Products\Index::class)->name('products.index');
    Route::middleware('can:product.update')->group(function () {
        Route::get('/products/create', Products\Form::class)->name('products.create');
        Route::get('/products/categories', Products\Taxonomy::class)->name('products.categories');
        Route::get('/products/brands', Products\Taxonomy::class)->name('products.brands');
        Route::get('/products/{product}/edit', Products\Form::class)->name('products.edit')->whereNumber('product');
    });
    Route::get('/products/{product}', Products\Show::class)->name('products.show')->middleware('can:product.view')->whereNumber('product');

    // /retailers/create before {retailer}. Livewire actions re-check permissions.
    Route::middleware('can:retailer.view')->get('/retailers', Retailers\Index::class)->name('retailers.index');
    Route::middleware('can:retailer.update')->group(function () {
        Route::get('/retailers/create', Retailers\Form::class)->name('retailers.create');
        Route::get('/retailers/{retailer}/edit', Retailers\Form::class)->name('retailers.edit')->whereNumber('retailer');
    });
    Route::get('/retailers/{retailer}', Retailers\Show::class)->name('retailers.show')->middleware('can:retailer.view')->whereNumber('retailer');

    // /suppliers/create before {supplier}. Livewire actions re-check permissions.
    Route::middleware('can:supplier.view')->get('/suppliers', Suppliers\Index::class)->name('suppliers.index');
    Route::middleware('can:supplier.update')->group(function () {
        Route::get('/suppliers/create', Suppliers\Form::class)->name('suppliers.create');
        Route::get('/suppliers/{supplier}/edit', Suppliers\Form::class)->name('suppliers.edit')->whereNumber('supplier');
    });
    Route::get('/suppliers/{supplier}', Suppliers\Show::class)->name('suppliers.show')->middleware('can:supplier.view')->whereNumber('supplier');

    // Money accounts (spec 009). Not /account, which is "my account". Fixed paths before {account}.
    Route::middleware('can:account.view')->get('/accounts', Accounts\Index::class)->name('accounts.index');
    Route::get('/accounts/create', Accounts\Form::class)->name('accounts.create')->middleware('can:account.manage');
    Route::get('/accounts/transfers', Accounts\Transfers::class)->name('transfers.index')->middleware('can:account.transfer');
    Route::get('/accounts/{account}/edit', Accounts\Form::class)->name('accounts.edit')->middleware('can:account.manage')->whereNumber('account');
    Route::get('/accounts/{account}', Accounts\Show::class)->name('accounts.show')->middleware('can:account.view')->whereNumber('account');

    // Purchases and supplier payments (spec 010). Fixed paths before {purchase}. No edit/delete route exists on purpose.
    Route::middleware('can:purchase.view')->get('/purchases', Purchases\Index::class)->name('purchases.index');
    Route::get('/purchases/create', Purchases\Form::class)->name('purchases.create')->middleware('can:purchase.create');
    Route::get('/purchases/{purchase}', Purchases\Show::class)->name('purchases.show')->middleware('can:purchase.view');
    Route::get('/supplier-payments', SupplierPayments\Index::class)->name('supplier-payments.index')->middleware('can:supplier_payment.view');
    Route::get('/supplier-payments/create', SupplierPayments\Form::class)->name('supplier-payments.create')->middleware('can:supplier_payment.create');

    // Supplier returns / debit notes (spec 018). No edit/update/delete route exists on purpose; fixed path before {supplier_return}.
    Route::get('/supplier-returns', SupplierReturns\Index::class)->name('supplier-returns.index')->middleware('can:purchase.view');
    Route::get('/supplier-returns/create', SupplierReturns\Form::class)->name('supplier-returns.create')->middleware('can:supplier_return.create');
    Route::get('/supplier-returns/{supplier_return}/print', [PrintController::class, 'debitNote'])->name('supplier-returns.print')->middleware('can:purchase.view');
    Route::get('/supplier-returns/{supplier_return}', SupplierReturns\Show::class)->name('supplier-returns.show')->middleware('can:purchase.view');

    // Stock (spec 011). No write routes for movements on purpose. Livewire actions re-check permissions.
    Route::get('/stock', Stock\Index::class)->name('stock.index')->middleware('can:stock.view');
    Route::get('/stock/movements', Stock\Movements::class)->name('stock.movements')->middleware('can:stock.view');
    Route::get('/stock/counts', Stock\Counts::class)->name('stock.counts')->middleware('can:stock.adjust');
    Route::get('/stock/damages', Stock\Damages::class)->name('stock.damages')->middleware('can:damage.create');

    // Website requests and quotations (spec 030). Livewire actions re-check permissions.
    Route::middleware('can:inbox.manage')->group(function () {
        Route::get('/inbox', Inbox\Index::class)->name('inbox.index');
        Route::get('/inbox/{request}', Inbox\Show::class)->name('inbox.show')->whereNumber('request');
    });
    Route::get('/quotations', Quotations\Index::class)->name('quotations.index')->middleware('can:quotation.view');
    Route::get('/quotations/create', Quotations\Form::class)->name('quotations.create')->middleware('can:quotation.create');
    Route::get('/quotations/{quotation}', Quotations\Show::class)->name('quotations.show')->middleware('can:quotation.view')->whereNumber('quotation');
    Route::get('/quotations/{quotation}/print', [PrintController::class, 'quotation'])->name('quotations.print')->middleware('can:quotation.view')->whereNumber('quotation');

    // Due reminders (spec 032).
    Route::middleware('can:reminder.send')->group(function () {
        Route::get('/reminders', Reminders\Index::class)->name('reminders.index');
        Route::get('/reminders/history', Reminders\History::class)->name('reminders.history');
    });

    // Credit approvals (spec 031): approvers see all, others their own.
    Route::get('/credit-approvals', CreditApprovals\Index::class)->name('credit-approvals.index')->middleware(CanAny::class.':credit.approve,invoice.create');

    // Invoices (spec 012). No edit/delete route exists on purpose; orders/create is a fixed path. Livewire actions re-check permissions.
    Route::get('/invoices', Invoices\Index::class)->name('invoices.index')->middleware('can:invoice.view');
    Route::get('/orders/create', Invoices\Form::class)->name('orders.create')->middleware('can:invoice.create');
    Route::get('/invoices/{invoice}', Invoices\Show::class)->name('invoices.show')->middleware('can:invoice.view');

    // POS (spec 016): counter billing over the same invoice service. Livewire actions re-check permissions.
    Route::get('/pos', Pos\Index::class)->name('pos.index')->middleware(['can:pos.use', 'can:invoice.create']);

    // Payment collection (spec 013). No edit/update/delete route exists on purpose; fixed path only.
    Route::get('/payments', Payments\Index::class)->name('payments.index')->middleware('can:payment.view');
    Route::get('/payments/create', Payments\Form::class)->name('payments.create')->middleware('can:payment.create');

    // Cheques (spec 033). Each direction is checked again inside.
    Route::get('/cheques', Cheques\Index::class)->name('cheques.index')->middleware('can:see-cheques');
    Route::get('/cheques/create', Cheques\Form::class)->name('cheques.create')->middleware(CanAny::class.':payment.create,supplier_payment.create');

    // Credit notes (spec 014). No edit/update/delete route exists on purpose; fixed paths before {credit_note}.
    Route::get('/credit-notes', CreditNotes\Index::class)->name('credit-notes.index')->middleware('can:credit_note.view');
    Route::get('/credit-notes/create', CreditNotes\Form::class)->name('credit-notes.create')->middleware('can:credit_note.create');
    Route::get('/credit-notes/{credit_note}', CreditNotes\Show::class)->name('credit-notes.show')->middleware('can:credit_note.view');

    // Cash book and day-end count (spec 023). Counts are permanent: no edit/delete exists on purpose.
    Route::get('/cash-book', CashBook\Index::class)->name('cash-book.index')->middleware('can:account.view');
    Route::get('/cash-book/print', [PrintController::class, 'cashBook'])->name('cash-book.print')->middleware('can:account.view');
    Route::get('/bank-reconciliation', Reconciliation\Index::class)->name('reconciliation.index')->middleware('can:account.reconcile'); // spec 034
    Route::get('/bank-reconciliation/upload', Reconciliation\Upload::class)->name('reconciliation.upload')->middleware('can:account.reconcile');
    Route::get('/cash-count', CashBook\Count::class)->name('cash-count.index')->middleware('can:account.cash_count');

    // Staff and salary (spec 022). Entries are reversed, never edited; fixed paths before {staff}.
    Route::get('/staff', Salary\StaffIndex::class)->name('staff.index')->middleware('can:salary.view');
    Route::get('/staff/create', Salary\StaffForm::class)->name('staff.create')->middleware('can:salary.manage');
    Route::get('/staff/pay', Salary\Entry::class)->name('staff.pay')->middleware('can:salary.pay');
    Route::get('/staff/{staff}', Salary\History::class)->name('staff.show')->middleware('can:salary.view')->whereNumber('staff');
    Route::get('/staff/{staff}/edit', Salary\StaffForm::class)->name('staff.edit')->middleware('can:salary.manage')->whereNumber('staff');

    // Other income and owner money (spec 021). Created and voided on the page; no edit/delete exists on purpose.
    Route::get('/other-income', OtherMoney\Income::class)->name('other-income.index')->middleware('can:income.manage');
    Route::get('/owner-money', OtherMoney\Owner::class)->name('owner-money.index')->middleware('can:owner.manage');

    // Expenses (spec 017). No edit/delete route exists on purpose; fixed paths before {expense}.
    Route::get('/expenses', Expenses\Index::class)->name('expenses.index')->middleware('can:expense.view');
    Route::get('/expenses/create', Expenses\Form::class)->name('expenses.create')->middleware('can:expense.create');
    Route::get('/expenses/categories', Expenses\Categories::class)->name('expenses.categories')->middleware('can:expense.manage');
    Route::get('/expenses/recurring', Expenses\Recurring::class)->name('expenses.recurring')->middleware('can:expense.view'); // spec 020
    Route::get('/expenses/{expense}', Expenses\Show::class)->name('expenses.show')->middleware('can:expense.view');
    Route::get('/expenses/{expense}/receipt', ExpenseReceiptController::class)->name('expenses.receipt')->middleware('can:expense.view');

    // Reports (spec 027). Each report checks its own permissions, on the page and in the print.
    Route::get('/reports', Reports\Index::class)->name('reports.index')->middleware('can:report.view');
    Route::get('/reports/{report}', Reports\Show::class)->name('reports.show');
    Route::get('/reports/{report}/print', [PrintController::class, 'report'])->name('reports.print');

    // Excel import (spec 026). Files are private; these two routes are the only way out.
    Route::get('/imports', Imports\Index::class)->name('imports.index')->middleware('can:import.run');
    Route::get('/imports/history', Imports\History::class)->name('imports.history')->middleware('can:import.view');
    Route::get('/imports/templates/{type}', [ImportFileController::class, 'template'])->name('imports.template')->middleware('can:import.run');
    Route::get('/imports/{import}/errors', [ImportFileController::class, 'errors'])->name('imports.errors')->middleware('can:import.view')->whereNumber('import');

    // Deliveries and trips (spec 019). No delete route exists on purpose; services limit a driver to their own trips.
    Route::get('/deliveries', Deliveries\Index::class)->name('deliveries.index')->middleware('can:delivery.view');
    Route::get('/deliveries/create', Deliveries\Form::class)->name('deliveries.create')->middleware('can:delivery.update');
    Route::get('/deliveries/{delivery}', Deliveries\Show::class)->name('deliveries.show')->middleware('can:delivery.view')->whereNumber('delivery');
    Route::get('/trips', Trips\Index::class)->name('trips.index')->middleware('can:trip.view');
    Route::get('/trips/create', Trips\Form::class)->name('trips.create')->middleware('can:trip.create');
    Route::get('/trips/{trip}', Trips\Show::class)->name('trips.show')->middleware('can:trip.view');
    Route::get('/trips/{trip}/print', [PrintController::class, 'trip'])->name('trips.print')->middleware('can:trip.view');

    if (app()->environment('local')) {
        Route::view('/dev/components', 'dev.components');
    }
});
