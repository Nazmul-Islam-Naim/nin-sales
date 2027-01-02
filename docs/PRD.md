# PRD: Wholesale Sales Management System

সংস্করণ: Draft 3 (Accounts সহ) | তারিখ: 2026-12-10

## 1. Problem ও Goal

**ব্যবসা:** অন্য company থেকে মাল কিনে বড় quantity-তে retailer (দোকানদার)-দের কাছে বাকিতে বিক্রি। Retailer-রা MRP-তে খুচরা বিক্রি করে।

**সমস্যা:** বাকি, দাম বদল, stock ও supplier-এর হিসাব আলাদা আলাদা জায়গায় থাকে। এতে ভুল ও দেরি হয়।

**Goal:** একটা Web admin panel, যেখানে কেনা, stock, বিক্রি, বাকি আদায়, delivery, খরচ, Cash/Bank ও বেতনের হিসাব এক জায়গায় থাকবে।

**Scope:** একটাই branch/warehouse, staff ২–৫ জন, Web only। Phase 2-এ public catalog website।

## 2. Users ও Roles

Role ও permission **dynamic**: Admin নিজে role বানাবে এবং প্রতি module-এর প্রতিটা action (দেখা, বানানো, বদলানো, মোছা/void) আলাদা করে দেবে।

| Default Role | মূল কাজ |
|---|---|
| Admin (Super Admin) | সব কিছু। এই role মোছা বা সীমিত করা যাবে না। |
| Manager | সব কিছু, user/setting ছাড়া। Stock adjustment ও product-এর দাম বদল। |
| Sales | Retailer, order, POS। Cost ও profit দেখবে না। |
| Accountant | Payment, due, report, supplier ledger, salary, Accounts (খরচ, Cash book, Bank)। |
| Delivery | শুধু নিজের delivery দেখা ও status বদলানো। দাম দেখবে না। |

সংবেদনশীল permission আলাদা: cost/profit দেখা, দাম বদলানো, stock adjustment, credit limit বদলানো, void/reverse, salary, Accounts (খরচ, transfer, owner টাকা), user/role ব্যবস্থাপনা।

## 3. Modules (Phase 1)

### 3.1 Retailer
- তথ্য: দোকানের নাম, মালিক, ফোন, ঠিকানা, area, credit limit।
- Ledger: invoice, cash জমা, return (Credit Note), advance, বর্তমান due।
- Available credit = Credit limit − বর্তমান due।

### 3.2 Product ও Unit
- Field: নাম, SKU, barcode (ঐচ্ছিক), category, brand, MRP, wholesale price, average cost (স্বয়ংক্রিয়), min stock, VAT category (rate নয়, তালিকা থেকে বাছাই), ছবি, active/inactive।
- **Unit:** base unit (Piece) আবশ্যক, বড় unit (Carton = N Piece) ঐচ্ছিক। Stock সবসময় base unit-এ। কেনা-বেচায় যেকোনো unit, system রূপান্তর করবে। প্রতি unit-এ আলাদা দাম।
- Variant নেই; সাইজ/ফ্লেভার আলাদা product।
- সুইচ: Expiry track (ঐচ্ছিক, প্রতি product-এ), Website-এ দেখাবে (Phase 2)। Batch number লাগবে না।

### 3.3 Price
- Order-এ product তুললে default wholesale price নিজে বসে। Retailer-ভেদে আলাদা দামের ব্যবস্থা (tier, special price) নেই।
- Staff order-এ দাম বদলাতে পারবে (`দাম বদলানো` permission দিয়ে নিয়ন্ত্রিত)। প্রতিটা বদল log-এ (কে, কোন item, আগের ও নতুন দাম, কোন invoice)।

### 3.4 Stock
- Stock তালিকা, low-stock alert (min stock-এর নিচে)।
- Physical count: গুনে system-এর সাথে মেলানো, পার্থক্যে adjustment।
- Adjustment শুধু Manager/Admin, কারণ ও কে করল log-এ।
- Expiry সুইচ চালু থাকা product-এ purchase-এর সময় expiry date তোলা হবে (batch number ছাড়া)। Stock expiry date অনুযায়ী ভাগ থাকবে, বিক্রিতে আগে expire হওয়া মাল আগে (FEFO), expiry-র কাছাকাছি alert, expired মাল বিক্রি বন্ধ।

### 3.5 Supplier ও Purchase
- Supplier: নাম, ফোন, ঠিকানা, ledger।
- Purchase Entry (সরাসরি, আলাদা PO নেই): supplier, তারিখ, item, quantity, cost, মোট, পরিশোধ, বাকি। Expiry সুইচ থাকলে প্রতি item-এ expiry date।
- Entry সম্পন্ন হলে stock বাড়ে, **average cost** আপডেট (নতুন গড় = (পুরনো stock × পুরনো cost + নতুন qty × নতুন cost) ÷ মোট qty)।
- Supplier payment: Cash, supplier-এর মোট due কমে।
- Edit/delete নেই; ভুল হলে **void** (কারণসহ, log-এ), Supplier Return বা adjustment।

### 3.6 Order ও Invoice
- Retailer বেছে item তোলা; screen-এ limit, due, available credit দেখাবে।
- (spec 031 থেকে মালিক সেটিংসে নিয়ম বাছতে পারেন: শুধু warning (default), অনুমোদন লাগবে, বা বন্ধ।)
- Credit limit পার হলে **শুধু warning** (লাল), staff confirm করলে order হবে। Invoice-এ **over-limit flag** থাকবে।
- Invoice number ক্রমিক (INV-000123), ফাঁক বা ডুপ্লিকেট নেই। VAT registered mode-এ ক্রম ফিসক্যাল বছর অনুযায়ী।
- Discount: প্রতি item-এ ও পুরো invoice-এ (টাকা বা শতাংশ)।
- Edit/delete নেই। ভুল হলে **void** (কারণসহ, log-এ) বা Credit Note।
- Print/PDF।

### 3.7 POS (Counter Billing)
- Order/Invoice-এরই দ্রুত screen, আলাদা system নয়।
- Product search বা barcode scan, unit ও দাম বদল, discount, নগদ ও বাকি, সাথে সাথে print।
- Print: thermal receipt ও A4 invoice। Printer ও layout configurable (§3.14)।

### 3.8 Return ও Damage
- **Retailer Return:** original invoice বেছে item/quantity। Credit Note তৈরি, retailer due কমে। টাকা ফেরত নেই। Due-র চেয়ে বেশি হলে বাড়তি অংশ **advance balance**। মাল stock-এ ফেরে, অথবা damage হিসেবে চিহ্নিত।
- **Supplier Return:** purchase বেছে item/quantity। Debit Note, stock কমে, supplier due কমে।
- **Damage:** stock থেকে বাদ, কারণ লেখা, profit report-এ লোকসান।
- তিনটা স্বাধীন, কোনো স্বয়ংক্রিয় যোগসূত্র নেই।

### 3.9 Payment
- Cash অথবা Bank account বেছে নেওয়া যাবে (account তালিকা §3.15)। Order তোলার সময় আংশিক বা পুরো টাকা, বাকিটা due।
- Collection retailer-এর নামে, মোট due কমে। Invoice-wise allocation নেই (তাই "এই invoice শোধ হয়েছে কি না" দেখানো যাবে না, শুধু মোট due)।
- ভুল হলে reverse (মোছা যাবে না), কে ও কেন log-এ।

### 3.10 Delivery
- Method: Own (driver, গাড়ির নাম/নম্বর), Courier (নাম, tracking number, ভাড়া) বা Pickup (ক্রেতা নিজে নিয়ে গেলে)।
- **Delivery trip:** এক গাড়িতে একাধিক invoice, কে কোন গাড়িতে কী নিয়ে গেল।
- Status: Pending → Packed → On the way → Delivered। প্রতি বদলে সময় ও ব্যবহারকারী লেখা।

### 3.11 Staff Salary
- Staff তালিকা ও মাসিক বেতন।
- মাসিক বেতন দেওয়ার entry (Cash), Advance ও কর্তন, Bonus, বেতনের history।
- বেতন entry-র টাকা বেছে নেওয়া account (Cash/Bank) থেকে বের হয় ও Cash Book-এ আসে; profit report-এ খরচ হিসেবে যায়।
- Attendance, ছুটি, overtime নেই।
- শুধু Admin ও Accountant (permission দিয়ে)।

### 3.12 Report
Daily/monthly sales, retailer due ও aging (৩০/৬০/৯০ দিন), over-limit, stock ও low-stock, expiry, product-wise ও retailer-wise sales, profit (sales − average cost − damage − expense − salary), Expense category অনুযায়ী, Cash Book, Account balance, Cash flow, supplier due, delivery, দাম বদলানো, salary।

### 3.13 Dashboard
- **কার্ড:** আজকের বিক্রি, আজকের Cash collection, মোট retailer due, মোট supplier due, হাতে Cash ও Bank balance, এই মাসের খরচ, আজকের profit (permission থাকলে)।
- **চার্ট:** শেষ ৩০ দিনের বিক্রি, top ৫ product, top ৫ retailer।
- **সতর্কতা:** low stock, expiry-র কাছাকাছি মাল, over-limit retailer, সবচেয়ে পুরনো বাকি, pending/on-the-way delivery, বারবার হওয়া খরচ যেগুলোর সময় হয়েছে।
- ফিল্টার: আজ / এই সপ্তাহ / এই মাস। Role অনুযায়ী অংশ লুকানো।

### 3.14 Settings ও Audit
- Company profile, invoice template, তারিখ/মুদ্রা, user ও role।
- **VAT (বাংলাদেশ বাজার অনুযায়ী, configurable):**
  - **Tax mode (একটা বাছাই):** (১) VAT registered: Mushak 6.3 ধরনের invoice, (২) Turnover Tax: আলাদা VAT invoice নেই, (৩) বন্ধ। আপনি এখনো নিশ্চিত নন, তাই শুরুতে "বন্ধ"; পরে Admin বদলাতে পারবে।
  - **VAT category তালিকা (ডিফল্ট, সব বদলানো যায়):** Standard ১৫%, Trading stage ৫%, Wholesale (শর্তসাপেক্ষে) ১.৫%, ০%, Exempt। Turnover Tax-এর রেট আলাদা setting (৪%)। Product-এ রেট নয়, category বাছা হয়।
  - **রেটের সতর্কতা:** অনলাইন উৎসগুলো পরস্পরবিরোধী (trading stage ৫% না ৭.৫%, turnover tax ৩% না ৪%)। এই কারণে রেট কোডে বসানো হবে না। ডিফল্ট শুধু শুরুর সুবিধা; চালুর আগে VAT consultant বা NBR-এর বর্তমান SRO দিয়ে মিলিয়ে নেবেন।
  - Registered mode-এ invoice-এ ক্রেতা ও বিক্রেতার BIN, ফিসক্যাল বছর অনুযায়ী ক্রমিক নম্বর, VAT বাদে মূল্য, রেট, VAT পরিমাণ ও মোট আলাদা দেখাবে। Credit Note Mushak 6.7 ধরনের, Debit Note 6.8 ধরনের ফরম্যাটে (ফরম্যাট consultant দিয়ে যাচাই)।
  - "দাম VAT-সহ (inclusive) কি না" সুইচ। Monthly VAT report (বিক্রির VAT, কেনার VAT) যাতে return দাখিল সহজ হয়।
  - **History ও log:** রেট বদলালে নতুন রেট একটা কার্যকর তারিখ থেকে চলে, পুরনো রেট মোছা যায় না। পুরনো invoice সবসময় সেই সময়ের রেটেই থাকে। কে, কখন, কোন category-র রেট কত থেকে কত করল, এবং Tax mode, inclusive সুইচ ও product-এর category বদল সব log-এ থাকবে।
- **Printer সেটিং (configurable):** কাগজের মাপ (৫৮ মিমি, ৮০ মিমি, A4 বা কাস্টম মিমি), font size, margin, logo ও footer লেখা, কোন field দেখাবে/লুকাবে, কপির সংখ্যা। Test print বোতাম। Browser print ব্যবহার হয় বলে যেকোনো মডেলের printer চলবে। একাধিক profile রাখা যাবে (যেমন Counter ৮০ মিমি, Office A4)।
- **Excel Import:** Template download, Excel upload, preview ও যাচাই (ভুল সারি লাল, কারণসহ), ঠিক সারিগুলো import, ভুলগুলোর error report download। যা import করা যাবে: Product, Retailer, Supplier, শুরুর stock (expiry date সহ), retailer-এর শুরুর due, supplier-এর শুরুর due। Opening balance আলাদা চিহ্নিত entry হবে, import-এর log থাকবে, আবার import করলে ডুপ্লিকেট ধরবে।
- **Activity log (স্থায়ী, কখনো মোছা বা archive হয় না):**
  - আগে থেকে: দাম বদল (invoice-এ), stock adjustment, void/reverse, credit limit বদল, VAT রেট ও Tax mode বদল, role/permission বদল।
  - **নতুন (ধাপ ১):** (১) Product-এর MRP ও wholesale price বদল, (২) average cost বদল (প্রতি purchase-এ আগের ও নতুন cost), (৩) retailer ও supplier-এর opening due বদল, (৪) staff-এর বেতনের পরিমাণ বদল ও salary entry, (৫) **Login ইতিহাস**: সফল ও ব্যর্থ চেষ্টা, সময়, IP, (৬) User-এর account বদল: নতুন user, নিষ্ক্রিয় করা, password reset, (৭) **Invoice print ও reprint**: কে, কখন, কত নম্বর কপি।
  - প্রতিটা log-এ: কে, কখন, কী বদলাল, আগের ও নতুন মান, কারণ (যেখানে প্রযোজ্য)।
  - Log পাতা শুধু `audit.view` permission-ওয়ালা দেখবে, filter (user, তারিখ, ধরন)। কেউ log বদলাতে বা মুছতে পারবে না।
  - **ধাপ ২ (পরে):** report দেখা ও export, retailer/supplier/product-এর সাধারণ তথ্য বদল, delivery তথ্য বদল, settings বদল।
- **Backup:** Admin Settings থেকে হাতে backup নামাতে পারবে; স্বয়ংক্রিয় backup §7-এ।

### 3.15 Accounts (সরল, নগদ-ভিত্তিক)
Double-entry, Chart of Accounts, Trial Balance, Balance Sheet **নেই** (Phase 2 বা পরে)।

- **Account:** Cash (শুরু থেকেই একটা) ও এক বা একাধিক Bank account (নাম, account নম্বর, শুরুর balance)। প্রতি account-এর বর্তমান balance দেখা যায়।
- **Transfer (জমা/তোলা):** Cash থেকে Bank-এ জমা, Bank থেকে Cash-এ তোলা, এক Bank থেকে অন্য Bank। দুই account-এ একসাথে প্রতিফলিত।
- **Expense (খরচ):** category অনুযায়ী (দোকান ভাড়া, বিদ্যুৎ, গাড়ি/তেল, courier, চা-নাস্তা, মেরামত ইত্যাদি, Admin নিজে category বানাবে), account, তারিখ, পরিমাণ, নোট, **রসিদের ছবি/PDF সংযুক্ত** (ছবি বা PDF, সর্বোচ্চ ২ MB)। Edit নেই, ভুল হলে void (কারণসহ)।
- **বারবার হওয়া খরচ:** ভাড়া, বিদ্যুৎ ইত্যাদি একবার সাজানো (category, পরিমাণ, মাসের কত তারিখ)। সময় হলে dashboard-এ সতর্কতা আসে, একটা বোতামে "পরিশোধ করুন" চাপলে Expense তৈরি হয়। নিজে নিজে টাকা কাটে না।
- **অন্য আয়:** বিক্রি ছাড়া আয় (যেমন পুরনো কার্টন বিক্রি, কমিশন)।
- **Owner Capital / Withdrawal:** মালিক ব্যবসায় টাকা দিলে (Capital) বা তুললে (Withdrawal), account সহ। Withdrawal profit-এর খরচ নয়।
- **Cash Book (দৈনিক হিসাব):** account ও তারিখ অনুযায়ী: শুরুর balance + জমা − খরচ = শেষ balance। সব Payment (retailer collection), অন্য আয়, Capital, Transfer (ঢুকলে) জমা; Supplier payment, বেতন, খরচ, Withdrawal, Transfer (বেরোলে) খরচ।
- **দিন শেষে Cash মেলানো:** হাতে গোনা আসল Cash ও system-এর পার্থক্য লিখে সংরক্ষণ, পার্থক্য log-এ।
- **Profit ও Loss:** বিক্রি (VAT বাদে, Credit Note বাদে) − বিক্রীত মালের cost − damage − Expense − বেতন (salary + bonus + advance) = নিট লাভ। Supplier-এর কাছ থেকে কেনা মাল খরচ নয়, stock। Owner withdrawal খরচ নয়।
- **Courier ভাড়া:** Delivery-তে শুধু তথ্য হিসেবে থাকে; হিসাবে ধরতে "Expense হিসেবে যোগ করুন" বোতাম (courier category আগে থেকে ভরা)। এতে দুইবার গোনা হয় না।

## 4. Core Flow

Purchase Entry → Stock বাড়ে → Order/POS (দাম, credit warning) → Invoice → Delivery (Own/Courier) → Collection (Cash/Bank) → Ledger, Cash Book ও Report।
সমান্তরাল: Return (Credit Note), Damage, Supplier Return (Debit Note), Salary, Expense, Bank Transfer।

## 5. Data Entities

পূর্ণ তালিকা ও field-সহ সংজ্ঞা: [specs/data-dictionary.md](specs/data-dictionary.md) (৪৬টি entity)। মূল গোষ্ঠী: Auth (User, Role, Permission), Retailer, Product (Unit, Category, Brand), Stock (Lot, Movement, Count, Damage), Supplier ও Purchase (Payment, Return), Invoice (Item, Payment, Credit Note), Delivery (Trip), Staff (Salary), Accounts (Account, Transfer, Expense, Recurring Expense, Other Income, Owner Transaction, Cash Count), VAT (Category, Rate History), Setting, Printer Profile, Audit Log, Login Log, Import Log।

## 6. Business Rules

1. Price: default wholesale price আসে, staff বদলাতে পারে, বদল log-এ। (Price tier ও Special price নেই, দরকার হলে পরে যোগ হবে)
2. Credit: available = limit − due; পার হলে warning ও flag, order আটকাবে না (default; সেটিংসে অনুমোদন বা বন্ধ বাছা যায়, spec 031)।
3. Stock base unit-এ; unit রূপান্তর স্বয়ংক্রিয়।
4. Cost = average cost, প্রতি purchase-এ আপডেট।
5. Invoice/Payment/Purchase edit বা delete নেই; void, reverse বা return ব্যবহার।
6. Retailer return টাকা ফেরত দেয় না; due কমায়, বাড়তি = advance।
7. Expiry সুইচ চালু থাকলে FEFO, expired বিক্রি বন্ধ।
8. Sales staff cost/profit দেখে না; Delivery দাম দেখে না।
9. প্রতিটা টাকা-চলাচল (Payment, Supplier Payment, বেতন, Expense, আয়, Capital/Withdrawal, Transfer) একটা Account-এ পড়ে; Account balance = শুরুর balance + জমা − খরচ। Edit/delete নেই, void বা reverse।
10. Profit-এ Owner Withdrawal ও Supplier থেকে কেনা মাল খরচ নয়।
11. VAT বন্ধ থাকলে invoice-এ VAT নেই। রেট বদল শুধু ভবিষ্যতের invoice-এ, পুরনোটা বদলায় না।

## 7. Non-Functional

- **Security:** password hash, session timeout, permission সব API ও screen-এ প্রয়োগ।
- **Audit পদ্ধতি:** Log DB trigger দিয়ে নয়, application (`AuditService`) দিয়ে লেখা হবে, কারণ "কে, কেন, কোন IP" শুধু application জানে এবং shared hosting-এ trigger অনুমতি নাও পেতে পারে। সংবেদনশীল কাজ ও log একই transaction-এ, log না লেখা গেলে মূল কাজও হবে না।
- **Audit:** সংবেদনশীল কাজ log-এ, **স্থায়ী**: কোনো purge বা archive নেই, Super Admin-ও log মুছতে বা বদলাতে পারে না। ডেটাবেসের জায়গা বাড়বে বলে hosting-এর storage নজরে রাখতে হবে (log পাতা পুরনো ডেটার জন্য index সহ, ধীর হবে না)।
- **Backup:** নিয়মিত স্বয়ংক্রিয় backup।
- **Performance:** POS-এ product search দ্রুত (১ সেকেন্ডের কম), ২–৫ জন একসাথে।
- **Print:** thermal ও A4 দুটোই, configurable।
- **প্রযুক্তি ও UI:** Laravel + Livewire + Tailwind + Alpine (Filament নয়, নিজস্ব design system)। হালকা classic নকশা, নীল মূল রং, হালকা ও গাঢ় mode, আরামদায়ক ও ঘন table। বিস্তারিত: [design-system.md](design-system.md)।
- **ভাষা:** UI-তে বাংলা ও English দুটোই, ব্যবহারকারী যেকোনো সময় বদলাতে পারবে। সব label translation file-এ থাকবে। Invoice-এ ভাষা বেছে নেওয়া যাবে।
- **Hosting:** Shared hosting। তাই বেছে নেওয়া technology-কে shared hosting-এ চলতে হবে (সাধারণত PHP/MySQL, যেমন Laravel)। Node বা Python-এর long-running server ধরে নেওয়া যাবে না। Backup-এর জন্য hosting-এর cron বা panel backup ব্যবহার হবে।
- **Printer:** Browser print, কাগজের মাপ ইত্যাদি Settings থেকে configurable (§3.14)। যেকোনো মডেল চলবে, driver বা আলাদা software লাগবে না।

## 8. Phase Plan

**Phase 1:** উপরের সব module (3.1–3.15)।

**Phase 2:**
- **Public Catalog Website:** category-wise product, শুধু MRP, login ছাড়া Order/Quotation Request, spam সুরক্ষা (captcha, rate limit)।
- **Admin Inbox ও Quotation:** request → Order/Quotation, quotation → Order।
- Credit approval/hard block, SMS/WhatsApp reminder, bKash/Cheque, Bank-এর স্বয়ংক্রিয় মেলানো (reconciliation), double-entry accounting, Balance Sheet, Target ও Commission।

**বাইরে:** multi-branch, manufacturing, mobile app, retailer login portal, জটিল payroll।

## 9. Open Questions

1. **বেতন entry-র নিয়ম:** ধরা হয়েছে `salary` = আসলে হাতে দেওয়া টাকা (advance কেটে নেওয়ার পরের), `advance` = আগাম দেওয়া টাকা, `deduction` শুধু তথ্য, Cash বেরোয় না। খরচ = salary + bonus + advance। আপনি কীভাবে বেতন দেন তার সাথে মিলিয়ে নিশ্চিত করা।
2. **VAT:** আপনি VAT registered, Turnover Tax, নাকি এখনো কোনোটাই নয়, তা একজন VAT consultant বা NBR থেকে নিশ্চিত হওয়া। রেট ও Mushak ফরম্যাট তখন ঠিক হবে। (System এর জন্য অপেক্ষা করতে হবে না, সব configurable।)
3. **Excel template:** [import-templates/](import-templates/) এর নমুনা আপনার আসল তথ্যের সাথে মিলিয়ে column ঠিক করা।

**সিদ্ধান্ত হয়ে গেছে:** দাম শুধু default wholesale (tier ও special price নেই)। Credit limit default-এ শুধু warning (spec 031-এ বাছাইযোগ্য)। Payment Cash বা Bank account থেকে; Accounts সরল ও নগদ-ভিত্তিক (খরচ, বারবার খরচ, রসিদ সংযুক্তি, Cash Book, Bank transfer)। Audit log application দিয়ে, স্থায়ী। UI বাংলা ও English দুটোই। Hosting shared। Print browser-based ও configurable। Expiry ঐচ্ছিক, batch নেই। Opening data Excel import। VAT configurable, history ও log সহ।
