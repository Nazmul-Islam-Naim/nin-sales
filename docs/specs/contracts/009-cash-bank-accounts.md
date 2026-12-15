version: 2

# Contract 009: Cash and bank accounts

Spec: docs/specs/specs/009-cash-bank-accounts.md। এক Laravel project, Livewire; আলাদা API নেই। Spec 007/008-এর কাঠামো অনুসরণ করুন (`app/Domain/Retailers|Suppliers/*`, `app/Livewire/Retailers|Suppliers/*`, `tests/Feature/RetailersTest.php`)। কোড নকল না করে যা ভাগ করা যায় তা পুনর্ব্যবহার করুন (`counters` table, `AuditService`, `AuditAction`)।
Data: docs/specs/data-dictionary.md §১০ (Account, AccountTransfer)। Expense/Payment/Income/Salary table এই build-এ নেই।

## Ownership
| Layer | ফাইল |
|---|---|
| backend | migration (`accounts`, `account_transfers`, Cash account seed), `app/Models/{Account,AccountTransfer}.php`, `app/Domain/Accounts/*`, `routes/web.php`, `app/Support/AuditAction.php`, `AppServiceProvider` (morph map `account`, `account_transfer`; `AccountBalanceSourceRegistry` singleton), `database/seeders/*` (শুধু দরকার হলে), `tests/` |
| frontend | `app/Livewire/Accounts/*`, `resources/views/accounts/*`, `resources/views/livewire/accounts/*`, `lang/{bn,en}/accounts.php`, `lang/*/audit.php` (নতুন action-এর নাম), `lang/*/validation.php` (attribute), `lang/*/nav.php`, `config/navigation.php` |

Livewire component-এর class ও blade উভয়ই frontend-এর; তারা শুধু backend service-এর public API ডাকে। Permission key `account.view`, `account.manage`, `account.transfer` seeder-এ আছে; নতুন key লাগবে না।

## Naming (গুলিয়ে ফেলবেন না)
বিদ্যমান nav key `account` ও route `/account` মানে "আমার অ্যাকাউন্ট" (ব্যবহারকারীর নিজের প্রোফাইল, `AccountController`)। এই spec-এর টাকার অ্যাকাউন্ট: nav key **`accounts`**, URL prefix **`/accounts`**, route নাম `accounts.*` ও `transfers.*`, lang `accounts.php`, Livewire namespace `Accounts`। নতুন nav item: group `accounts`, permission `account.view`, icon বিদ্যমান icon থেকে, label `nav.accounts` ("টাকার অ্যাকাউন্ট" / "Cash & bank")। বিদ্যমান `account` nav item ও `AccountController` বদলাবেন না।

## Data
- `accounts`: id, name(80) **unique** (soft-deleted সহ service-এ যাচাই), type enum(`cash`,`bank`), bank_name null(100), account_no null(40), opening_balance decimal(14,2) default 0, opening_date null date, is_default bool default false, is_active bool default true, deleted_at, timestamps। Index: `type`, `is_active`।
- `account_transfers`: id, transfer_no(30) unique, from_account_id FK accounts, to_account_id FK accounts, amount decimal(14,2), transfer_date date, status enum(`active`,`void`) default active, void_reason null(255), voided_by null FK users, voided_at null, note null(255), created_by FK users, timestamps; DB check `from_account_id <> to_account_id` (SQLite-এ সম্ভব না হলে service-এ যাচাই ও মন্তব্য রাখুন)। Index: `transfer_date`, `status`, উভয় account id।
- **Migration-ই Cash account seed করে** (acceptance 1: "The migration seeds exactly one Cash account"): name `Cash`, type `cash`, is_default true, is_active true, opening_balance 0। যাতে test database-এও থাকে। Seeder আলাদা করে duplicate বানাবে না (idempotent)।
- `transfer_no`: `TRF-` + ৬ অঙ্ক; `counters` table, name `transfer`, transaction + `lockForUpdate`।
- Money: `decimal(14,2)`; arithmetic string/`bcmath`, কখনো float নয়।
- Morph map: `account`, `account_transfer`।
- AuditAction: বিদ্যমান `ACCOUNT_UPDATED='account.updated'`, `TRANSFER_CREATED='transfer.created'`, `TRANSFER_VOIDED='transfer.voided'` ব্যবহার করুন (duplicate const নয়)। যোগ: `ACCOUNT_CREATED='account.created'`, `ACCOUNT_DEACTIVATED='account.deactivated'`, `ACCOUNT_REACTIVATED='account.reactivated'`, `ACCOUNT_DELETED='account.deleted'`।

## Backend API (PHP) — namespace `App\Domain\Accounts`
```php
final class CashEntry { // readonly value object; spec 023 পরে ব্যবহার করবে
  public function __construct(
    public int $accountId, public Carbon $date, public Carbon $createdAt, public string $description,
    public string $in, public string $out,           // ধনাত্মক string; একটা শূন্য
    public string $sourceType, public int|string|null $sourceId, public bool $isVoid = false,
  ) {}
}
interface AccountBalanceSource {
  /** @param int[] $ids @return array<int, array{in:string, out:string}> অনুপস্থিত id = শূন্য; void সারি বাদ; প্রতি source-এ ১টি grouped query */
  public function totals(array $ids, ?Carbon $until = null): array; // $until পর্যন্ত (সেদিন সহ) transfer_date/তারিখ
  public function hasActivity(int $accountId): bool;
  /** @param int[] $ids @return iterable<CashEntry> */
  public function entries(array $ids, Carbon $from, Carbon $to): iterable;
}
class TransferSource implements AccountBalanceSource {} // active transfer: to_account → in, from_account → out; entries() বর্ণনা lang key `accounts.transfer_entry_in|out`
class AccountBalanceSourceRegistry { public function register(AccountBalanceSource $s): void; /** @return AccountBalanceSource[] */ public function all(): array; } // singleton; TransferSource AppServiceProvider-এ register
class AccountBalance {
  /** @param int[] $accountIds @return array<int, array{opening:string, in:string, out:string, balance:string}> */
  public function for(array $accountIds, ?Carbon $until = null): array; // balance = opening + Σin − Σout; ঋণাত্মক চলে
}
class AccountService {
  public function create(array $data, User $by): Account;                 // শুধু type=bank; name unique
  public function update(Account $a, array $data, ?string $openingReason, User $by): Account; // opening_balance/opening_date বদলে activity থাকলে reason বাধ্যতামূলক
  public function setActive(Account $a, bool $active, User $by): void;     // Cash/default account নিষ্ক্রিয় করা যাবে না → AccountRuleException; balance ≠ 0 হলে চলে কিন্তু UI সতর্কতা দেখায়
  public function delete(Account $a, User $by): void;                      // Cash বা is_default → exception; কোনো source-এ hasActivity → exception; নইলে soft delete
  public function find(int $id): Account;
  public function list(array $filters = []): Collection;                   // প্রতি item-এ ->balance (AccountBalance::for একবার), filters: active (null/true/false), type
  public function picker(?string $type = null): Collection;                // শুধু active, মোছা বাদ
  public function history(Account $a, Carbon $from, Carbon $to): array;    // ['opening'=>string,'rows'=>[{entry: CashEntry, running: string}],'closing'=>string]; সব registered source-এর entries() একসাথে তারিখ-ক্রমে; closing == for()['balance'] একই তারিখে
}
class TransferService {
  public function create(array $data, User $by): array;     // ['transfer'=>AccountTransfer, 'warning'=>?string] — from ঋণাত্মক হলে warning (lang key) ও তবু সংরক্ষণ; $data: from_account_id, to_account_id, amount, transfer_date, note?
  public function void(AccountTransfer $t, string $reason, User $by): AccountTransfer; // reason বাধ্যতামূলক; আগে void হলে AccountRuleException; কোনো update/delete method থাকবে না
  public function preview(int $fromId, int $toId, string $amount): array; // ['from'=>['balance','after'], 'to'=>['balance','after'], 'would_go_negative'=>bool] — form-এর "balance after" এর জন্য
  public function search(array $filters, int $perPage = 50): LengthAwarePaginator; // filters: account_id (from বা to), date_from, date_to, status
  public function find(int $id): AccountTransfer;
}
class AccountRuleException extends \RuntimeException {}    // বার্তা lang key
```
- `$data` (account): name, type, bank_name?, account_no?, opening_balance, opening_date?, is_active।
- Transfer validation: from ≠ to; amount > 0 (২ দশমিক); দুটো account-ই active ও মোছা নয়; transfer_date বাধ্যতামূলক। ব্যর্থ হলে `ValidationException` (field key: `from_account_id`, `to_account_id`, `amount`, `transfer_date`)।
- Opening balance/date বদলে activity থাকলে (`hasActivity` যেকোনো source-এ) reason না থাকলে `ValidationException` key `opening_reason` (`accounts.errors.reason_required`)।
- `account.updated` audit-এ old/new মান ও reason; `transfer.created` / `transfer.voided` একই transaction-এ; audit ব্যর্থ হলে পুরো change rollback (test দিয়ে প্রমাণ করুন, forced failure)।
- প্রতিটা write-এ permission: `AccountService` write → `account.manage`, `TransferService` write → `account.transfer`; না থাকলে `AuthorizationException`; Livewire-এও প্রতিটা action-এ আবার যাচাই।
- Cash account: মোছা, নিষ্ক্রিয় বা `is_default` ফ্ল্যাগ খোলা যাবে না, `type` বদলানো যাবে না; নাম বদল ও opening balance বদল চলে। Exactly one default ও exactly one cash নিশ্চিত রাখুন।
- Transfer warning lang key (`TransferService::create` ফেরত `['warning']`): `accounts.warnings.negative_balance`। `accounts.transfer_entry_in|out`-এর প্যারামিটার `:account` (অপর account-এর নাম) ও `:no` (transfer নম্বর)। Void-এর কারণ ক্ষেত্রের validation key `reason`।
- Error lang key: `accounts.errors.name_taken` (`:name`), `reason_required`, `cash_protected`, `has_activity`, `already_void`, `inactive_account`।
- Void হওয়া transfer-এর কোনো edit/delete route বা Livewire method থাকবে না (test route list ও component method স্ক্যান করবে)।

## Routes (auth)
| Method | Path | Name | Permission | Component |
|---|---|---|---|---|
| GET | /accounts | accounts.index | account.view | `Accounts\Index` (L1) |
| GET | /accounts/create | accounts.create | account.manage | `Accounts\Form` (L2) |
| GET | /accounts/transfers | transfers.index | account.transfer | `Accounts\Transfers` (L4, তালিকা + নতুন transfer form + void dialog) |
| GET | /accounts/{account}/edit | accounts.edit | account.manage | `Accounts\Form` |
| GET | /accounts/{account} | accounts.show | account.view | `Accounts\Show` (account history) |
`/accounts/create` ও `/accounts/transfers` `{account}`-এর **আগে**; `whereNumber('account')`। অনুমোদন না থাকলে 403; অজানা id 404; guest → /login। Transfer তৈরি ও void Livewire action, আলাদা HTTP route নয়।

## Frontend
- L1 list: নাম, type badge (cash/bank), bank + account no, balance (ঋণাত্মক হলে সতর্কতা icon + লেখা "ঋণাত্মক/Negative"), status; নিচে active account-এর মোট balance সারি; "Add account" ও "Transfers" লিংক (permission অনুযায়ী); সারি লিংক → history।
- Show (history): header (নাম, type, bank, balance), তারিখ filter (ডিফল্ট শেষ ৯০ দিন), opening/সারি (তারিখ, বিবরণ, জমা, খরচ, running)/closing টেবিল।
- L2 form: name, type (নতুনে শুধু bank; Cash edit-এ type লক), bank name, account no, opening balance + date (activity থাকলে বদলাতে reason field আসে), active (Cash-এর জন্য নিষ্ক্রিয়; balance ≠ 0 হলে নিষ্ক্রিয় করার সময় সতর্কতা), `Ctrl+S`, inline validation, delete বোতাম (rule violation inline)।
- L4: ফিল্টার (account, তারিখ range, status), টেবিল (নম্বর, তারিখ, from, to, amount, status badge সহ লেখা, user, void হলে কারণ), নতুন transfer form (from, to, amount, date, note) — সংরক্ষণের আগে দুই account-এর বর্তমান balance ও "balance after" (ঋণাত্মক হলে হলুদ সতর্কতা chip role="status", icon + লেখা), void বোতাম → reason dialog; void হওয়া সারিতে কোনো action বোতাম নেই।
- Money `৳`, ডান-সারিবদ্ধ, tabular figures; অঙ্ক user পছন্দ অনুযায়ী। Livewire public property-তে পুরো model নয়, id ও scalar। Negative/inactive/void অবস্থা icon + লেখা, শুধু রঙ নয়।
- Lang: `lang/{bn,en}/accounts.php` parity; audit নাম (`account.created|updated|deactivated|reactivated|deleted`, `transfer.created|voided`; entity `account`, `account_transfer`)।

## Error format
Validation: Livewire inline (বাংলা)। Rule exception: inline বা toast। 403/404 view।

## Changelog
- v1: initial
- v2: `accounts.warnings.negative_balance` key ও `transfer_entry_*` প্যারামিটার নির্দিষ্ট করা (non-breaking, শুধু lang key)
