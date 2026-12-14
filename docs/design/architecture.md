# Architecture: Wholesale Sales Management System

সংস্করণ: Draft 1 | তারিখ: 2026-12-14 | অবস্থা: **draft** (user-এর ok পেলে accepted)

উৎস: [PRD](../PRD.md), [২৮টি spec](../specs/MAP.md), [data dictionary v5](../specs/data-dictionary.md), [screens](../screens.md), [design-system](../design-system.md)। Feasibility study (`docs/analysis/`) নেই; PRD তার জায়গা নিয়েছে।

## ১. Stack ও Layer

| Layer | আছে? | পছন্দ |
|---|---|---|
| Web UI | হ্যাঁ | Laravel 13 + Livewire + Alpine + Tailwind (নিজস্ব design system, Filament নয়) |
| Backend | হ্যাঁ (একই app) | PHP (Laravel 13-এর ন্যূনতম), service/action স্তর |
| Database | হ্যাঁ | MySQL, InnoDB, utf8mb4 |
| Mobile / আলাদা API | না | scope-এর বাইরে (PRD §8) |
| Queue / cache server | না | shared hosting; `database` driver, ভারী কাজ chunk করে বা cron-এ |
| Background job | cron | `schedule:run` প্রতি মিনিটে: daily `backup:run` |
| Third-party | না (Phase 1) | SMS/WhatsApp/bKash Phase 2 |

নতুন technology সিদ্ধান্ত: [ADR 0001](../decisions/0001-laravel-livewire-monolith.md)।

## ২. Architecture

```mermaid
flowchart LR
  Browser["Browser (bn/en, light/dark)"] -->|HTTPS, Livewire requests| Web["Laravel app (public_html)"]
  subgraph App["Laravel monolith"]
    Web --> MW["Middleware: auth, session timeout, permission, locale"]
    MW --> LW["Livewire screens (app/Livewire/Module)"]
    LW --> Dom["Domain services/actions (app/Domain/Module)"]
    Dom --> Audit["AuditService (same transaction)"]
    Dom --> Num["NumberService (gapless)"]
    Dom --> Bal["BalanceService (derived)"]
    Dom --> Stk["StockService (lots, FEFO)"]
  end
  Dom --> DB[("MySQL")]
  Audit --> DB
  Dom --> Files["storage/app (private uploads: receipts, imports)"]
  Cron["Hosting cron: schedule:run"] --> Cmd["backup:run"]
  Cmd --> DB
  Cmd --> Bk["storage/backups (7 দিন)"]
  Browser -->|window.print| Printer["যেকোনো printer (thermal/A4)"]
```

- **Auth:** session-based (Laravel), password hash, session timeout, login lock (৫ ভুলে ১৫ মিনিট, Setting থেকে)। Authorization: dynamic `Role`/`Permission` (`module.action`), `Gate` দিয়ে প্রতিটা Livewire action ও route-এ, শুধু menu লুকানো যথেষ্ট নয়। `is_super_admin` সব পায়।
- **"API" শৈলী:** আলাদা REST API নেই। Livewire component-এর action + কয়েকটা plain route (PDF/print, Excel template download, error report, backup download, receipt file, `/health`)। Business logic শুধু Domain স্তরে, তাই পরে API যোগ করা যাবে।
- **নিয়ম:** Livewire component-এ query বা হিসাব নয়; Domain service ডাকে। Layer-এর বিস্তারিত: `backend-architecture`, `laravel-structure` skill।
- **টাকা-চলাচলের সাধারণ রূপ:** `DB::transaction` { validate → `NumberService::next` (সবশেষে) → লেখা → `StockService` (দরকার হলে) → `AuditService::record` }। ব্যর্থ হলে সব rollback।

### Module নির্ভরতা (build ক্রম)

```mermaid
flowchart TD
  S001[001 Foundation] --> S002[002 Auth] --> S003[003 Roles] --> S004[004 Users]
  S003 --> S005[005 Audit]
  S005 --> S025[025 Settings] --> S024[024 VAT]
  S006[006 Product] --> S011[011 Stock]
  S007[007 Retailer]
  S008[008 Supplier]
  S009[009 Accounts] --> S010[010 Purchase+SupplierPay]
  S008 --> S010 --> S011
  S011 --> S012[012 Order/Invoice]
  S007 --> S012
  S012 --> S013[013 Payment]
  S009 --> S013
  S012 --> S014[014 Retailer Return]
  S012 --> S015[015 Print] --> S016[016 POS]
  S010 --> S018[018 Supplier Return]
  S012 --> S019[019 Delivery]
  S009 --> S017[017 Expense] --> S020[020 Recurring]
  S009 --> S021[021 Other income/Owner]
  S009 --> S022[022 Salary]
  S009 --> S023[023 Cash book]
  S006 --> S026[026 Excel import]
  S012 --> S027[027 Reports] --> S028[028 Dashboard]
```

প্রস্তাবিত ধাপ: **(১)** 001–005, 025 · **(২)** 006–009, 024, 026 · **(৩)** 010–013, 015 · **(৪)** 014, 016–019 · **(৫)** 017, 020–023 · **(৬)** 027, 028। Import (026) তাড়াতাড়ি করলে আসল ডেটা দিয়ে পরীক্ষা সম্ভব।

## ৩. Data Model (ER)

পূর্ণ field: data dictionary। এখানে শুধু key সম্পর্ক। ৪৭টি entity।

```mermaid
erDiagram
  USER ||--o{ USER_ROLE : has
  ROLE ||--o{ USER_ROLE : has
  ROLE ||--o{ ROLE_PERMISSION : grants
  PERMISSION ||--o{ ROLE_PERMISSION : in
  USER ||--o| STAFF : "login (optional)"

  AREA ||--o{ RETAILER : in
  CATEGORY ||--o{ CATEGORY : parent
  CATEGORY ||--o{ PRODUCT : has
  BRAND ||--o{ PRODUCT : has
  VAT_CATEGORY ||--o{ PRODUCT : taxes
  VAT_CATEGORY ||--o{ VAT_RATE_HISTORY : rates
  PRODUCT ||--|{ PRODUCT_UNIT : "base + larger units"
  PRODUCT ||--o{ STOCK_LOT : holds
  PRODUCT ||--o{ STOCK_MOVEMENT : moves
  STOCK_LOT ||--o{ STOCK_MOVEMENT : changes
  PRODUCT ||--o{ STOCK_COUNT : counted
  PRODUCT ||--o{ DAMAGE : lost

  SUPPLIER ||--o{ PURCHASE : sells
  PURCHASE ||--|{ PURCHASE_ITEM : lines
  PRODUCT_UNIT ||--o{ PURCHASE_ITEM : bought
  PURCHASE_ITEM ||--o{ STOCK_LOT : "creates"
  SUPPLIER ||--o{ SUPPLIER_PAYMENT : paid
  PURCHASE ||--o{ SUPPLIER_PAYMENT : "optional"
  SUPPLIER ||--o{ SUPPLIER_RETURN : debit
  PURCHASE ||--o{ SUPPLIER_RETURN : from
  SUPPLIER_RETURN ||--|{ SUPPLIER_RETURN_ITEM : lines
  PURCHASE_ITEM ||--o{ SUPPLIER_RETURN_ITEM : returned

  RETAILER ||--o{ INVOICE : buys
  INVOICE ||--|{ INVOICE_ITEM : lines
  PRODUCT_UNIT ||--o{ INVOICE_ITEM : sold
  STOCK_LOT ||--o{ INVOICE_ITEM : "FEFO"
  RETAILER ||--o{ PAYMENT : pays
  INVOICE ||--o{ PAYMENT : "at order time"
  RETAILER ||--o{ CREDIT_NOTE : credit
  INVOICE ||--o{ CREDIT_NOTE : from
  CREDIT_NOTE ||--|{ CREDIT_NOTE_ITEM : lines
  INVOICE_ITEM ||--o{ CREDIT_NOTE_ITEM : returned
  CREDIT_NOTE ||--o{ DAMAGE : "damaged returns"

  INVOICE ||--o| DELIVERY : ships
  DELIVERY_TRIP ||--o{ DELIVERY : carries
  DELIVERY ||--o{ DELIVERY_STATUS_LOG : history
  DELIVERY ||--o{ EXPENSE : "courier fee"

  STAFF ||--o{ SALARY_PAYMENT : paid
  EXPENSE_CATEGORY ||--o{ EXPENSE : classifies
  EXPENSE_CATEGORY ||--o{ RECURRING_EXPENSE : classifies
  RECURRING_EXPENSE ||--o{ EXPENSE : generates

  ACCOUNT ||--o{ PAYMENT : receives
  ACCOUNT ||--o{ SUPPLIER_PAYMENT : pays
  ACCOUNT ||--o{ SALARY_PAYMENT : pays
  ACCOUNT ||--o{ EXPENSE : pays
  ACCOUNT ||--o{ OTHER_INCOME : receives
  ACCOUNT ||--o{ OWNER_TRANSACTION : "capital/withdrawal"
  ACCOUNT ||--o{ ACCOUNT_TRANSFER : "from and to"
  ACCOUNT ||--o{ CASH_COUNT : reconciled
```

আলাদা, সম্পর্কহীন: `Setting`, `PrinterProfile`, `NumberCounter`, `AuditLog`, `LoginLog`, `ImportLog` (সবার `user_id`/`created_by` → `User`)।

### Index (প্রধান query অনুযায়ী)
| Query | Index |
|---|---|
| Retailer/Supplier balance | `invoices(retailer_id,status)`, `payments(retailer_id,status)`, `credit_notes(retailer_id,status)`; Supplier-এর জন্য সমতুল্য |
| Account balance, Cash Book | প্রতি ব্যয়/আয় table-এ (`account_id`,`status`, তারিখ) |
| POS product search (<১ সেকেন্ড) | `products(sku)`, `product_units(barcode)` unique, name-এ `FULLTEXT` বা prefix `LIKE` (পরীক্ষা করে ঠিক) |
| FEFO ও expiry alert | `stock_lots(product_id,expiry_date)` |
| Aging, daily sales | `invoices(invoice_date)`, `invoices(status,invoice_date)` |
| Delivery role-এর নিজের তালিকা | `delivery_trips(driver_user_id,status)`, `deliveries(trip_id)` |
| Log পাতা | AuditLog: (`entity_type`,`entity_id`), `action`, `created_at`, `user_id`; LoginLog: `user_id`, `ip_address`, `created_at` |
| ফাঁকহীন নম্বর | `number_counters` unique (`name`,`fiscal_year`); `invoices` unique (`fiscal_year`,`serial`) |

### সংবেদনশীল ও বড় ডেটা
- **সংবেদনশীল:** `avg_cost`, `cost_at_sale` (শুধু `product.view_cost`/profit permission), বেতন (`salary.*`), password hash, ব্যাংক account নম্বর, BIN, IP/user_agent। Sales role-এর query ও Livewire public property থেকে cost কলাম বাদ (শুধু view লুকানো যথেষ্ট নয়)।
- **দ্রুত বাড়বে:** `audit_logs` (স্থায়ী, purge নেই), `login_logs`, `stock_movements`, `invoice_items`। Storage নজরে রাখা (PRD §7)।
- **ফাইল:** expense রসিদ (সর্বোচ্চ ২ MB), import ফাইল, product ছবি। Private storage, গুলো permission-যাচাই করা route দিয়ে দেওয়া, সরাসরি URL নয়।

### ডেটা-সততার নিয়ম (build-এ test আবশ্যক)
1. Σ `stock_movements.quantity` (product) = Σ `stock_lots.quantity`।
2. Void/reverse-এ উল্টো entry বা status বদল, মোছা নয়; আগের নম্বর আবার ব্যবহার নয় ([ADR 0002](../decisions/0002-derived-balances-void-only.md), [0004](../decisions/0004-gapless-numbering.md))।
3. Balance (retailer, supplier, account) সবসময় হিসাব-করা ([ADR 0002](../decisions/0002-derived-balances-void-only.md))।
4. VAT রেট ও Tax mode invoice-এ snapshot; পরের বদল পুরনো invoice ছোঁয় না।
5. Transfer-এ `from ≠ to`; Salary `deduction`-এ `account_id` null, আর কোনোটায় নয়।

### Data dictionary-র ত্রুটি (build-এর আগে ঠিক করা)
`data-dictionary.md` ১৫৮ নম্বর লাইনে একটা table-র header নেই (`RetailerPrice` বাদ দেওয়ার পর শুধু শরীর থেকে গেছে: `retailer_id`, `product_unit_id`, `price`)। PRD অনুযায়ী Price tier/Special price নেই, তাই ওই অংশ (১৫৮–১৬৪) মুছে ফেলা উচিত, নইলে migration-এ ভুল table আসতে পারে। অন্যত্র "৪৭টি entity" ও PRD-র "৪৬টি" অমিলও ঠিক করা দরকার।

## ৪. API (route/screen) রূপরেখা

Livewire action + কয়েকটা plain route। পূর্ণ contract `parallel-build`-এর প্রথম ধাপে লেখা হবে; এখানে সংক্ষেপ।

| Module (spec) | Resource / প্রধান কাজ | Plain route |
|---|---|---|
| Auth (002–004) | login/logout, password বদল, login history, role ও permission, user তৈরি/নিষ্ক্রিয়/reset | — |
| Audit (005) | log তালিকা + filter | — |
| Product (006) | product, unit, category, brand, দাম বদল | ছবি |
| Retailer/Supplier (007–008) | CRUD (soft delete), ledger, credit limit | ledger print |
| Accounts (009, 017, 020–023) | account, transfer, expense, recurring, other income, owner txn, cash book, cash count | রসিদ ফাইল |
| Purchase (010), Stock (011) | purchase + void, supplier payment + reverse; stock তালিকা, count, adjustment, damage | — |
| Sales (012–014, 016) | order/POS তৈরি, void, payment collect/reverse, credit note | invoice/receipt print/PDF |
| Print (015) | printer profile, test print, reprint | print view |
| Delivery (019) | trip, delivery, status বদল, courier ভাড়া→Expense | — |
| Salary (022) | staff, salary entry + reverse | — |
| VAT/Settings (024–025) | tax mode, category, রেট history, company, user preference | backup download |
| Import (026) | template download → upload → preview → import → error report | template, error report, upload |
| Reports (027), Dashboard (028) | filter + তালিকা/chart, export | CSV/PDF export |
| System | — | `GET /health`, `/locale` |

প্রতিটা mutation: permission check → `DB::transaction` → `AuditService`। Delivery role শুধু নিজের trip-এর delivery দেখে/বদলায় (server-side যাচাই)।

## ৫. Non-functional

| বিষয় | লক্ষ্য |
|---|---|
| POS product search | <১ সেকেন্ড (১০ হাজার product পর্যন্ত, ২–৫ জন একসাথে) |
| সাধারণ পাতা | সার্ভার সাড়া <১ সেকেন্ড; Dashboard <২ সেকেন্ড |
| ফাঁকহীন নম্বর | ২–৫ জন একসাথে invoice তৈরিতে ডুপ্লিকেট ০, ফাঁক ০ (concurrency test) |
| Security | password hash, CSRF (Livewire), session timeout, login lock, প্রতিটা action-এ Gate, private file, cost/বেতন server-side লুকানো, `.env` commit নয়, upload type ও আকার যাচাই |
| Audit | সংবেদনশীল কাজ ও log একই transaction; log ছাড়া কাজ সম্পন্ন হয় না |
| Availability | একটা shared hosting; লক্ষ্য কাজের সময় চালু। Recovery: backup থেকে পুনঃস্থাপন, **ঘণ্টাখানেক** বিঘ্ন গ্রহণযোগ্য |
| Backup | দৈনিক ডাম্প + uploads zip, ৭ দিন রাখা, Admin হাতে নামাতে পারে। **ঝুঁকি:** hosting-এর ভিতরেই থাকলে hosting নষ্ট হলে সব যায়; off-site কপি (Phase 1-এ হাতে, পরে স্বয়ংক্রিয়) |
| Accessibility | WCAG AA contrast, Lighthouse a11y ≥ ৯০, কীবোর্ডে সব কাজ, দৃশ্যমান focus |
| i18n | bn ও en সব label; তারিখ/সংখ্যা পছন্দমতো অঙ্কে |
| Observability | `/health` (app, DB, storage, শেষ backup), Laravel log (daily), ব্যর্থ backup ও import dashboard flag। Error tracking: শুরুতে log ফাইল; Sentry-ধরনের সেবা পরে |
| Print | Browser print, thermal ৫৮/৮০ মিমি ও A4, printer profile |

## ৬. Deployment topology

| Environment | কোথায় | নোট |
|---|---|---|
| Local | developer PC (`php artisan serve`, MySQL) | `.env` local, seed ডেটা |
| Staging | লক্ষ্য hosting-এর একটা আলাদা subdomain + আলাদা DB (বা অন্তত dry-run) | spec 001 acceptance ৮: dry run আবশ্যক |
| Production | Shared hosting, একটা account | `APP_DEBUG=false`, config cache |

- **Layout:** document root `public/`-এ নিতে পারলে সরাসরি; না পারলে `public_html` + সংলগ্ন `app/` ও বদলানো `index.php` (spec 001)।
- **Build:** asset local-এ build করে `public/build` upload (hosting-এ Node নেই)। CI/CD এর জন্য `ci-cd-setup` পরে।
- **Config/secret:** শুধু hosting-এর `.env` (repo-তে নয়); `.env.example` সব key সহ। DB password, `APP_KEY`।
- **Cron:** `* * * * * php /path/artisan schedule:run`।
- **Backup:** `backup:run` দৈনিক → `storage/backups/` (৭ দিন); ব্যবহারকারী হাতে নামাতে পারে (`backup.downloaded` log); নিয়মিত off-site কপি নিন; hosting panel backup সম্পূরক।
- **Migration:** deploy-এর আগে DB backup; `php artisan migrate --force`; ব্যর্থ হলে backup থেকে ফেরা।
- **Open (hosting-এ যাচাই):** PHP সংস্করণ ও extension (`intl`, `mbstring`, `zip`, `gd`, `fileinfo`, `pdo_mysql`), document root, `mysqldump`, cron সময়সীমা।

## ৭. Decisions

| ADR | বিষয় | অবস্থা |
|---|---|---|
| [0001](../decisions/0001-laravel-livewire-monolith.md) | Laravel + Livewire monolith | proposed |
| [0002](../decisions/0002-derived-balances-void-only.md) | Balance হিসাব-করা, void/reverse | proposed |
| [0003](../decisions/0003-audit-in-application.md) | Audit application-এ, একই transaction | proposed |
| [0004](../decisions/0004-gapless-numbering.md) | ফাঁকহীন নম্বর (`number_counters` lock) | proposed |
| [0005](../decisions/0005-stock-lots-base-unit.md) | Stock lot, base unit, FEFO | proposed |

## ৮. Open questions
1. Hosting-এর PHP সংস্করণ ও document root (spec 001)।
2. Off-site backup কীভাবে (হাতে, Google Drive ইত্যাদি)?
3. VAT mode ও রেট consultant দিয়ে নিশ্চিত (PRD §9), design configurable বলে অপেক্ষা লাগে না।
4. Bengali-তে product name search: `FULLTEXT` যথেষ্ট কি না, প্রোটোটাইপে পরীক্ষা।
