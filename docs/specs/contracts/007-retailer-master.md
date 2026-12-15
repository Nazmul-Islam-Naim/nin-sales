version: 1

# Contract 007: Retailer master

Spec: docs/specs/specs/007-retailer-master.md। এক Laravel project, Livewire; আলাদা API নেই। Spec 006-এর কাঠামো (Domain service + Livewire + Blade + lang bn/en parity) অনুসরণ করুন।
Data: docs/specs/data-dictionary.md §২ (Area, Retailer)। `bin` কলাম এই build-এ নেই (spec 024)।

## Ownership
| Layer | ফাইল |
|---|---|
| backend | migrations (`areas`, `retailers`, code counter), `app/Models/{Area,Retailer}.php`, `app/Domain/Retailers/*`, `routes/web.php`, `app/Support/AuditAction.php`, `AppServiceProvider` (morph map, `BalanceSource` registry), `tests/` |
| frontend | `app/Livewire/Retailers/*`, `resources/views/retailers/*`, `resources/views/livewire/retailers/*`, `lang/{bn,en}/retailers.php`, `lang/*/audit.php` (নতুন action-এর নাম), `lang/*/validation.php` (attribute), `lang/*/nav.php`, `config/navigation.php` (`retailer` url → `/retailers`) |

Livewire component-এর class ও blade উভয়ই frontend-এর; তারা শুধু backend service-এর public API ডাকে।

## Data
- `areas`: id, name(100) **unique** (soft-deleted সহ বিবেচনা: service-এ যাচাই), deleted_at, timestamps।
- `retailers`: id, code(20) unique, shop_name(150), owner_name null(100), phone(20) **unique** (normalised), address null(255), area_id null FK areas, credit_limit decimal(14,2) default 0, opening_due decimal(14,2) default 0, opening_date null date, is_active bool default true, deleted_at, timestamps। Index: `shop_name`, `area_id`, `is_active`।
- Code counter: একটা counter row (`counters` table বা বিদ্যমান কিছু থাকলে সেটি; আগে খুঁজে দেখুন), transaction ও `lockForUpdate` সহ, `R-` + ৬ অঙ্ক; মোছা retailer-এর code পুনর্ব্যবহার হয় না।
- Money: সব `decimal(14,2)`; arithmetic string/integer paisa বা `bcmath`, কখনো float নয়।
- Morph map: `retailer`, `area`।
- AuditAction যোগ: `RETAILER_CREATED='retailer.created'`, `RETAILER_UPDATED='retailer.updated'`, `RETAILER_CREDIT_LIMIT_CHANGED='credit_limit.changed'`, `RETAILER_OPENING_DUE_CHANGED='opening_due.changed'`, `RETAILER_DEACTIVATED='retailer.deactivated'`, `RETAILER_REACTIVATED='retailer.reactivated'`, `RETAILER_DELETED='retailer.deleted'`, `AREA_CREATED='area.created'`, `AREA_UPDATED='area.updated'`, `AREA_DELETED='area.deleted'`।

## Backend API (PHP) — namespace `App\Domain\Retailers`
```php
interface BalanceSource {
  /** @param int[] $ids @return array<int, array{debit:string, credit:string}> প্রতি retailer id-র জন্য; অনুপস্থিত id = শূন্য */
  public function totals(array $ids): array;                       // প্রতি source-এ ১টি grouped query
  public function hasActivity(int $retailerId): bool;
  /** @return iterable<LedgerEntry> */
  public function entries(int $retailerId, Carbon $from, Carbon $to): iterable;
}
final class LedgerEntry { // readonly
  public function __construct(
    public Carbon $date, public Carbon $createdAt, public string $description,
    public string $debit, public string $credit,
    public string $sourceType, public int|string|null $sourceId, public bool $isVoid = false,
  ) {}
}
class OpeningDueSource implements BalanceSource {}                  // প্রথম source: opening_due ≥ 0 → debit, < 0 → credit (পরম মান); entry তারিখ = opening_date ?? created_at->date
class BalanceSourceRegistry { public function register(BalanceSource $s): void; /** @return BalanceSource[] */ public function all(): array; } // singleton; OpeningDueSource AppServiceProvider-এ register; পরবর্তী spec নিজের provider-এ যোগ করে
class RetailerBalance {
  /** @param int[] $retailerIds @return array<int, array{opening_due:string, invoiced:string, paid:string, credited:string, due:string, credit_limit:string, available_credit:string, over_limit:bool}> */
  public function for(array $retailerIds): array;
  public function ledger(Retailer $r, Carbon $from, Carbon $to, bool $showVoid = false): array; // ['opening'=>string, 'rows'=>[{entry, running}], 'closing'=>string]
}
class RetailerService {
  public function create(array $data, User $by): Retailer;
  public function update(Retailer $r, array $data, ?string $openingDueReason, User $by): Retailer;
  public function setActive(Retailer $r, bool $active, User $by): void;
  public function delete(Retailer $r, User $by): void;            // কোনো source-এ hasActivity হলে RetailerRuleException; নইলে soft delete
  public function duplicateHint(string $shopName, ?int $areaId, ?int $ignoreId = null): ?Retailer; // normalised নাম + একই area
  public function find(int $id): Retailer;
  public function search(array $filters, int $perPage = 50): LengthAwarePaginator; // সঙ্গে balances (RetailerBalance::for একবার, পৃষ্ঠার id দিয়ে)
  public function picker(string $term, int $limit = 20): Collection; // শুধু active
}
class AreaService { public function create(string $name, User $by): Area; public function rename(Area $a, string $name, User $by): Area; public function delete(Area $a, User $by): void; /* retailer থাকলে RetailerRuleException */ }
class RetailerRuleException extends \RuntimeException {}           // বার্তা lang key
```
- `$data`: shop_name, owner_name?, phone, address?, area_id?, credit_limit, opening_due, opening_date?, is_active।
- `$filters`: q (shop/owner/phone/code), area_id, has_due, over_limit, active (null/true/false), sort (`due`|`code`|`shop_name`), dir।
- `due = opening_due + Σ(debit) − Σ(credit)` সব source মিলিয়ে; `invoiced`/`paid`/`credited` = opening বাদে source-ভিত্তিক (opening source আলাদা `opening_due` কী)। `available_credit = credit_limit − due`; `over_limit = due > credit_limit` (limit 0 ও due > 0 হলে true)। Due ঋণাত্মক = advance।
- Phone normalise: স্পেস/ড্যাশ/`+88` প্রভৃতি বাদ, বাংলা অঙ্ক → ইংরেজি, `01XXXXXXXXX` রূপ; duplicate হলে `ValidationException`, বার্তায় বিদ্যমান retailer-এর নাম (`retailers.errors.phone_taken` `:name`)।
- `credit_limit` বদলাতে `retailer.credit_limit` লাগে; না থাকলে `AuthorizationException`; বদল হলে `credit_limit.changed` (old/new) একই transaction-এ। Create-এর সময় limit দিতে হলেও একই permission; না থাকলে 0।
- `opening_due` বদলালে `$openingDueReason` বাধ্যতামূলক (নইলে ValidationException) ও `opening_due.changed` (old/new/reason) একই transaction-এ।
- সকল write `AuditService::record` সহ এক transaction-এ। Controller/Livewire-এ permission-ও (`retailer.update`) প্রতিটা action-এ আবার যাচাই হবে।
- Duplicate-name hint শুধু সতর্কতা; সংরক্ষণ চলে।
- মোছা retailer ও inactive retailer `picker`-এ আসে না।

## Routes (auth)
| Method | Path | Name | Permission | Component |
|---|---|---|---|---|
| GET | /retailers | retailers.index | retailer.view | `Retailers\Index` (C1) |
| GET | /retailers/create | retailers.create | retailer.update | `Retailers\Form` (C2) |
| GET | /retailers/{retailer}/edit | retailers.edit | retailer.update | `Retailers\Form` |
| GET | /retailers/{retailer} | retailers.show | retailer.view | `Retailers\Show` (C3) |
C4 (area modal) আলাদা route নেই; form ও list-এর ভেতরে Livewire component `Retailers\AreaModal`। `/retailers/create` `{retailer}`-এর **আগে**। অনুমোদন না থাকলে 403; অজানা id 404।

## Frontend
- C1 list: code, shop, owner, phone, area, due (ঋণাত্মক হলে "advance" লেখা + ভিন্ন রঙ), credit limit, over-limit badge (icon + লেখা), status; search; filter (area, has due, over limit, active); sort by due; পৃষ্ঠা ৫০; density; "Add retailer" শুধু `retailer.update`।
- C2 form: shop name, owner, phone, address, area (inline "add area" → C4), credit limit (`retailer.credit_limit` না থাকলে read-only), opening due + date (due বদলালে কারণ field আসে); duplicate-name হলুদ chip; inline validation; `Ctrl+S`।
- C3 detail: header (code, নাম, phone, status), তিন card (due/advance, credit limit, available credit — over হলে লাল + সতর্ক লেখা), ledger table (opening balance, সারি, running balance, closing; তারিখ filter; void সারি switch-এ ধূসর), deactivate/reactivate/delete বোতাম (rule violation inline)। "new order"/"collect payment" বোতাম শুধু সংশ্লিষ্ট route থাকলে (`Route::has`)।
- C4 modal: area যোগ/নাম বদল/মোছা (ব্যবহারে থাকলে error)।
- Money `৳`, ডান-সারিবদ্ধ, tabular figures; user পছন্দ অনুযায়ী অঙ্ক। Livewire public property-তে পুরো model নয়, id ও scalar।
- Lang: `lang/{bn,en}/retailers.php` parity; audit নামও।

## Error format
Validation: Livewire inline (বাংলা)। Rule exception: inline বা toast। 403/404 view।

## Changelog
- v1: initial
