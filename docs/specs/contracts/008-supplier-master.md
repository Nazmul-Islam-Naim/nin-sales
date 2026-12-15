version: 1

# Contract 008: Supplier master

Spec: docs/specs/specs/008-supplier-master.md। এক Laravel project, Livewire; আলাদা API নেই। Spec 007 (Retailer master) এর কাঠামো অনুসরণ করুন: `app/Domain/Retailers/*`, `tests/Feature/RetailersTest.php`, `app/Livewire/Retailers/*`। কোড নকল না করে যা ভাগ করা যায় (যেমন `LedgerEntry`, `counters` table) তা পুনর্ব্যবহার করুন; retailer ও supplier-এর balance ক্লাস **আলাদা** থাকবে (দিক গুলিয়ে যাওয়া এড়াতে)।
Data: docs/specs/data-dictionary.md §৫ (Supplier)। Purchase/Payment/Return table এই build-এ নেই।

## Ownership
| Layer | ফাইল |
|---|---|
| backend | migration (`suppliers`), `app/Models/Supplier.php`, `app/Domain/Suppliers/*`, `routes/web.php`, `app/Support/AuditAction.php`, `AppServiceProvider` (morph map `supplier`, `SupplierBalanceSourceRegistry` singleton), `tests/` |
| frontend | `app/Livewire/Suppliers/*`, `resources/views/suppliers/*`, `resources/views/livewire/suppliers/*`, `lang/{bn,en}/suppliers.php`, `lang/*/audit.php` (নতুন action-এর নাম), `lang/*/validation.php` (attribute), `lang/*/nav.php` (`supplier` key না থাকলে), `config/navigation.php` (`supplier` item যোগ, url `/suppliers`, permission `supplier.view`, একই group `business`, icon বিদ্যমান icon থেকে) |

Livewire component-এর class ও blade উভয়ই frontend-এর; তারা শুধু backend service-এর public API ডাকে। Permission key (`supplier.view`, `supplier.update`) seeder-এ আছে; নতুন key লাগবে না।

## Data
- `suppliers`: id, code(20) unique, name(150) **unique** (সঙ্গে সংরক্ষিত স্বাভাবিকীকৃত নাম `name_key` কলাম অথবা service-এ case-insensitive যাচাই, soft-deleted সহ বিবেচনা), contact_person null(100), phone null(20), address null(255), opening_due decimal(14,2) default 0, opening_date null date, is_active bool default true, deleted_at, timestamps। Index: `name`, `is_active`।
- Code: বিদ্যমান `counters` table, name `supplier`, transaction + `lockForUpdate`, `S-` + ৬ অঙ্ক; মোছা supplier-এর code পুনর্ব্যবহার হয় না।
- Money: `decimal(14,2)`; arithmetic string/`bcmath`, কখনো float নয়।
- Morph map: `supplier`।
- AuditAction যোগ: `SUPPLIER_CREATED='supplier.created'`, `SUPPLIER_UPDATED='supplier.updated'`, `SUPPLIER_DEACTIVATED='supplier.deactivated'`, `SUPPLIER_REACTIVATED='supplier.reactivated'`, `SUPPLIER_DELETED='supplier.deleted'`। `opening_due.changed` বিদ্যমান `AuditAction::OPENING_DUE_CHANGED` (duplicate const বানাবেন না)।

## Backend API (PHP) — namespace `App\Domain\Suppliers`
```php
interface SupplierBalanceSource {
  /** @param int[] $ids @return array<int, array{debit:string, credit:string}> debit = যা পাওনা বাড়ায়, credit = কমায়; অনুপস্থিত id = শূন্য */
  public function totals(array $ids): array;                  // প্রতি source-এ ১টি grouped query
  public function hasActivity(int $supplierId): bool;
  /** @return iterable<\App\Domain\Retailers\LedgerEntry> */  // spec 007-এর LedgerEntry পুনর্ব্যবহার
  public function entries(int $supplierId, Carbon $from, Carbon $to): iterable;
  // ঐচ্ছিক: public function kind(): 'purchased'|'paid'|'returned' (spec 007-এর kind() রীতি; না থাকলে debit→purchased, credit→paid)
}
class SupplierOpeningDueSource implements SupplierBalanceSource {} // opening_due ≥ 0 → debit, < 0 → credit (পরম মান); entry তারিখ = opening_date ?? created_at->date; description lang key `suppliers.ledger.opening_due`
class SupplierBalanceSourceRegistry { public function register(SupplierBalanceSource $s): void; /** @return SupplierBalanceSource[] */ public function all(): array; } // singleton; SupplierOpeningDueSource AppServiceProvider-এ register
class SupplierBalance {
  /** @param int[] $supplierIds @return array<int, array{opening_due:string, purchased:string, paid:string, returned:string, due:string}> */
  public function for(array $supplierIds): array;           // due = opening + Σdebit − Σcredit; ধনাত্মক = আমরা supplier-কে দেনা, ঋণাত্মক = advance
  public function ledger(Supplier $s, Carbon $from, Carbon $to, bool $showVoid = false): array; // ['opening'=>string,'rows'=>[{entry,running}],'closing'=>string]; closing == for()['due'] একই তারিখে
}
class SupplierService {
  public function create(array $data, User $by): Supplier;
  public function update(Supplier $s, array $data, ?string $openingDueReason, User $by): Supplier;
  public function setActive(Supplier $s, bool $active, User $by): void;
  public function delete(Supplier $s, User $by): void;        // কোনো source-এ hasActivity হলে SupplierRuleException; নইলে soft delete
  public function similarHint(string $name, ?int $ignoreId = null): ?Supplier; // স্পেস বাদ + case উপেক্ষা করে মিললে (সম্পূর্ণ একই নাম নয়) সতর্কতা
  public function find(int $id): Supplier;
  public function search(array $filters, int $perPage = 50): LengthAwarePaginator; // প্রতি item-এ ->balance (SupplierBalance::for একবার)
  public function picker(string $term, int $limit = 20): Collection; // শুধু active
  public static function normalizePhone(string $raw): string; // 007-এর RetailerService::normalizePhone-এর পুনর্ব্যবহার বা প্রতিনিধিত্ব
}
class SupplierRuleException extends \RuntimeException {}    // বার্তা lang key
```
- `$data`: name, contact_person?, phone?, address?, opening_due, opening_date?, is_active।
- `$filters`: q (নাম/ফোন/code), has_due, active (null/true/false), sort (`due`|`code`|`name`), dir।
- নাম trim; একই নাম (trim + case-insensitive) আগে থাকলে `ValidationException`, বার্তায় বিদ্যমান supplier-এর নাম (`suppliers.errors.name_taken` `:name`)। Similar-name hint: স্পেস বাদ ও case উপেক্ষা করে মিললে কিন্তু সম্পূর্ণ একই না হলে সতর্কতা; সংরক্ষণ চলে।
- Phone ঐচ্ছিক; দিলে normalise (বাংলা অঙ্ক → ইংরেজি, স্পেস/ড্যাশ/`+88` বাদ); unique নয় (spec-এ বলা নেই)।
- `opening_due` বদলালে `$openingDueReason` বাধ্যতামূলক (নইলে `ValidationException` key `opening_due_reason`) ও `opening_due.changed` (old/new/reason) একই transaction-এ। Create-এ opening due থাকলে audit-এর `supplier.created`-এ ধরা পড়ে, আলাদা reason লাগে না।
- সকল write `AuditService::record` সহ এক transaction-এ। `supplier.update` ছাড়া write হলে `AuthorizationException`; Livewire-এও প্রতিটা action-এ আবার যাচাই।
- Inactive ও মোছা supplier `picker`-এ আসে না।
- সকল error বার্তা lang key: `suppliers.errors.name_taken`, `reason_required`, `has_activity`।

## Routes (auth)
| Method | Path | Name | Permission | Component |
|---|---|---|---|---|
| GET | /suppliers | suppliers.index | supplier.view | `Suppliers\Index` (E1) |
| GET | /suppliers/create | suppliers.create | supplier.update | `Suppliers\Form` (E2) |
| GET | /suppliers/{supplier}/edit | suppliers.edit | supplier.update | `Suppliers\Form` |
| GET | /suppliers/{supplier} | suppliers.show | supplier.view | `Suppliers\Show` (E3) |
`/suppliers/create` `{supplier}`-এর **আগে**; `whereNumber('supplier')`। অনুমোদন না থাকলে 403; অজানা id 404; guest → /login।

## Frontend
- E1 list: code, name, contact person, phone, due (ঋণাত্মক হলে "অগ্রিম/advance" লেখা + icon + ভিন্ন রঙ; ধনাত্মক হলে "পাওনা/payable" লেখা), status; search (নাম/ফোন/code); filter (has due, active); sort by due; পৃষ্ঠা ৫০; density; "Add supplier" শুধু `supplier.update`।
- E2 form: name, contact person, phone, address, opening due + date (due বদলালে কারণ field আসে); similar-name হলুদ chip (`role="status"`), নাম একই হলে inline error; inline validation; `Ctrl+S`।
- E3 detail: header (code, নাম, ফোন, status), তিন card (বর্তমান পাওনা/অগ্রিম, মোট কেনা, মোট পরিশোধ), ledger table (opening balance, সারি, running balance, closing; তারিখ filter, ডিফল্ট শেষ ৯০ দিন; void সারি switch-এ ধূসর), deactivate/reactivate/delete বোতাম (rule violation inline), "pay supplier" বোতাম শুধু `Route::has('supplier-payments.create')` হলে। সারির document link শুধু `{sourceType}s.show` route থাকলে।
- Money `৳`, ডান-সারিবদ্ধ, tabular figures; অঙ্ক user পছন্দ অনুযায়ী। Livewire public property-তে পুরো model নয়, id ও scalar।
- Lang: `lang/{bn,en}/suppliers.php` parity; audit নামও। শব্দ "payable/পাওনা" (সরবরাহকারীর কাছে আমাদের দেনা) retailer-এর "due/বাকি" থেকে আলাদা রাখুন।

## Error format
Validation: Livewire inline (বাংলা)। Rule exception: inline বা toast। 403/404 view।

## Changelog
- v1: initial
