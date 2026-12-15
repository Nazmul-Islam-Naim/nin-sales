version: 1

# Contract 011 — Stock

Spec: `docs/specs/specs/011-stock.md`. No HTTP API: Laravel + Livewire in one app. This contract fixes the Domain API, routes, ownership and lang so backend and UI can be built in parallel.

## Ownership

| Layer | Owns |
|---|---|
| backend | `database/migrations/*`, `app/Models/{StockLot,StockMovement,StockCount,Damage}.php`, `app/Domain/Stock/*`, `app/Console/Commands/StockVerify.php`, `app/Providers/AppServiceProvider.php`, `routes/web.php`, `app/Domain/Purchases/PurchaseProductUsage.php` (extend), `tests/Feature/StockTest.php` |
| UI | `app/Livewire/Stock/*`, `resources/views/livewire/stock/*`, `resources/views/stock/*`, `lang/{bn,en}/stock.php`, `lang/{bn,en}/nav.php` + `config/navigation.php` (nav only), `app/Livewire/Products/{Index,Show}.php` + `resources/views/livewire/products/{index,show}.blade.php` + `lang/{bn,en}/products.php` (stock column and sections only). `tests/Feature/StockUiTest.php` is written later by test-writer. |

UI never edits routes: backend adds the routes below pointing at the Livewire classes (UI creates them with exactly these names). Backend must not run `php artisan migrate` on the dev DB.

## Data

Tables exactly as `docs/specs/data-dictionary.md` group 4 (`stock_lots`, `stock_movements`, `stock_counts`, `damages`). Indexes: `stock_lots(product_id, expiry_date)`, `stock_movements(product_id, created_at)`, `stock_movements(ref_type, ref_id)`, `stock_counts(product_id, count_date)`. Unique `stock_lots(product_id, expiry_date, purchase_item_id)`. `stock_movements.type` enum includes `purchase_void`. `StockMovement` uses `App\Models\Concerns\InsertOnly` (no update, no delete, no `updated_at`). Lots never deleted. Quantities `decimal(14,3)`, cost `decimal(14,4)`.

Movement `ref_type`/`ref_id`: purchase item -> (`purchase`, purchase_id); count row -> (`stock_count`, id); damage -> (`damage`, id). `created_by` = `auth()->id()` (the writer throws `LogicException` when nobody is authenticated).

## Domain API (`App\Domain\Stock`)

```
StockWriter implements App\Domain\Purchases\StockMovementWriter     // the spec 010 interface is NOT changed
  increase(ProductUnit $unit, string $baseQty, ?string $expiryDate, Model $source): void
      // $source = PurchaseItem: finds/creates lot (product, expiry, purchase_item_id), adds qty, lot.unit_cost = item.base_unit_cost, one positive `purchase` movement
  decrease(ProductUnit $unit, string $baseQty, Model $source): void
      // $source = PurchaseItem => type `purchase_void`: take first from lots with that purchase_item_id, then FEFO; one negative movement per lot touched; throws InsufficientStock when short
  currentStock(Product $product): string       // sum of lot quantities, 3 decimals
  // richer internal API for count, damage and later specs (sales, returns):
  receive(Product $p, string $baseQty, ?string $expiry, string $type, ?Model $refDoc, ?string $unitCost, ?string $note = null, ?int $purchaseItemId = null): StockLot
  issue(Product $p, string $baseQty, string $type, ?Model $refDoc, ?string $note = null, bool $allowNegative = false, ?StockLot $lot = null): array  // returns touched [StockLot, qty]; FEFO = earliest expiry first, null expiry last (oldest id first); $lot given => take from that lot only
  lotsFor(Product $p): Collection<StockLot>    // FEFO order
  // writing methods (increase, decrease, receive, issue): DB::transactionLevel() === 0 => LogicException (same rule as AuditService). currentStock and lotsFor are read-only and work anywhere.

InsufficientStock extends RuntimeException { Product $product; string $short }   // message = lang key stock.errors.insufficient (:product, :short)
```

`allowNegative = true`: the remainder goes to a lot with a negative quantity and the movement note records `allowed negative`. Default writer binding in `AppServiceProvider`: `StockMovementWriter::class => StockWriter::class` (replaces `NoStockMovementWriter`; keep that class file). `ProductUsage` (the existing `PurchaseProductUsage`) also returns true when any `stock_movements` row exists for the product.

```
StockQuery
  totals(array $productIds): array<int, array{qty:string, lots:int, nearest_expiry:?string}>   // ONE grouped query, constant query count
  status(Product $p, string $qty): 'ok'|'low'|'out'          // out: qty<=0; low: min_stock>0 and qty<=min_stock
  lowStock(): Collection<Product>; expiringSoon(?int $days = null): Collection<StockLot>  // days default SettingService 'expiry_warning_days'; only lots with qty>0
  expired(): Collection<StockLot>; stockValue(User $by): ?string  // null unless $by can product.view_cost
  breakdown(Product $p, string $baseQty): array<int, array{unit_name:string, qty:string}>   // greedy from the largest unit: 53 pieces with a 12-pack => [{Carton,4},{Piece,5}]
  search(array $filters, int $perPage = 25): LengthAwarePaginator   // q (name/SKU/barcode), category_id, status (low|out|expiring|expired), active products only; each row has ->stock_qty, ->nearest_expiry, ->lot_count

StockMovementQuery::search(array $filters, int $perPage = 50): LengthAwarePaginator   // product_id, type, ref_type, from, to; newest first; read-only

StockCountService  (all in one DB::transaction)
  startSession(string $date): string                       // returns the date key; rows are grouped by count_date
  addRow(int $productId, string $countedQty, ?string $reason, string $date, User $by): StockCount    // stores system_qty now, difference = counted - system
  adjust(StockCount $row, User $by): StockCount            // needs stock.adjust; once only (`stock.errors.already_adjusted`); one `adjustment` movement via the writer (increase: earliest-expiry open lot, else a no-expiry lot; decrease: FEFO); sets adjusted; audit `stock.adjusted` {before, after, reason}
  adjustAll(string $date, User $by): int                   // rows with difference != 0 and not adjusted; returns how many
  rows(string $date): Collection<StockCount>

DamageService::create(int $productId, ?int $lotId, string $qty, string $reason /*broken|expired|lost|other*/, ?string $note, string $date, User $by): Damage   // needs damage.create; lot given => from that lot, else FEFO; unit_cost from the lot; `damage` movement; audit; insufficient => InsufficientStock
DamageService::search(array $filters, int $perPage = 25): LengthAwarePaginator
```

Artisan `stock:verify`: per product, compares `sum(stock_lots.quantity)` with `sum(stock_movements.quantity)`; prints differences and exits non-zero when any; never writes.

Errors: services throw `StockRuleException(key, params)` (message = lang key) for rule failures and `ValidationException` (field keys: `product_id`, `counted_qty`, `quantity`, `reason`, `lot_id`) for input; UI shows `__($e->getMessage(), $e->params)`.

## Routes (`routes/web.php`, auth group; fixed paths before `{id}`)

| Name | Method + path | Livewire class | Gate |
|---|---|---|---|
| stock.index | GET /stock | `Stock\Index` | `stock.view` |
| stock.movements | GET /stock/movements | `Stock\Movements` | `stock.view` |
| stock.counts | GET /stock/counts | `Stock\Counts` | `stock.adjust` |
| stock.damages | GET /stock/damages | `Stock\Damages` | `damage.create` |

Livewire actions re-check permissions. Nav: new item `stock` (`/stock`, icon `box`, group `business`, permission `stock.view`, label `nav.stock`); movements, counts and damages are tabs inside the stock pages (counts and damages tabs only when the user has the permission).

## UI (D5–D8 and product pages)

- **D5 Stock list**: product, category, total in base unit plus `breakdown()` text, min stock, status chip (icon + text), nearest expiry, lot count; filters low/out/expiring/expired/category; search; row opens `products.show`; header stock value only when `stockValue()` is not null.
- **D6 Counts**: session by date; product search, counted qty, reason; rows with system qty and signed difference (colour + sign + text); "Adjust" per row and "Adjust all differences" with a confirmation listing the effects; adjusted rows show a badge and have no button.
- **D7 Damages**: list plus new-damage form (product, lot picker with expiry and quantity, quantity, reason, note); loss value only with `product.view_cost`.
- **D8 Movements**: filters product/type/source/date; columns time, product, type label, signed quantity, source link, user, note; read-only.
- **Products**: `Index` replaces the stock placeholder with the real total (from `StockQuery::totals`, one call for the page); `Show` gets "stock by lot" (expiry, qty) and "recent movements" (last 10) sections plus the status chip. Cost columns follow the existing `product.view_cost` rule.
- bn default, en parity in `lang/{bn,en}/stock.php` (groups `title`, `fields`, `actions`, `status`, `types`, `reasons`, `warnings`, `errors`, `empty`); `stock.errors.insufficient` (`:product`, `:short`), `stock.errors.already_adjusted`. Money `৳`, qty up to three decimals only when needed, right aligned, tabular figures. Every UI file carries `contract: 011-stock v1`.

## Acceptance split

Backend proves spec items 1–12 and 14 (item 12 with the real writer and `PurchaseService`); UI proves 13 and the screens.

## Changelog

- v1: initial
- v1 (clarification, no version bump, code unchanged): the transaction rule applies only to writing methods; read-only `currentStock` and `lotsFor` are exempt.
