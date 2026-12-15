version: 1

# Contract 010 — Purchase and supplier payment

Spec: `docs/specs/specs/010-purchase-and-supplier-payment.md`. No HTTP API: Laravel + Livewire in one app. This contract fixes the Domain service API, routes, lang keys and file ownership so backend and UI can be built in parallel.

## Ownership

| Layer | Owns |
|---|---|
| backend | `database/migrations/*`, `app/Models/{Purchase,PurchaseItem,SupplierPayment}.php`, `app/Domain/Purchases/*`, `app/Support/AuditAction.php` (only if a constant is missing), `database/seeders/PermissionSeeder.php`, `app/Providers/AppServiceProvider.php`, `routes/web.php`, `tests/Feature/PurchasesTest.php` |
| UI | `app/Livewire/Purchases/*`, `app/Livewire/SupplierPayments/*`, `resources/views/livewire/purchases/*`, `resources/views/livewire/supplier-payments/*`, `resources/views/purchases/*`, `resources/views/supplier-payments/*`, `lang/{bn,en}/purchases.php`, `lang/{bn,en}/nav.php` + `config/navigation.php` (nav only), `tests/Feature/PurchasesUiTest.php` is written later by test-writer |

UI never edits routes: backend adds the routes below pointing at the Livewire classes (UI creates the classes with exactly these names). Backend must not run `php artisan migrate` on the dev DB (tests use SQLite memory/refresh).

## Data

Tables exactly as `docs/specs/data-dictionary.md` group 5 (`purchases`, `purchase_items`, `supplier_payments`), plus indexes `supplier_id`, `purchase_date`, `status`, `purchase_items.purchase_id`, `supplier_payments.supplier_id`. Add `purchases.idempotency_token varchar(64) nullable unique`. Money `decimal(14,2)`, cost `decimal(14,4)`, qty `decimal(14,3)`. No `deleted_at`. Counters (`counters` table, `lockForUpdate` in the transaction): `purchase` -> `PUR-000001`, `supplier_payment` -> `SPAY-000001`. Morph map: `purchase`, `supplier_payment`. `products.avg_cost` already exists (written only by `PurchaseService`, never mass-assigned).

## Permissions

Existing: `purchase.view`, `purchase.create`, `purchase.void`, `account.view`, `product.view_cost`. Backend adds to `PermissionSeeder` (bn, en labels): `supplier_payment.view` ("সরবরাহকারী পেমেন্ট দেখা"), `supplier_payment.create` ("সরবরাহকারীকে পেমেন্ট"), `supplier_payment.reverse` ("সরবরাহকারী পেমেন্ট ফেরত"). Cost columns shown only with `purchase.create` or `product.view_cost`.

## Domain API (`App\Domain\Purchases`)

All money/qty in and out are numeric strings. Errors throw `PurchaseRuleException` (message = lang key, params array) except validation, which throws `ValidationException` with the `field` keys listed below.

```
StockMovementWriter (interface)
  increase(ProductUnit $unit, string $baseQty, ?string $expiryDate, Model $source): void   // $source = PurchaseItem
  decrease(ProductUnit $unit, string $baseQty, Model $source): void
  currentStock(Product $product): string
NoStockMovementWriter implements it: increase/decrease no-op; currentStock returns '999999999' (never short). Bound in AppServiceProvider (spec 011 rebinds).

AverageCost::next(string $oldStock, string $oldCost, string $baseQty, string $baseCost): string   // scale 4; oldStock<=0 => $baseCost
PurchaseData { int $supplierId; string $date (Y-m-d); ?string $supplierInvoiceNo; ?string $note; array $items; string $paidAmount='0'; ?int $accountId; ?string $token }
  item = [product_unit_id:int, quantity:string, unit_cost:string, expiry_date:?string]

PurchaseService
  record(PurchaseData $d, User $by): Purchase       // one DB::transaction; same token => returns the existing purchase (no duplicate)
  void(Purchase $p, string $reason, User $by): Purchase
  search(array $filters, int $perPage=25): LengthAwarePaginator   // filters: q (number or supplier invoice no), supplier_id, from, to, status
  find(int $id): Purchase   // with items, supplier, payments

SupplierPaymentService
  create(int $supplierId, string $amount, int $accountId, string $date, ?int $purchaseId, ?string $note, User $by): SupplierPayment
  reverse(SupplierPayment $p, string $reason, User $by): SupplierPayment
  search(array $filters, int $perPage=25): LengthAwarePaginator   // supplier_id, account_id, from, to, status
  overpaymentWarning(int $supplierId, string $amount): ?string     // lang key when amount > supplier due
```

Balance sources (registered in `AppServiceProvider`, with `entries()`): `PurchaseSource`, `SupplierPaymentSource` (`SupplierBalanceSource`; purchase = debit, kind `purchased`, description `Purchase PUR-…`; payment = credit, kind `paid`, description `Payment SPAY-…`; void/reversed rows flagged `isVoid`, excluded from `totals`/`hasActivity`... `hasActivity` true when any row exists), `SupplierPaymentAccountSource` (`AccountBalanceSource`; `out` = active payments by `account_id`, `CashEntry` description `Supplier payment SPAY-…`). A `PurchaseProductUsage` (ProductUsage) is bound in `AppServiceProvider` replacing `NoProductUsage`: `hasTransactions` true if any purchase_item for the product's units; `unitUsed` true if the unit has a purchase_item.

Rules (validation field -> lang key under `purchases.*`):
- supplier active else `supplier_id`; at least one item else `items`; `items.N.quantity` > 0; `items.N.unit_cost` >= 0; product and unit active else `items.N.product_unit_id`; `expiry_date` required when `product.track_expiry`, ignored otherwise; `paid_amount` <= total and >= 0 else `paid_amount`; account active when paid > 0 else `account_id` (default Cash account).
- `record`: compute `base_qty`, `base_unit_cost`, `line_total`, `subtotal`, `vat_total`=0, `total`; insert; per item `StockMovementWriter::increase` then `AverageCost::next` with `currentStock` read BEFORE increase; update `products.avg_cost`; if changed audit `AuditAction::PRODUCT_COST_CHANGED` (old/new avg_cost). `paid_amount > 0` creates exactly one linked `SupplierPayment` (`purchase_id` set). Any failure rolls back everything.
- `void`: needs reason (<=255); refused when already void (`purchases.errors.already_void`), when an active supplier return exists (hook: if class `App\Domain\Returns\SupplierReturnSource` is absent skip the check; expose `PurchaseService::$activeReturnCheck` closure or a bound `PurchaseReturnCheck` interface, default false), or stock short (`purchases.errors.stock_short` with `:products`); then decrease stock, recompute `avg_cost` of each affected product from remaining active purchase items in date order, audit `PRODUCT_COST_CHANGED` per change, reverse the linked payment, set status/void fields, audit `PURCHASE_VOIDED`.
- `SupplierPaymentService::create`: supplier and account active, amount > 0, `purchase_id` (if any) belongs to the supplier; overpayment allowed (warning only). `reverse`: reason required, already-reversed refused, audit `PAYMENT_REVERSED`.
- No edit/delete method or route for purchases or payments.

## Routes (`routes/web.php`, auth group; fixed paths before `{id}`)

| Name | Method + path | Livewire class | Gate |
|---|---|---|---|
| purchases.index | GET /purchases | `Purchases\Index` | `purchase.view` |
| purchases.create | GET /purchases/create | `Purchases\Form` | `purchase.create` |
| purchases.show | GET /purchases/{purchase} (number) | `Purchases\Show` | `purchase.view` |
| supplier-payments.index | GET /supplier-payments | `SupplierPayments\Index` | `supplier_payment.view` |
| supplier-payments.create | GET /supplier-payments/create | `SupplierPayments\Form` | `supplier_payment.create` |

Livewire actions re-check permissions. Nav: `purchase` item url `/purchases` (route-based), plus new item `supplier_payment` (`/supplier-payments`, group `business`, permission `supplier_payment.view`, label `nav.supplier_payment`). `supplier-payments.create` also satisfies the spec 008 "Pay supplier" button.

## UI (E4–E8)

- **E4 list**: number, supplier, date, supplier invoice no, total, paid, due, status badge (icon + text); filters supplier/date range/status; search; link to create.
- **E5 form**: header + keyboard item grid (product lookup via `ProductLookup::search`, unit select, qty, unit cost, expiry when `track_expiry`, line total), live totals, "paid now" + account (default Cash), "due after this"; `Enter` adds row, `F2`/Ctrl+S saves; save button disabled while saving; hidden idempotency token field. VAT hidden. Cost fields only with `purchase.create`/`product.view_cost`.
- **E6 detail**: header, items with costs, payment history, Void dialog (reason, `purchase.void`), void banner (reason, user, time), stock-short message.
- **E8 payments**: list with filters + create form (supplier with current due, amount, account with balance, date, optional purchase of that supplier, note); overpayment warning chip; Reverse dialog (reason, `supplier_payment.reverse`).
- bn default, en parity in `lang/{bn,en}/purchases.php` (groups: `title`, `fields`, `actions`, `status`, `warnings`, `errors`, `empty`). Money `৳`, right aligned, tabular figures. Every UI file carries the comment `contract: 010-purchase-and-supplier-payment v1`.

## Acceptance split

Backend proves items 1–11 and 13 of the spec; UI proves 12 and the screens. Ledger/cash-book `entries()` are tested in `PurchasesTest`.

## Changelog

- v1: initial
