version: 1

# Contract 014 — Retailer return and credit note

Spec: `docs/specs/specs/014-retailer-return-credit-note.md`. No HTTP API: Laravel + Livewire in one app. Backend owns `app/Domain/CreditNotes`, models, migration, routes, tests; UI owns `app/Livewire/CreditNotes`, views, lang, nav. Money is a string (`decimal(14,2)`), quantities `decimal(14,3)`, cost `decimal(14,4)`, bcmath only. The contract is the PHP surface below.

## Data

- `credit_notes` per dictionary group 6 (CreditNote): `id`, `credit_note_no` unique (`CN-000001`), `retailer_id`, `invoice_id`, `note_date`, `subtotal`, `vat_total` (0), `total`, `status` active|void, `reason` ≤255 null, `void_reason`, `voided_by`, `voided_at`, `print_count` 0, `created_by`, `idempotency_token` varchar(64) unique null, timestamps. Indexes `(retailer_id, note_date)`, `(invoice_id)`.
- `credit_note_items`: `credit_note_id`, `invoice_item_id`, `quantity`, `base_qty`, `unit_price`, `vat_amount` 0, `line_total`, `restock` enum(restock,damage) default restock, timestamps. Index `(invoice_item_id)`.
- `damages` already has `credit_note_id` and `voided_at` (spec 011): no change there.
- Models `App\Models\CreditNote`, `CreditNoteItem`, both `InsertOnly` like `Invoice`; the only allowed update on a note is the void columns. Morph alias `credit_note`.
- Numbering: `NumberAllocator::next('credit_note')` inside the transaction, `CN-%06d`. Not the old `counters` table.

## Services (`App\Domain\CreditNotes`)

- `CreditNoteData` (readonly): `invoiceId`, `items` (list of `['invoice_item_id'=>int,'quantity'=>string,'restock'=>'restock'|'damage']`), `reason` ?string, `date` string (Y-m-d, default today), `idempotencyToken` ?string.
- `CreditNoteService`
  - `preview(int $invoiceId, array $items, User $by): array` — lenient, never throws on bad rows (skips them): returns `['lines'=>[['invoice_item_id','credit'=>string,'base_qty'=>string]], 'subtotal','total','due_before','due_after','advance'(bool)]`. Requires `credit_note.create`.
  - `returnable(Invoice $inv, User $by): array` — per invoice item: `['invoice_item_id','sold','returned','remaining']` (quantity in the sold unit, active notes only). Requires `credit_note.create` or `.view`.
  - `create(CreditNoteData $d, User $by): CreditNote` — requires `credit_note.create`. One `DB::transaction`:
    1. Lock the invoice row and its items (`lockForUpdate`). Reject (`ValidationException`, bn keys `credit_notes.errors.*`): invoice void (`invoice_void`), no item with quantity > 0 (`no_items`), a quantity that is not a valid positive 3-dp number (`quantity_invalid`), a quantity above remaining (`exceeds_returnable`, params `item`, `remaining`), invalid or future date (`date_invalid`, `future_date`), a restock/damage value outside the enum, an `invoice_item_id` not on that invoice (`item_invalid`), reason > 255.
    2. Per item: `base_qty = quantity × (invoice_item.base_qty / invoice_item.quantity)` (3 dp, use bcmath; for a full-quantity return base_qty equals the item's base_qty exactly). `unit_price` = invoice item `unit_price`. **Credit rule**: the item's net paid amount `net = item.line_total − (invoice discount share)` where the invoice-level discount share = `invoice invoice-level discount × item.line_total / sum(line_total of all items)` (read how `InvoiceService` stores the invoice discount; sum of all items' `net` must equal the invoice `total` when VAT is off). Partial return credit = `net × quantity / item.quantity`, rounded to 2 dp half-up; **the return that brings the total returned quantity of the item to its full quantity credits `net − sum of earlier active credits for that item`** (remainder rule), so the retailer never gets back more than paid. `line_total` = that credit; `vat_amount` 0.
    3. `credit_note.subtotal = total = sum(line_total)`.
    4. Insert note and items. `restock`: `StockWriter::restore($item->lot, $baseQty, 'return_in', $note)` (original lot; if the item has no lot, `receive` into a new lot with the item's `cost_at_sale`, no expiry). `damage`: `Damage::create` with `damage_date`, `product_id`, `stock_lot_id` = item lot, `quantity` = base_qty, `unit_cost` = `cost_at_sale`, `reason` `other`, `note` `Return from CN-…`, `credit_note_id`, `created_by`; no stock movement.
    5. Idempotency: same token returns the existing note, nothing new. Any failure (stock, damage) rolls everything back and gives the number back.
    6. No audit row on creation.
  - `void(CreditNote $n, string $reason, User $by): CreditNote` — requires `credit_note.void`; reason non-empty ≤255 (`reason_required`, `reason_too_long`); `already_void` via `CreditNoteRuleException`. One transaction: for every `restock` item take the goods back with `StockWriter::issue($product, $baseQty, 'adjustment', $note, 'Void '.$no, false, $lot)` from the original lot (insufficient stock → `CreditNoteRuleException('credit_notes.errors.stock_taken', [...])` and nothing changes); for every `damage` item set the linked `Damage.voided_at = now()`; set the void columns; `AuditService::record(AuditAction::CREDIT_NOTE_VOIDED, ...)` with total, retailer, invoice no and reason in the same transaction (audit failure rolls back).
  - `search(array $filters, User $by, int $perPage = 50)`: filters `q` (credit_note_no), `retailer_id`, `status`, `from`, `to` (inclusive, `whereDate`), newest first; requires `credit_note.view`. `find(int|string $idOrNo, User $by): CreditNote` loads items, retailer, invoice no, creator, voider; item `cost` data (restock/damage cost) only appears when `$by` has `product.view_cost` (never select or serialize `cost_at_sale` otherwise).
  - `CreditNoteRuleException(public string $key, public array $params = [])`.
- `ActiveCreditNoteCheck implements App\Domain\Invoices\InvoiceReturnCheck` (do not change that interface): true when any active note exists for the invoice. Bind it in `AppServiceProvider` instead of `NoInvoiceReturnCheck` (keep that class).
- `CreditNoteSource implements App\Domain\Retailers\BalanceSource`: `kind()` = `credited`; credit = sum of active note totals per retailer; `hasActivity` true if any note row exists; `entries` yields one credit `LedgerEntry` per note, description `Credit note CN-…`, voided flagged. Register in the retailer registry. Dates with `whereDate`.

## Routes (Livewire; fixed paths before `{credit_note}`)

| name | path | middleware |
|---|---|---|
| `credit-notes.index` | `/credit-notes` | `can:credit_note.view` |
| `credit-notes.create` | `/credit-notes/create` | `can:credit_note.create` |
| `credit-notes.show` | `/credit-notes/{credit_note}` (number `CN-…` or id) | `can:credit_note.view` |

`credit-notes.create` accepts `?invoice=<id>` (the invoice detail "return" button already links there). No edit/update/delete route or action. Nav item key `credit_note`, url `/credit-notes`, permission `credit_note.view`, label `nav.credit_note` (bn "ক্রেডিট নোট", en "Credit notes").

## Screens (UI)

- **F5 new**: start with an invoice number box (`INV-…`, uses `InvoiceService::findByNo`) or the `?invoice=` prefill; table of the invoice items showing sold, already returned, remaining, a return quantity input (sold unit) and a restock/damage switch (default restock); reason field; live total, "retailer due after this credit note" and an advance note when it would drop below zero, all from `preview()`; `F2` saves (token, disabled while saving); after save show the number with links to the note and to "new return". Never shows cost.
- **List**: number, date, retailer, invoice, total, status badge (icon + text); filters retailer, date range, status; search by number; empty/loading states.
- **F6 detail**: header, items with restock/damage label, totals, due before and after, void banner when voided; "বাতিল" button (only `credit_note.void`, not when void) with a reason dialog stating the effect (due rises, stock taken back, damage cancelled); the print button hidden (no print route). Cost or loss value shown only with `product.view_cost`.
- All text from `lang/{bn,en}/credit_notes.php` (identical key sets, every error key above present). `UI files carry `contract: 014-retailer-return-credit-note v1`. Money `৳`, tabular, right aligned; 375px without horizontal overflow.

## Errors

Field errors via `ValidationException` (bn). Non-field via `CreditNoteRuleException`. 403 from `can:` middleware and per-method checks.

## Acceptance mapping

Backend tests cover spec items 1–11 and 13 (item 5 with the real `InvoiceService` + `ActiveCreditNoteCheck`; item 6 as lock position and gapless sequence; item 9 by forcing a stock failure, a damage failure and an audit failure; item 11 returning cartons and pieces; add a proportional-discount case including the remainder rule). UI proves 12 and the screens.

## Changelog

- v1: initial
