version: 2

# Contract 017 — Expense

Spec: `docs/specs/specs/017-expense.md`. One Laravel + Livewire app, no HTTP API. This contract fixes the PHP surface, routes, ownership and lang so backend and UI can be built in parallel. UI files carry `contract: 017-expense v1`.

## Ownership

| Layer | Owns |
|---|---|
| backend | `database/*`, `app/Models/*`, `app/Domain/Expenses/*`, `app/Support/AuditAction.php`, `app/Providers/AppServiceProvider.php` (source registration, morph map), `app/Http/Controllers/ExpenseReceiptController.php`, `routes/web.php`, `tests/Feature/ExpensesTest.php` |
| UI | `app/Livewire/Expenses/*`, `resources/views/livewire/expenses/*`, `resources/js/*` (only if needed), `lang/{bn,en}/expenses.php`, `lang/{bn,en}/nav.php`, `config/navigation.php`. UI tests are written later by test-writer. |

## Data

`expense_categories` and `expenses` exactly as `docs/specs/data-dictionary.md` (Accounts group), indexes as spec 017, `voided_at` nullable, plus `expenses.idempotency_token varchar(64) nullable unique`. `recurring_expense_id` and `delivery_id` are plain nullable bigints (their tables do not exist yet); unique `delivery_id`. No `deleted_at` on expenses. Category seeder is idempotent and called from `DatabaseSeeder` (and `DemoSeeder` needs nothing): Shop rent/দোকান ভাড়া, Electricity/বিদ্যুৎ, Vehicle and fuel/গাড়ি ও জ্বালানি, Courier/কুরিয়ার (`is_system`), Tea and snacks/চা-নাস্তা, Repairs/মেরামত. The migration itself also inserts them so a deployed install works after `migrate` alone. Morph map: `expense`, `expense_category`.

## Backend (`App\Domain\Expenses`)

```
readonly class ExpenseData(int $categoryId, int $accountId, string $amount, string $date, ?string $note = null, ?string $token = null)
readonly class ExpenseLink(?int $deliveryId = null, ?int $recurringExpenseId = null)
readonly class ExpenseResult(Expense $expense, bool $lowBalance, bool $oldDate)

ExpenseService
  create(ExpenseData $d, User $by, ?UploadedFile $receipt = null, ?ExpenseLink $link = null): ExpenseResult   // expense.create
  warnings(?int $accountId, string $amount, string $date): array{low_balance:bool, old_date:bool, balance:?string}  // never throws on bad input
  void(Expense $e, string $reason, User $by): Expense                                                          // expense.void
  search(array $filters, int $perPage = 25): LengthAwarePaginator   // category_id, account_id, from, to, status (active|void), with_receipt (bool); with category, account
  find(int|string $idOrNo, User $by): Expense                       // expense.view; loads category, account, creator, voider
ExpenseCategoryService   // writes need expense.manage
  all(): Collection (with expenses_count)      active(): Collection
  create(array{name_en, name_bn?}, User), update(ExpenseCategory, array, User), deactivate(ExpenseCategory, User), reactivate(ExpenseCategory, User), delete(ExpenseCategory, User)
ExpenseQuery
  total(string $from, string $to, ?int $categoryId = null, ?int $accountId = null): string
  byCategory(string $from, string $to): Collection of {category_id:int, name_en:string, name_bn:?string, total:string}
  filteredTotal(array $filters): string   // same filters as search(), active rows only
ExpenseAccountSource implements App\Domain\Accounts\AccountBalanceSource   // registered in AppServiceProvider
```

Rules: `ValidationException` keys `categoryId`, `accountId`, `amount`, `date`, `note`, `receipt`, `name_en`, `name_bn`, `reason` with `expenses.errors.*`. Amount > 0, max 2 dp. Date `Y-m-d`, not in the future. `old_date` uses `SettingService::int('old_date_warning_days')`. Same `token` returns the existing expense. Business-rule refusals throw `ExpenseRuleException(string $key, array $params = [])` with keys: `expenses.errors.already_void`, `system_category`, `category_has_expenses`, `delivery_linked`, `recurring_paid_this_month`.
Receipt: JPG, PNG, WebP, PDF (extension and MIME), ≤2 MB; images re-encoded with GD, longest side ≤1600; random name `receipts/{Y}/{m}/{random}.{ext}` on the private `local` disk. A failed audit or storage leaves no row and no file.
Audit: `expense.created`, `expense.voided` (lang already exists in `lang/*/audit.php`), plus `expense_category.saved` / `expense_category.deleted` — backend adds those audit lang lines too.

## Routes (backend adds)

| name | method + path | middleware | target |
|---|---|---|---|
| `expenses.index` | GET `/expenses` | `can:expense.view` | `App\Livewire\Expenses\Index` |
| `expenses.create` | GET `/expenses/create` | `can:expense.create` | `Expenses\Form` |
| `expenses.categories` | GET `/expenses/categories` | `can:expense.manage` | `Expenses\Categories` |
| `expenses.show` | GET `/expenses/{expense}` (expense_no or id) | `can:expense.view` | `Expenses\Show` |
| `expenses.receipt` | GET `/expenses/{expense}/receipt` (expense_no or id) | `can:expense.view` | `ExpenseReceiptController` — inline, correct content type, `X-Content-Type-Options: nosniff`, 404 without receipt |

Fixed paths before parameterised ones. No edit or delete route for expenses.

## UI

Spec 017 screens L5–L8. Livewire actions re-check permissions; all writes go through the services. `ExpenseRuleException` shown as `__($e->getMessage(), $e->params)`. Form: `WithFileUploads`, image preview, account balance, red notice from `warnings()`, `F2`/Ctrl+S saves, UUID token, save disabled while saving, "add another" after save. Money `৳`, right aligned, tabular figures; digits and dates per user preference; bn default with en parity. Nav `expense` item url `/expenses`.

## Errors

403 from middleware and service checks, 404 unknown expense or missing receipt, validation and rule messages in `expenses.errors.*` (UI writes every key above).

## Changelog

- v1: initial
- v2: listed validation message keys under `expenses.errors.*`: category_inactive, account_inactive, amount_invalid, date_invalid, date_future, receipt_invalid, receipt_store_failed, reason_required, name_taken (`:name`), note_too_long, reason_too_long. `BackupRun` now also zips `storage/app/private/receipts`. Not breaking.
