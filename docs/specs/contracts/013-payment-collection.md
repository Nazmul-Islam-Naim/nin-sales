version: 1

# Contract 013 — Payment collection

Spec: `docs/specs/specs/013-payment-collection.md`. No HTTP API: Laravel + Livewire in one app. Backend owns `app/Domain/Payments`, models, migration, routes, tests; UI owns `app/Livewire/Payments`, views, lang, nav. Money is a string (`decimal(14,2)`), bcmath only. The contract is the PHP surface below.

## Data (`payments`, dictionary group 6)

`id`, `payment_no` varchar(30) unique (`PAY-000001`), `retailer_id` FK, `invoice_id` FK nullable, `amount` decimal(14,2), `account_id` FK, `paid_on` date, `status` enum active|reversed default active, `reverse_reason` varchar(255) null, `reversed_by` FK users null, `reversed_at` datetime null, `print_count` int default 0, `note` varchar(255) null, `created_by` FK users, `idempotency_token` varchar(64) unique null, timestamps. No `deleted_at`. Indexes `(retailer_id, paid_on)`, `(account_id, paid_on)`, `(status)`. Model `App\Models\Payment`: insert-only except the three reversal columns (use `InsertOnly` the way `Invoice` does; reversal goes through one allowed update path). Casts: `paid_on` date, `amount` string.

Numbering: `NumberAllocator::next('payment')` inside the transaction, format `PAY-%06d`. Do not use the old `counters` table.

## Services (`App\Domain\Payments`)

- `PaymentData` (readonly): `retailerId`, `amount` string, `accountId` ?int (null = Cash account), `paidOn` string (Y-m-d, default today), `note`, `idempotencyToken`, `confirmAdvance` bool (default false).
- `PaymentService`
  - `collect(PaymentData $d, User $by, ?Invoice $invoice = null): Payment` — one transaction. Rejects with `ValidationException` (bn messages, keys under `payments.errors.*`): amount not > 0 or not a valid 2-dp number; future date; inactive or missing account; retailer missing (inactive retailer is accepted). If the amount exceeds the retailer's current due (`RetailerBalance`) and `confirmAdvance` is false, throw `AdvanceNeedsConfirmation` (public `due`, `after`, `amount` strings); with `confirmAdvance` true it saves. Idempotency: same token returns the existing payment, creates nothing. Returns the saved payment; the old-date warning is a UI/preview concern (see `preview`).
  - `preview(int $retailerId, string $amount, ?int $accountId, ?string $paidOn): array` — lenient, never throws: `['due_before','due_after','exceeds_due'(bool),'old_date'(bool),'account_balance_after']`. `old_date` is true when `paidOn` is older than `SettingService` key `old_date_warning_days` days.
  - `reverse(Payment $p, string $reason, User $by): Payment` — needs `payment.reverse`, non-empty reason (≤255), refuses an already reversed payment with `PaymentRuleException('payments.errors.already_reversed')`; sets status/reason/by/at; `AuditService::record(AuditAction::PAYMENT_REVERSED, ...)` with amount, retailer, reason in the same transaction (an audit failure rolls the reversal back).
  - `search(array $filters, User $by, int $perPage = 50)`: filters `q` (payment_no), `retailer_id`, `account_id`, `status`, `from`, `to` (inclusive, use `whereDate`); newest first; requires `payment.view`. `find(int|string $idOrNo, User $by)`.
  - Every public method authorizes with the permission in the spec (`payment.create`, `payment.reverse`, `payment.view`) except `collect` when called with an `$invoice` from the recorder (the invoice already authorized the user).
- `PaymentRuleException` (public `$key`, `$params`) for non-field errors, like the other modules.
- `InvoicePaymentRecorder implements App\Domain\Invoices\PaymentRecorder` (do not change that interface): `isAvailable()` true; `forInvoice` calls `collect(..., $invoice)` with the invoice's retailer, amount, account, invoice date, note `Invoice <no>`, with `confirmAdvance` true (the invoice flow already confirms), token derived from the invoice id; `reverseForInvoice` reverses the active payment with that `invoice_id` if one exists (no-op otherwise), reason as given. Bind it in `AppServiceProvider` instead of `NoPaymentRecorder` (keep that class).

## Balance sources

- `PaymentSource implements App\Domain\Retailers\BalanceSource`: `kind()` = `paid`; credit = sum of active payments per retailer; `hasActivity` true if any payment row exists; `entries` yields one credit `LedgerEntry` per payment, description `Payment PAY-…`, reversed flagged void like the other sources. Register in the retailer registry.
- `PaymentAccountSource implements App\Domain\Accounts\AccountBalanceSource`: in = sum of active payments per account (`totals` honours `$until`); `hasActivity`; `entries` yields `CashEntry` (`'Payment '.$no`, in = amount, out = 0, sourceType `payment`). Register in the account registry. Use `whereDate` for every date compare.
- Both read the same `payments` table, so retailer due and account balance cannot disagree.

## Routes (Livewire, `routes/web.php`; fixed path before `{payment}`)

| name | path | middleware |
|---|---|---|
| `payments.index` | `/payments` | `can:payment.view` |
| `payments.create` | `/payments/create` | `can:payment.create` |

No edit, update or delete route or action. `payments.create` accepts `?retailer=<id>` (the retailer detail button already links there). Add nav item key `payment`, url `/payments`, permission `payment.view`, label `nav.payment` (bn "পেমেন্ট", en "Payments") in `config/navigation.php` and both `lang/*/nav.php`. Do not touch the existing `account` nav item.

## Screens (UI)

- **G1 collection**: retailer picker (name, phone, code; reuse the picker pattern from `Invoices\Form`), card with due/advance, limit, available; fields amount (with a "সব বাকি" button filling the current due when positive), account (default Cash, balance shown), date (default today), note; live line "due after this payment"; warning chips from `preview()` for advance and old date; advance needs the confirm dialog (catch `AdvanceNeedsConfirmation`); `F2` saves; double-click safe (idempotency token + disabled while saving); after save show the number and buttons "নতুন collection" and "রশিদ প্রিন্ট" (print button only if `Route::has('invoices.print')`-style check for a receipt route; no receipt route exists yet, so it is hidden).
- **G2 list**: number, date, retailer, amount, account, source (invoice number link or "collection"), status badge (icon + text), user; filters retailer, account, date range, status; search by number; row action "রিভার্স" for `payment.reverse` with a reason dialog that states the effect (due rises, account falls); empty and loading states.
- All text from `lang/{bn,en}/payments.php` (identical key sets). Every error key the backend throws exists in both. Money `৳`, tabular, right aligned; 375px without horizontal overflow. UI files carry the comment `contract: 013-payment-collection v1`.
- The invoice form already hides "paid now" until `isAvailable()`; once bound, verify it appears and works (do not edit the invoice module unless it is broken; report instead).

## Errors

Field errors via `ValidationException` (bn). Non-field via `PaymentRuleException`. 403 from the `can:` middleware and per-method checks.

## Acceptance mapping

Backend tests cover spec items 1–11, 13 (item 7 with the real recorder and `InvoiceService`; item 9 as lock position and gapless sequence, SQLite cannot run parallel requests; item 6 by scanning routes and the model); UI proves 12 and the screens.

## Changelog

- v1: initial
