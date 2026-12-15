version: 1

# Contract 012 — Order and invoice

Spec: `docs/specs/specs/012-order-and-invoice.md`. No HTTP API: Laravel + Livewire in one app. This contract fixes the Domain API, routes, ownership and lang so backend and UI can be built in parallel.

## Ownership

| Layer | Owns |
|---|---|
| backend | `database/migrations/*`, `app/Models/{Invoice,InvoiceItem}.php`, `app/Domain/Invoices/*`, `app/Domain/Stock/StockWriter.php` (extend only, see below), `app/Domain/Purchases/PurchaseProductUsage.php` (extend), `app/Providers/AppServiceProvider.php`, `routes/web.php`, `tests/Feature/InvoicesTest.php` |
| UI | `app/Livewire/Invoices/*`, `resources/views/livewire/invoices/*`, `lang/{bn,en}/invoices.php`, `lang/{bn,en}/nav.php` + `config/navigation.php` (nav only). `tests/Feature/InvoicesUiTest.php` is written later by test-writer. |

UI never edits routes. Backend must not run `php artisan migrate` on the dev DB.

## Data

`invoices` and `invoice_items` exactly as `docs/specs/data-dictionary.md` group 6, plus `invoices.idempotency_token varchar(64) nullable unique`. `number_counters(name varchar, fiscal_year varchar default '', last_value int)` with unique (`name`,`fiscal_year`) (do NOT reuse the existing `counters` table). Indexes: `invoices(retailer_id, invoice_date)`, `invoices(status)`, unique `invoice_no`, unique (`fiscal_year`,`serial`), `invoice_items(invoice_id)`, `invoice_items(product_unit_id)`. No `deleted_at` on invoices. Money `decimal(14,2)`, cost `decimal(14,4)`, qty `decimal(14,3)`. Morph map: `invoice`, `invoice_item`.

Invoice number: `INV-` + serial zero-padded to 6, from `NumberAllocator::next('invoice')` (`lockForUpdate` on the counter row, inside the invoice transaction, so a rolled-back invoice does not consume a number). `fiscal_year` stays null and `vat_mode_snapshot` = `off` for now (spec 024 adds the fiscal-year form). `InvoiceItem::$hidden = ['cost_at_sale']`.

## Permissions

Existing: `invoice.view`, `invoice.create`, `invoice.void`, `invoice.change_price`, `product.view_cost`, `retailer.credit_limit`. Use `invoice.create` (not `order.create`) for the New order screen and the nav item.

## Domain API (`App\Domain\Invoices`)

```
InvoiceData { int $retailerId; string $date (Y-m-d); array $items; ?string $discountType ('amount'|'percent'); string $discountValue='0'; string $paidAmount='0'; ?int $accountId; ?string $note; ?string $token; bool $confirmedOverLimit=false }
  item = [product_unit_id:int, quantity:string, unit_price:string, discount_amount:string='0']

InvoiceService
  preview(InvoiceData $d, User $by): InvoicePreview     // pure calculation, writes nothing, never consumes a number
  create(InvoiceData $d, User $by): Invoice             // one DB::transaction; same token => returns the existing invoice
  void(Invoice $i, string $reason, User $by): Invoice
  search(array $filters, int $perPage = 25): LengthAwarePaginator   // q (invoice no), retailer_id, from, to, status (active|void), over_limit (bool)
  find(int $id, User $by): Invoice                      // with items, retailer; cost fields stripped unless $by can product.view_cost
  findByNo(string $no, User $by): Invoice

InvoicePreview { string $subtotal, $discountTotal, $vatTotal, $total, $paid, $dueBefore, $creditLimit, $dueAfter; bool $overLimit; array $rows (per input row: line_total, base_qty, available (non-expired base stock of the product), short:bool, price_changed:bool); array $shortProducts (name, available); ?array $belowCost (list of product names) -- null unless $by can product.view_cost }

NeedsConfirmation extends RuntimeException { InvoicePreview $preview }   // thrown by create() when over_limit and !confirmedOverLimit; message = invoices.warnings.over_limit
InvoiceRuleException(key, params=[]) extends RuntimeException           // message = lang key
InvoiceService validation uses ValidationException with field keys: retailer_id, items, items.N.product_unit_id, items.N.quantity, items.N.unit_price, items.N.discount_amount, discount_value, paid_amount, account_id, date

NumberAllocator::next(string $name, string $fiscalYear = ''): int     // writing: DB::transactionLevel() === 0 => LogicException

PaymentRecorder (interface; spec 013 implements)
  isAvailable(): bool
  forInvoice(Invoice $i, string $amount, ?int $accountId, User $by): void
  reverseForInvoice(Invoice $i, string $reason, User $by): void
NoPaymentRecorder (default binding): isAvailable() false; others no-op. While unavailable create() rejects paid_amount > 0 with `invoices.errors.payment_unavailable` (so no money data is half-written) and the UI hides "paid now".
InvoiceReturnCheck { hasActiveCreditNote(Invoice): bool }  default NoInvoiceReturnCheck => false     // spec 014/017 rebinds
InvoiceDeliveryCheck { blocker(Invoice): ?string }  returns null | 'cancel_first' | 'delivered'; default NoInvoiceDeliveryCheck => null   // spec 019 rebinds
```

Rules:
- retailer active else `retailer_id`; at least one item else `items`; quantity > 0 (<= 3 decimals); unit_price >= 0 (<= 2 decimals); units belong to active products; `paid_amount` between 0 and total.
- list_price = `ProductUnit.wholesale_price`; `unit_price != list_price` => `price_source = manual`, requires `invoice.change_price` (else ValidationException `items.N.unit_price` with `invoices.errors.price_forbidden`) and audits `AuditAction::INVOICE_PRICE_CHANGED` per such item (item id, list price, new price) in the same transaction. Snapshot `mrp`; VAT fields 0.
- Totals: `subtotal = Σ quantity*unit_price`; `line_total = quantity*unit_price - discount_amount` (line discount <= quantity*unit_price); invoice discount applied after line discounts on `Σ line_total` (`percent` => base*value/100 rounded to 2 decimals; both <= base); `discount_total = Σ line discounts + invoice discount`; `total = subtotal - discount_total`. The invoice discount is not spread over lines.
- Stock: sum base qty per product across rows, compare with `StockWriter::availableForSale(Product)` (see below). Short => `InsufficientStock`-style `InvoiceRuleException('invoices.errors.stock_short', ['products' => 'Name (available N), ...'])`; nothing saved, number not consumed. Then per row `StockWriter::issue(..., excludeExpired: true)`; one `invoice_items` row per lot touched (`stock_lot_id`, `quantity`, `base_qty = quantity_for_that_lot` converted back to the sale unit when divisible, else keep `quantity = base_qty / qty_in_base` to 3 decimals), `cost_at_sale = products.avg_cost` per base unit (read inside the transaction, the same value for every lot of the row).
- Retailer snapshot: `due_before = RetailerBalance::for([id])[id]['due']`, `credit_limit_snapshot`; `over_limit = (due_before + total - paid) > credit_limit`; never blocks (needs `confirmedOverLimit`).
- `paid_amount > 0` => `PaymentRecorder::forInvoice` exactly once (account default = default Cash account).
- Below-cost: base unit price (`unit_price / qty_in_base`) < `avg_cost` => product listed in `belowCost` only when `$by` can `product.view_cost`; warning only, never blocks.
- `void`: needs `invoice.void` and reason (<=255); refused: already void (`invoices.errors.already_void`), `InvoiceReturnCheck` true (`invoices.errors.has_credit_note`), `InvoiceDeliveryCheck` 'cancel_first' (`invoices.errors.cancel_delivery_first`) or 'delivered' (`invoices.errors.delivered_use_credit_note`). Restocks each row into its ORIGINAL lot through `StockWriter::restore(StockLot, baseQty, 'sale_void', Invoice)`, calls `PaymentRecorder::reverseForInvoice` when `paid_amount > 0`, sets status/void_reason/voided_by/voided_at, audits `AuditAction::INVOICE_VOIDED`. The number stays used.
- No edit/delete method, action or route for invoices.

### Stock writer additions (backend edits `App\Domain\Stock\StockWriter`; spec 010/011 interface and defaults unchanged)
```
issue(..., bool $excludeExpired = false)      // new last parameter; true skips lots with expiry_date < today (an expiry day itself is still sellable)
availableForSale(Product $p): string          // non-expired lots with qty > 0, 3 decimals; read-only, works outside a transaction
restore(StockLot $lot, string $baseQty, string $type, ?Model $refDoc, ?string $note = null): void   // adds to that lot, writes one positive movement; transaction required
```

Balance source: `InvoiceSource implements App\Domain\Retailers\BalanceSource` registered in the retailer registry: `totals` debit = active invoice totals; `hasActivity` any invoice; `entries` one debit row per invoice (`Invoice INV-…`, amount total, `sourceType` 'invoice', void flagged `isVoid`); optional `kind()` returns `invoiced`. `ProductUsage` also returns true when an `invoice_items` row exists for the product's units.

## Routes (`routes/web.php`, auth group; fixed paths before `{id}`)

| Name | Method + path | Livewire class | Gate |
|---|---|---|---|
| invoices.index | GET /invoices | `Invoices\Index` | `invoice.view` |
| orders.create | GET /orders/create (`?retailer=ID` preselects) | `Invoices\Form` | `invoice.create` |
| invoices.show | GET /invoices/{invoice} (invoice number or id) | `Invoices\Show` | `invoice.view` |

Livewire actions re-check permissions. Nav: `order` item url `/orders/create` with permission `invoice.create`; new item `invoice` (`/invoices`, group `main`, permission `invoice.view`, label `nav.invoice`). The retailer detail "New order" button already uses `orders.create`.

## UI (F1, F2, F4)

- **F2 form**: retailer picker (`RetailerService::picker`), then three cards due / credit limit / available credit (red + warning text when the preview says over limit); item grid (`ProductLookup::search`, unit select, quantity, price editable only with `invoice.change_price` and a "changed" mark when != list price, line discount, line total, stock badge per row red when short with available quantity); invoice discount (amount or percent); summary: subtotal, discount, total, "paid now" + account only when `PaymentRecorder::isAvailable()`, due after; `Enter` adds a row, `F2`/Ctrl+S saves, `Esc` leaves with an unsaved-changes prompt; hidden idempotency token; save disabled while saving or any row is short; over-limit confirmation dialog built from `NeedsConfirmation` (the user confirms, then save again with `confirmedOverLimit`); below-cost warning only when the preview returns `belowCost`. No cost value anywhere in HTML or Livewire public state without `product.view_cost`.
- **F1 list**: number, retailer, date, total, paid, due, status badge (icon + text), over-limit flag (icon + text); filters retailer/date/status/over limit; search by number.
- **F4 detail**: header, items (lot, qty, price, discount, line total), totals, payment line, due before/after, over-limit note, void banner (reason, user, time), Void dialog (reason, `invoice.void`); cost/profit columns only with `product.view_cost`; print/return/delivery buttons only when those routes exist (`Route::has`).
- bn default, en parity in `lang/{bn,en}/invoices.php` (groups `title`, `fields`, `actions`, `status`, `warnings`, `errors`, `empty`, `toast`) including every key the backend throws: `stock_short` (`:products`), `already_void`, `has_credit_note`, `cancel_delivery_first`, `delivered_use_credit_note`, `price_forbidden`, `payment_unavailable`, `reason_required`, `retailer_inactive`, `no_items`, `quantity_positive`, `price_invalid`, `discount_invalid`, `paid_invalid`, `paid_exceeds_total`, `date_invalid`, `account_inactive`, `product_inactive`, `warnings.over_limit`. Money `৳`, right aligned, tabular figures. Every UI file carries `contract: 012-order-and-invoice v1`.

## Acceptance split

Backend proves spec items 1–15 and 17 (concurrency item 5 as lock position and gapless sequence, SQLite cannot run parallel requests); UI proves 16 and the screens.

## Changelog

- v1: initial
