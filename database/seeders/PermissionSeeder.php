<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

/** Catalogue of `module.action` keys (docs/screens.md plus nav/spec keys). Idempotent: upsert by key. Append new keys here. */
class PermissionSeeder extends Seeder
{
    /** key => [label_bn, label_en]; module is the part before the dot. */
    public const KEYS = [
        'account.cash_count' => ['ক্যাশ গণনা', 'Cash count'],
        'account.manage' => ['অ্যাকাউন্ট পরিচালনা', 'Manage accounts'],
        'account.reconcile' => ['ব্যাংকের হিসাব মেলানো', 'Reconcile with the bank'],
        'account.transfer' => ['অ্যাকাউন্ট ট্রান্সফার', 'Transfer between accounts'],
        'account.view' => ['অ্যাকাউন্ট দেখা', 'View accounts'],
        'audit.view' => ['অডিট লগ দেখা', 'View audit log'],
        'cashbook.view' => ['ক্যাশবুক দেখা', 'View cashbook'],
        'credit.approve' => ['লিমিটের বেশি বাকি অনুমোদন', 'Approve credit over the limit'],
        'credit_note.create' => ['ক্রেডিট নোট বানানো', 'Create credit notes'],
        'credit_note.view' => ['ক্রেডিট নোট দেখা', 'View credit notes'],
        'credit_note.void' => ['ক্রেডিট নোট বাতিল', 'Void credit notes'],
        'damage.create' => ['ড্যামেজ এন্ট্রি', 'Record damage'],
        'dashboard.view' => ['ড্যাশবোর্ড দেখা', 'View dashboard'],
        'delivery.cancel' => ['ডেলিভারি বাতিল', 'Cancel deliveries'],
        'delivery.reopen' => ['ডেলিভারি পুনরায় খোলা', 'Reopen deliveries'],
        'delivery.update' => ['ডেলিভারি আপডেট', 'Update deliveries'],
        'delivery.view' => ['ডেলিভারি দেখা', 'View deliveries'],
        'deposit.view' => ['জমা দেখা', 'View deposits'],
        'expense.create' => ['খরচ যোগ', 'Create expenses'],
        'expense.manage' => ['খরচ পরিচালনা', 'Manage expenses'],
        'expense.view' => ['খরচ দেখা', 'View expenses'],
        'expense.void' => ['খরচ বাতিল', 'Void expenses'],
        'import.run' => ['ইমপোর্ট চালানো', 'Run imports'],
        'import.view' => ['ইমপোর্ট দেখা', 'View imports'],
        'inbox.manage' => ['ওয়েবসাইটের অনুরোধ সামলানো', 'Handle website requests'],
        'income.manage' => ['আয় পরিচালনা', 'Manage income'],
        'invoice.change_price' => ['ইনভয়েসে দাম বদল', 'Change price on invoice'],
        'invoice.create' => ['ইনভয়েস বানানো', 'Create invoices'],
        'invoice.print' => ['ইনভয়েস প্রিন্ট', 'Print invoices'],
        'invoice.view' => ['ইনভয়েস দেখা', 'View invoices'],
        'invoice.void' => ['ইনভয়েস বাতিল', 'Void invoices'],
        'order.create' => ['অর্ডার নেওয়া', 'Take orders'],
        'owner.manage' => ['মালিকের লেনদেন', 'Manage owner transactions'],
        'payment.create' => ['পেমেন্ট নেওয়া', 'Receive payments'],
        'payment.reverse' => ['পেমেন্ট রিভার্স', 'Reverse payments'],
        'payment.view' => ['পেমেন্ট দেখা', 'View payments'],
        'pos.use' => ['POS ব্যবহার', 'Use POS'],
        'product.update' => ['পণ্য যোগ/বদল', 'Create and edit products'],
        'product.view' => ['পণ্য দেখা', 'View products'],
        'product.view_cost' => ['পণ্যের কস্ট দেখা', 'View product cost'],
        'purchase.create' => ['ক্রয় যোগ', 'Create purchases'],
        'purchase.view' => ['ক্রয় দেখা', 'View purchases'],
        'purchase.void' => ['ক্রয় বাতিল', 'Void purchases'],
        'quotation.create' => ['কোটেশন বানানো/বাতিল', 'Create and cancel quotations'],
        'quotation.view' => ['কোটেশন দেখা', 'View quotations'],
        'report.cash_flow' => ['ক্যাশ ফ্লো রিপোর্ট', 'Cash flow report'],
        'report.delivery' => ['ডেলিভারি রিপোর্ট', 'Delivery report'],
        'report.due' => ['বাকি রিপোর্ট', 'Due report'],
        'report.expense' => ['খরচ রিপোর্ট', 'Expense report'],
        'report.price_changes' => ['দাম বদলের রিপোর্ট', 'Price changes report'],
        'report.profit' => ['লাভ রিপোর্ট', 'Profit report'],
        'report.sales' => ['বিক্রয় রিপোর্ট', 'Sales report'],
        'report.stock' => ['স্টক রিপোর্ট', 'Stock report'],
        'report.supplier' => ['সরবরাহকারী রিপোর্ট', 'Supplier report'],
        'report.vat' => ['ভ্যাট রিপোর্ট', 'VAT report'],
        'report.view' => ['রিপোর্ট হাব দেখা', 'View report hub'],
        'reminder.send' => ['বাকির তাগাদা পাঠানো', 'Send due reminders'],
        'retailer.credit_limit' => ['ক্রেডিট লিমিট বদল', 'Change credit limit'],
        'retailer.update' => ['রিটেইলার যোগ/বদল', 'Create and edit retailers'],
        'retailer.view' => ['রিটেইলার দেখা', 'View retailers'],
        'role.manage' => ['রোল পরিচালনা', 'Manage roles'],
        'salary.manage' => ['বেতন পরিচালনা', 'Manage salaries'],
        'salary.pay' => ['বেতন পরিশোধ', 'Pay salaries'],
        'salary.view' => ['বেতন দেখা', 'View salaries'],
        'settings.backup' => ['ব্যাকআপ সেটিংস', 'Backup settings'],
        'settings.manage' => ['সেটিংস পরিচালনা', 'Manage settings'],
        'settings.printer' => ['প্রিন্টার সেটিংস', 'Printer settings'],
        'settings.vat' => ['ভ্যাট সেটিংস', 'VAT settings'],
        'settings.view' => ['সেটিংস দেখা', 'View settings'],
        'stock.adjust' => ['স্টক সমন্বয়', 'Adjust stock'],
        'stock.view' => ['স্টক দেখা', 'View stock'],
        'supplier.update' => ['সরবরাহকারী যোগ/বদল', 'Create and edit suppliers'],
        'supplier.view' => ['সরবরাহকারী দেখা', 'View suppliers'],
        'supplier_payment.create' => ['সরবরাহকারীকে পেমেন্ট', 'Pay suppliers'],
        'supplier_payment.reverse' => ['সরবরাহকারী পেমেন্ট ফেরত', 'Reverse supplier payments'],
        'supplier_payment.view' => ['সরবরাহকারী পেমেন্ট দেখা', 'View supplier payments'],
        'supplier_return.create' => ['সরবরাহকারী ফেরত', 'Create supplier returns'],
        'supplier_return.void' => ['সরবরাহকারী ফেরত বাতিল', 'Void supplier returns'],
        'trip.create' => ['ট্রিপ বানানো', 'Create trips'],
        'trip.view' => ['ট্রিপ দেখা', 'View trips'],
        'user.manage' => ['ইউজার পরিচালনা', 'Manage users'],
    ];

    public function run(): void
    {
        $rows = [];
        foreach (self::KEYS as $key => [$bn, $en]) {
            $rows[] = ['key' => $key, 'module' => explode('.', $key)[0], 'label_bn' => $bn, 'label_en' => $en];
        }
        Permission::upsert($rows, ['key'], ['module', 'label_bn', 'label_en']);
    }
}
