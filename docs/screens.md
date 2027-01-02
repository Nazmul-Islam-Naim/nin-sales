# স্ক্রিনের তালিকা: Wholesale Sales Management System (Phase 1)

উৎস: [PRD.md](PRD.md), [data-dictionary.md](specs/data-dictionary.md)। সব স্ক্রিন Web, বাংলা ও English দুটোতেই।

**সাধারণ নিয়ম (সব list পাতায়):** search, filter, sort, পাতা ভাগ (pagination), "নতুন যোগ" বোতাম, শুধু permission থাকলে বোতাম দেখায়। Void/Reverse-এর আগে কারণ লিখতে হয়। মোছার বোতাম নেই (soft delete যেখানে আছে সেখানে "নিষ্ক্রিয় করুন")।

## ক. Auth ও Layout

| # | স্ক্রিন | মূল উপাদান | Permission |
|---|---|---|---|
| A1 | Login | email/phone, password, ভাষা বদল। ব্যর্থ চেষ্টা LoginLog-এ | — |
| A2 | Password বদল (নিজের) | বর্তমান ও নতুন password | লগইন |
| A3 | Profile | নাম, ভাষা পছন্দ | লগইন |
| A4 | Layout | বাম sidebar (permission অনুযায়ী মেনু), উপরে ভাষা বদল, user মেনু, global search (retailer/product/invoice) | লগইন |

## খ. Dashboard

| # | স্ক্রিন | মূল উপাদান | Permission |
|---|---|---|---|
| B1 | Dashboard | কার্ড (আজকের বিক্রি, Cash collection, retailer due, supplier due, profit), চার্ট (৩০ দিনের বিক্রি, top ৫ product, top ৫ retailer), সতর্কতা (low stock, expiry, over-limit, পুরনো বাকি, pending delivery), ফিল্টার আজ/সপ্তাহ/মাস। Role অনুযায়ী অংশ লুকানো | `dashboard.view` |

## গ. Retailer

| # | স্ক্রিন | মূল উপাদান | Permission |
|---|---|---|---|
| C1 | Retailer তালিকা | নাম, ফোন, area, due, credit limit, over-limit চিহ্ন। Filter: area, due আছে, over-limit | `retailer.view` |
| C2 | Retailer যোগ/বদল | দোকান, মালিক, ফোন, ঠিকানা, area, credit limit (limit বদল আলাদা permission, log-এ), opening due | `retailer.update`, `retailer.credit_limit` |
| C3 | Retailer বিস্তারিত | তথ্য, বর্তমান due/advance, available credit, ledger (invoice, জমা, return তারিখ অনুযায়ী), "নতুন order", "টাকা জমা নিন", ledger print | `retailer.view` |
| C4 | Area তালিকা (modal) | নাম যোগ/বদল | `retailer.update` |

## ঘ. Product ও Stock

| # | স্ক্রিন | মূল উপাদান | Permission |
|---|---|---|---|
| D1 | Product তালিকা | ছবি, SKU, নাম, category, দাম, stock (base unit), low-stock চিহ্ন। Cost কলাম শুধু `product.view_cost` থাকলে | `product.view` |
| D2 | Product যোগ/বদল | নাম বাংলা/English, SKU, barcode, category, brand, base unit, বড় unit ও পরিমাণ, প্রতি unit-এ MRP ও wholesale price, VAT category, min stock, expiry সুইচ, website সুইচ, ছবি। দাম বদল log-এ | `product.update` |
| D3 | Product বিস্তারিত | তথ্য, stock (expiry অনুযায়ী ভাগ), average cost (permission), movement ইতিহাস, দাম বদলের ইতিহাস | `product.view` |
| D4 | Category ও Brand | তালিকা, যোগ/বদল, parent category | `product.update` |
| D5 | Stock তালিকা | product, মোট stock, min stock, expiry-র কাছাকাছি lot। Filter: low stock, expiry সতর্কতা | `stock.view` |
| D6 | Stock গণনা (Physical count) | product বেছে গোনা সংখ্যা তোলা, system-এর সাথে পার্থক্য, কারণ, "Adjustment করুন" | `stock.adjust` |
| D7 | Damage তালিকা ও যোগ | product, lot, পরিমাণ, কারণ (ভাঙা/expired/হারানো/অন্য), লোকসান মূল্য | `damage.create` |
| D8 | Stock movement ইতিহাস | সব বাড়া-কমা, ধরন ও উৎস অনুযায়ী filter | `stock.view` |

## ঙ. Supplier ও Purchase

| # | স্ক্রিন | মূল উপাদান | Permission |
|---|---|---|---|
| E1 | Supplier তালিকা | নাম, ফোন, due | `supplier.view` |
| E2 | Supplier যোগ/বদল | তথ্য, opening due | `supplier.update` |
| E3 | Supplier বিস্তারিত | due, ledger (purchase, payment, return), "টাকা দিন" | `supplier.view` |
| E4 | Purchase তালিকা | নম্বর, supplier, তারিখ, মোট, বাকি, status (active/void) | `purchase.view` |
| E5 | Purchase Entry (নতুন) | supplier, তারিখ, supplier-এর invoice নম্বর, item সারি (product, unit, পরিমাণ, cost, expiry যদি লাগে), মোট, এখন পরিশোধ, বাকি | `purchase.create` |
| E6 | Purchase বিস্তারিত | item, পরিশোধ, "Void করুন" (কারণসহ), "Return করুন" | `purchase.view`, `purchase.void` |
| E7 | Supplier Return (Debit Note) | purchase বেছে item ও পরিমাণ, মোট | `supplier_return.create`, `supplier_return.void` |
| E8 | Supplier Payment | supplier, পরিমাণ (Cash), তারিখ, ঐচ্ছিক purchase। Reverse বোতাম | `supplier_payment.create/reverse` |

## চ. Sales (Order, POS, Invoice)

| # | স্ক্রিন | মূল উপাদান | Permission |
|---|---|---|---|
| F1 | Invoice তালিকা | নম্বর, retailer, তারিখ, মোট, জমা, status, over-limit চিহ্ন, delivery status | `invoice.view` |
| F2 | নতুন Order | retailer বেছে নিলে limit, due, available credit; item সারি (product, unit, পরিমাণ, দাম, discount, VAT যদি চালু); মোট discount; এখন জমা; credit limit পার হলে লাল warning ও confirm; "Invoice তৈরি"। দাম বদলালে `invoice.change_price` লাগে | `invoice.create` |
| F3 | POS | বড় বোতাম ও দ্রুত layout: barcode scan/নাম search, retailer বেছে নেওয়া (বা "কাউন্টার ক্রেতা"), cart, discount, নগদ ও বাকি, "সংরক্ষণ ও Print" | `pos.use` |
| F4 | Invoice বিস্তারিত | item, VAT, জমা, due আগে/পরে, delivery status, "Print (thermal/A4)", "PDF", "Void" (কারণসহ), "Return/Credit Note", "Delivery তৈরি"। Reprint-এ copy নম্বর | `invoice.view`, `invoice.void`, `invoice.print` |
| F5 | Credit Note তালিকা ও যোগ | invoice বেছে item/পরিমাণ, প্রতি item "stock-এ ফিরবে / damage", বাড়তি অংশ advance হিসেবে দেখানো | `credit_note.create` |
| F6 | Credit Note বিস্তারিত ও Print | | `credit_note.view`, `credit_note.void` |

## ছ. Payment

| # | স্ক্রিন | মূল উপাদান | Permission |
|---|---|---|---|
| G1 | Collection (টাকা জমা) | retailer বেছে, বর্তমান due, পরিমাণ (Cash), তারিখ, নোট, "রসিদ print" | `payment.create` |
| G2 | Payment তালিকা | তারিখ, retailer, পরিমাণ, status। "Reverse" (কারণসহ) | `payment.view`, `payment.reverse` |
| G3 | বকেয়া তালিকা (Due) | retailer অনুযায়ী due, aging (৩০/৬০/৯০), over-limit, "জমা নিন" | `report.due` |

## জ. Delivery

| # | স্ক্রিন | মূল উপাদান | Permission |
|---|---|---|---|
| H1 | Delivery তালিকা | invoice, retailer, ঠিকানা, method, status। Delivery role শুধু নিজের trip-এরগুলো দেখে, দাম দেখে না | `delivery.view` |
| H2 | Delivery বিস্তারিত | method (Own/Courier/Pickup), courier নাম/tracking/ভাড়া, status বদলের বোতাম, status ইতিহাস | `delivery.update`, `delivery.cancel`, `delivery.reopen` |
| H3 | Delivery Trip তালিকা ও তৈরি | তারিখ, driver, গাড়ি, একাধিক invoice যোগ | `trip.create` |
| H4 | Trip বিস্তারিত | কোন গাড়িতে কোন invoice, "রওনা", "সম্পন্ন", print তালিকা | `trip.view` |

## ঝ. Staff ও Salary

| # | স্ক্রিন | মূল উপাদান | Permission |
|---|---|---|---|
| I1 | Staff তালিকা | নাম, পদবি, মাসিক বেতন, active | `salary.view` |
| I2 | Staff যোগ/বদল | তথ্য, বেতন (বদল log-এ), login user-এর সাথে যুক্ত করা | `salary.manage` |
| I3 | বেতন entry | staff, ধরন (বেতন/advance/bonus/কর্তন), মাস, পরিমাণ, তারিখ | `salary.pay` |
| I4 | Staff বেতনের history | মাস অনুযায়ী পরিশোধ, advance ও কর্তন | `salary.view` |

## ঞ. Report

| # | স্ক্রিন | Permission |
|---|---|---|
| J0 | Report হাব | সব report-এর তালিকা, শুধু permission অনুযায়ী (spec 027) | যেকোনো `report.*` বা `salary.view` |
| J1 | Daily / Monthly Sales | `report.sales` |
| J2 | Product-wise ও Retailer-wise Sales | `report.sales` |
| J3 | Retailer Due ও Aging | `report.due` |
| J4 | Over-limit Report | `report.due` |
| J5 | Stock ও Low-stock | `report.stock` |
| J6 | Expiry Report | `report.stock` |
| J7 | Profit (sales − cost − damage − salary) | `report.profit` |
| J8 | Supplier Due | `report.supplier` |
| J9 | Delivery Report | `report.delivery` |
| J10 | দাম বদলানো Report | `report.price_changes` |
| J11 | Salary Report | `salary.view` |
| J12 | VAT Report (VAT চালু হলে) | `report.vat` |

সব report-এ তারিখ filter, print ও পরে Excel export (ধাপ ২-এ export log)।

## ট. Settings ও Admin

| # | স্ক্রিন | মূল উপাদান | Permission |
|---|---|---|---|
| K1 | Company profile | নাম, ঠিকানা, ফোন, logo, BIN (ঐচ্ছিক), মুদ্রা, invoice footer, invoice ভাষা | `settings.manage` |
| K2 | VAT সেটিং | Tax mode (বন্ধ/registered/turnover), "দাম VAT-সহ" সুইচ, Turnover রেট | `settings.vat` |
| K3 | VAT Category ও রেট | তালিকা, নতুন রেট (কার্যকর তারিখসহ), রেটের ইতিহাস | `settings.vat` |
| K4 | Printer Profile | কাগজ (৫৮/৮০/A4/কাস্টম), font, margin, logo, footer, field দেখানো, কপি, Test print, default | `settings.printer` |
| K5 | User তালিকা ও যোগ/বদল | নাম, email/phone, role (একাধিক), active/নিষ্ক্রিয়, password reset | `user.manage` |
| K6 | Role তালিকা ও যোগ/বদল | role নাম, module অনুযায়ী permission tick (দেখা/বানানো/বদলানো/void), Super Admin লক করা | `role.manage` |
| K7 | Excel Import | ধরন বেছে, template download, upload, preview (ভুল সারি লাল, কারণসহ), নিশ্চিত করা, error report download | `import.run` |
| K8 | Import ইতিহাস | কে কখন কী import, সফল/ব্যর্থ সারি | `import.view` |
| K9 | Activity Log | filter (user, তারিখ, ধরন, entity), আগের/নতুন মান। শুধু দেখা | `audit.view` |
| K10 | Login ইতিহাস | সফল/ব্যর্থ, IP, সময় | `audit.view` |
| K11 | Backup | হাতে backup নামানো (স্বয়ংক্রিয় backup cron-এ) | `settings.backup` |
| K12 | Login নিরাপত্তা ও সীমা | ভুল চেষ্টার সংখ্যা ও লক-সময়, expiry সতর্কতার দিন, পুরনো তারিখের সতর্কতার দিন (spec 025) | `settings.manage` |

## ঠ. Accounts

| # | স্ক্রিন | মূল উপাদান | Permission |
|---|---|---|---|
| L1 | Account তালিকা ও balance | Cash ও Bank account, প্রতিটার বর্তমান balance, মোট | `account.view` |
| L2 | Account যোগ/বদল | নাম, ধরন (Cash/Bank), bank নাম, account নম্বর, শুরুর balance ও তারিখ। বদল log-এ | `account.manage` |
| L3 | Cash Book (দৈনিক হিসাব) | account ও তারিখ বেছে: শুরুর balance, জমা ও খরচের সারি (উৎস অনুযায়ী লিংক), শেষ balance, print | `account.view` |
| L4 | Transfer (জমা/তোলা) | from ও to account, পরিমাণ, তারিখ, নোট। তালিকা ও void | `account.transfer` |
| L5 | Expense তালিকা | তারিখ, category, account, পরিমাণ, রসিদ আছে কি, status। Filter: category, তারিখ, account | `expense.view` |
| L6 | Expense যোগ | category, account, পরিমাণ, তারিখ, **রসিদের ছবি/PDF upload** (২ MB), নোট | `expense.create` |
| L7 | Expense বিস্তারিত | তথ্য, রসিদ দেখা, "Void" (কারণসহ) | `expense.view`, `expense.void` |
| L8 | Expense Category | তালিকা, যোগ/বদল/নিষ্ক্রিয় | `expense.manage` |
| L9 | বারবার হওয়া খরচ | তালিকা ও যোগ/বদল (শিরোনাম, category, পরিমাণ, মাসের তারিখ), "পরিশোধ করুন" বোতাম (Expense তৈরি), dashboard-এ সময় হলে সতর্কতা | `expense.manage` |
| L10 | অন্য আয় | তালিকা, যোগ (শিরোনাম, account, পরিমাণ, তারিখ), void | `income.manage` |
| L11 | Owner Capital / Withdrawal | ধরন, account, পরিমাণ, তারিখ, নোট। তালিকা ও void | `owner.manage` |
| L12 | দিন শেষে Cash মেলানো | account বেছে system balance দেখা, হাতে গোনা টাকা তোলা, পার্থক্য ও নোট সংরক্ষণ, ইতিহাস | `account.cash_count` |

**নতুন Report (ঞ-তে যোগ):**

| # | Report | Permission |
|---|---|---|
| J13 | Profit ও Loss (বিস্তারিত: বিক্রি, cost, damage, expense category অনুযায়ী, বেতন, নিট লাভ) | `report.profit` |
| J14 | Expense Report (category ও মাস অনুযায়ী) | `report.expense` |
| J15 | Cash Flow (account অনুযায়ী জমা-খরচ সারাংশ) | `report.cash_flow` |

**অন্য স্ক্রিনে যোগ:**
- **B1 Dashboard:** হাতে Cash, Bank balance, এই মাসের খরচ, বারবার খরচের সতর্কতা।
- **G1 Collection ও F2/F3 জমা অংশ:** টাকা কোন account-এ ঢুকবে বেছে নেওয়া (ডিফল্ট Cash)।
- **E5 Purchase ও E8 Supplier Payment, I3 বেতন entry:** কোন account থেকে বেরোবে বেছে নেওয়া।
- **H2 Delivery বিস্তারিত:** courier ভাড়ার পাশে "Expense হিসেবে যোগ করুন" বোতাম।

## Print টেমপ্লেট (স্ক্রিন নয়, কিন্তু ডিজাইন দরকার)

| # | টেমপ্লেট | কাগজ |
|---|---|---|
| P1 | Invoice | thermal ৫৮/৮০ মিমি ও A4 |
| P2 | Credit Note | A4 ও thermal |
| P3 | Collection রসিদ | thermal |
| P4 | Delivery Trip তালিকা | A4 |
| P5 | Retailer ledger | A4 |
| P6 | Purchase | A4 |
| P7 | Cash Book | A4 |

## সংখ্যা ও অগ্রাধিকার

- **মোট:** প্রায় ৮৭টি স্ক্রিন ও ৭টি print টেমপ্লেট।
- **সবচেয়ে ব্যবহৃত (আগে ডিজাইন ও বানাতে হবে):** F2 (Order), F3 (POS), G1 (Collection), L6 (Expense), L3 (Cash Book), C3 (Retailer বিস্তারিত), D2 (Product), E5 (Purchase), B1 (Dashboard)।
- **শুরুতে সহজ রাখা যায়:** Report (J), Import ইতিহাস (K8), Login ইতিহাস (K10)।

## পরবর্তী ধাপ (Phase 2)

| # | স্ক্রিন | ঠিকানা |
|---|---|---|
| W1 | পণ্যের তালিকা (login ছাড়া) | `/shop` |
| W2 | পণ্যের পাতা (login ছাড়া) | `/shop/products/{id}` |
| W3 | অনুরোধের তালিকা ও form (login ছাড়া) | `/shop/request` |
| W4 | ধন্যবাদ পাতা (login ছাড়া) | `/shop/request/done` |
| W5 | ওয়েবসাইট সেটিংস | `/settings/website` |

### অনুরোধ ও কোটেশন (spec 030)

| # | স্ক্রিন | URL | অনুমতি |
|---|---|---|---|
| W6 | অনুরোধের তালিকা | `/inbox` | `inbox.manage` |
| W7 | অনুরোধের বিস্তারিত | `/inbox/{id}` | `inbox.manage` |
| W8 | কোটেশনের তালিকা | `/quotations` | `quotation.view` |
| W9 | নতুন কোটেশন | `/quotations/create` | `quotation.create` |
| W10 | কোটেশনের বিস্তারিত ও print | `/quotations/{id}` | `quotation.view` |

### বাকির অনুমোদন (spec 031)

| # | স্ক্রিন | URL | অনুমতি |
|---|---|---|---|
| W11 | বাকি অনুমোদনের তালিকা | `/credit-approvals` | `credit.approve` (সব) বা `invoice.create` (শুধু নিজের) |
| W12 | ক্রেডিট লিমিটের নিয়ম | `/settings/credit` | `settings.manage` |

### বাকির তাগাদা (spec 032)

| # | স্ক্রিন | URL | অনুমতি |
|---|---|---|---|
| W13 | বাকির তাগাদা | `/reminders` | `reminder.send` |
| W14 | তাগাদার ইতিহাস | `/reminders/history` | `reminder.send` |
| W15 | তাগাদা ও SMS সেটিংস | `/settings/reminders` | `settings.manage` |
| W16 | চেকের খাতা | `/cheques` | `payment.view` অথবা `supplier_payment.view` |
| W17 | নতুন চেক | `/cheques/create` | `payment.create` অথবা `supplier_payment.create` |
| W18 | ব্যাংকের হিসাব মেলানো | `/bank-reconciliation` | `account.reconcile` |
| W19 | Statement তোলা | `/bank-reconciliation/upload` | `account.reconcile` |
