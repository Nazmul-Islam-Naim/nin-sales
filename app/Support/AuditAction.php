<?php

namespace App\Support;

use ReflectionClass;

/** One vocabulary of audit action keys (data-dictionary AuditLog list plus role.* / user.* names). Add new keys here. */
final class AuditAction
{
    public const INVOICE_PRICE_CHANGED = 'invoice.price_changed';

    public const PRODUCT_PRICE_CHANGED = 'product.price_changed';

    public const PRODUCT_COST_CHANGED = 'product.cost_changed';

    public const STOCK_ADJUSTED = 'stock.adjusted';

    public const INVOICE_VOIDED = 'invoice.voided';

    public const PAYMENT_REVERSED = 'payment.reversed';

    public const PURCHASE_VOIDED = 'purchase.voided';

    public const CREDIT_LIMIT_CHANGED = 'credit_limit.changed';

    public const OPENING_DUE_CHANGED = 'opening_due.changed';

    public const SALARY_CHANGED = 'salary.changed';

    public const SALARY_PAID = 'salary.paid';

    public const EXPENSE_CREATED = 'expense.created';

    public const EXPENSE_VOIDED = 'expense.voided';

    public const EXPENSE_CATEGORY_SAVED = 'expense_category.saved';

    public const EXPENSE_CATEGORY_DELETED = 'expense_category.deleted';

    public const TRANSFER_CREATED = 'transfer.created';

    public const TRANSFER_VOIDED = 'transfer.voided';

    public const OWNER_CAPITAL = 'owner.capital';

    public const OWNER_WITHDRAWAL = 'owner.withdrawal';

    public const ACCOUNT_UPDATED = 'account.updated';

    public const CASH_DIFFERENCE = 'cash.difference';

    public const VAT_RATE_CHANGED = 'vat.rate_changed';

    public const VAT_MODE_CHANGED = 'vat.mode_changed';

    public const VAT_PRODUCT_CATEGORY_CHANGED = 'vat.product_category_changed';

    public const USER_CREATED = 'user.created';

    public const USER_UPDATED = 'user.updated';

    public const USER_DEACTIVATED = 'user.deactivated';

    public const USER_REACTIVATED = 'user.reactivated';

    public const USER_PASSWORD_RESET = 'user.password_reset';

    public const USER_PASSWORD_CHANGED = 'user.password_changed';

    public const ROLE_CREATED = 'role.created';

    public const ROLE_RENAMED = 'role.renamed';

    public const ROLE_UPDATED = 'role.updated';

    public const ROLE_PERMISSIONS_CHANGED = 'role.permissions_changed';

    public const ROLE_DELETED = 'role.deleted';

    public const INVOICE_PRINTED = 'invoice.printed';

    public const PRINTER_PROFILE_SAVED = 'printer_profile.saved';

    public const PRINTER_PROFILE_DELETED = 'printer_profile.deleted';

    public const CREDIT_NOTE_VOIDED = 'credit_note.voided';

    public const SUPPLIER_RETURN_VOIDED = 'supplier_return.voided';

    public const SUPPLIER_RETURN_CREATED = 'supplier_return.created';

    public const DELIVERY_CANCELLED = 'delivery.cancelled';

    public const DELIVERY_REOPENED = 'delivery.reopened';

    public const INCOME_CREATED = 'income.created';

    public const INCOME_VOIDED = 'income.voided';

    public const OWNER_VOIDED = 'owner.voided';

    public const RECURRING_EXPENSE_CREATED = 'recurring_expense.created';

    public const RECURRING_EXPENSE_UPDATED = 'recurring_expense.updated';

    public const SALARY_REVERSED = 'salary.reversed';

    public const VAT_SETTINGS_CHANGED = 'vat.settings_changed';

    public const CREDIT_APPROVED = 'credit.approved';

    public const STATEMENT_ADDED = 'bank_statement.added';

    public const STATEMENT_DELETED = 'bank_statement.deleted';

    public const STATEMENT_UNMATCHED = 'bank_statement.unmatched';

    public const CHEQUE_CLEARED = 'cheque.cleared';

    public const CHEQUE_BOUNCED = 'cheque.bounced';

    public const CHEQUE_CANCELLED = 'cheque.cancelled';

    public const CHEQUE_REDEPOSITED = 'cheque.redeposited';

    public const CREDIT_REJECTED = 'credit.rejected';

    public const QUOTATION_CANCELLED = 'quotation.cancelled';

    public const WEBSITE_REQUEST_UPDATED = 'website_request.updated';

    public const SETTINGS_CHANGED = 'settings.changed';

    public const IMPORT_COMPLETED = 'import.completed';

    public const BACKUP_DOWNLOADED = 'backup.downloaded';

    public const PRODUCT_CREATED = 'product.created';

    public const PRODUCT_UPDATED = 'product.updated';

    public const PRODUCT_DEACTIVATED = 'product.deactivated';

    public const PRODUCT_REACTIVATED = 'product.reactivated';

    public const PRODUCT_DELETED = 'product.deleted';

    public const CATEGORY_CREATED = 'category.created';

    public const CATEGORY_UPDATED = 'category.updated';

    public const CATEGORY_DELETED = 'category.deleted';

    public const BRAND_CREATED = 'brand.created';

    public const BRAND_UPDATED = 'brand.updated';

    public const BRAND_DELETED = 'brand.deleted';

    public const RETAILER_CREATED = 'retailer.created';

    public const RETAILER_UPDATED = 'retailer.updated';

    public const RETAILER_DEACTIVATED = 'retailer.deactivated';

    public const RETAILER_REACTIVATED = 'retailer.reactivated';

    public const RETAILER_DELETED = 'retailer.deleted';

    public const SUPPLIER_CREATED = 'supplier.created';

    public const SUPPLIER_UPDATED = 'supplier.updated';

    public const SUPPLIER_DEACTIVATED = 'supplier.deactivated';

    public const SUPPLIER_REACTIVATED = 'supplier.reactivated';

    public const SUPPLIER_DELETED = 'supplier.deleted';

    public const ACCOUNT_CREATED = 'account.created';

    public const ACCOUNT_DEACTIVATED = 'account.deactivated';

    public const ACCOUNT_REACTIVATED = 'account.reactivated';

    public const ACCOUNT_DELETED = 'account.deleted';

    public const AREA_CREATED = 'area.created';

    public const AREA_UPDATED = 'area.updated';

    public const AREA_DELETED = 'area.deleted';

    /** @return list<string> */
    public static function all(): array
    {
        return array_values((new ReflectionClass(self::class))->getConstants());
    }

    /** @return array<string, list<string>> module (part before the dot) => action keys */
    public static function grouped(): array
    {
        $out = [];
        foreach (self::all() as $key) {
            $out[strstr($key, '.', true)][] = $key;
        }
        ksort($out);

        return $out;
    }
}
