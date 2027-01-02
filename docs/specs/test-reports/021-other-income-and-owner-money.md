# Test report: 021 Other income and owner money

Spec: [021-other-income-and-owner-money.md](../specs/021-other-income-and-owner-money.md) · Date: 2027-01-01 · App: http://127.0.0.1:8791 (1366px ও 375px), আলাদা সাময়িক MySQL database (DemoSeeder), `accountant@example.com` ও `manager@example.com` · automated: `tests/Feature/OtherMoneyTest.php` ১৯টা, পুরো suite ৫৫৮টা pass

| # | case | steps | expected | result |
|---|---|---|---|---|
| 1 | আয় যোগ | F2 দিয়ে সেভ | `INC-000001`, মোট ৫০০ | pass |
| 2 | বেশি উত্তোলন | ব্যালেন্সের বেশি টাকা | লাল সতর্কতা | pass |
| 3 | উত্তোলন সেভ | double click | একটাই `OWN-000001` | pass |
| 4 | বাতিল | কারণসহ | কাটা দাগ, কারণ, নাম, সময়; মোট থেকে বাদ | pass |
| 5 | অনুমতি | manager, `/owner-money` | 403 | pass |
| 6 | 375px | দুটি তালিকা | অনুভূমিক scroll নেই | pass |

## জানা দরকার
Manager-এর default role থেকে `income.manage` বাদ গেছে (spec অনুযায়ী)। আগে তৈরি database-এ role নিজে বদলায় না, রোল পাতা থেকে তুলে নিতে হবে।

## পরীক্ষা হয়নি
আসল parallel request; dark mode।

---

# দৃশ্যমান browser-এ পুনঃপরীক্ষা: 2027-01-02, দুপুর

- **Spec:** [021](../specs/021-other-income-and-owner-money.md)
- **App URL:** http://127.0.0.1:8010, database `nin_sales_demo`
- **User:** demo (Super Admin), income (শুধু income), owner (শুধু owner), counter
- **Browser:** আলাদা Playwright script, দৃশ্যমান Chrome (session-এর Playwright MCP তখনো headless ছিল)
- **ফল:** ১৭টার ১৭টা pass

| # | case | expected | result | note |
|---|---|---|---|---|
| 1 | অন্য আয় ৳৫০০ | নম্বর, balance ও audit | pass | `INC-000001`, ১,৯৪২.৫০ → ২,৪৪২.৫০ |
| 2a | মূলধন ৳৫,০০০ | balance বাড়ে, audit-এ account ও টাকা | pass | `OWN-000001` |
| 2b | উত্তোলন ৳২,০০০, double click | একটাই entry | pass | `OWN-000002` |
| 3 | খালি, ভুল টাকা, ভবিষ্যতের তারিখ | আটকায় | pass | |
| 3b/10 | পুরোনো তারিখ, double click | সতর্ক করে, একটাই save হয় | pass | `INC-000002` |
| 3c | নিষ্ক্রিয় account | আটকায় | pass | |
| 4 | balance-এর বেশি উত্তোলন ৳৯৯,৯৯৯ | সতর্ক করে, তবু save হয় | pass | `OWN-000003`, পরে বাতিল |
| 5 | মালিকের entry বাতিল | কারণ লাগে, balance ফেরে, দ্বিতীয়বার হয় না | pass | |
| 5b | তালিকার মোট | বাতিল entry বাদ | pass | |
| 5c | আয় বাতিল | একই নিয়ম | pass | `INC-000002` |
| 6 | edit বা delete | নেই | pass | |
| 7 | আয়ের মোটে মালিকের টাকা | আসে না | pass | |
| 7b | লাভের দুই report | অন্য আয় আসে, মালিকের টাকায় অঙ্ক বদলায় না | pass | প্রথমবার fail: script ভুল করে ২০২৬-এর বাতিল আয়ও এ মাসে খুঁজছিল। `OWN-000004` দিয়ে আগে-পরে মিলিয়ে আবার দেখা |
| 8 | অনুমতি | income, owner শুধু নিজের পাতা, counter কোনোটাই নয় | pass | 403, menu-তেও নেই |
| 11 | তালিকার filter | ঠিক row | pass | |
| 12 | Cash book | দুই ধরনের entry-ই আছে | pass | |
| 15 | Dark mode ও 375px | পড়া যায়, পাশে সরে না | pass | |

## যা ঠিক করা হয়েছে

**একসাথে প্রথম নম্বর নিতে গেলে deadlock।** কোনো ধরনের একেবারে প্রথম entry-তে, বা নতুন অর্থবছরের প্রথম invoice-এ, counter row তখনো থাকে না। MySQL-এ `INSERT IGNORE` তখন shared lock দেয়, এরপর `lockForUpdate`-এ সবাই একে অন্যের জন্য আটকে যায়।

- সমাধান: `insertOrIgnore`-এর বদলে `upsert`, যা শুরুতেই exclusive lock নেয়। পুরোনো নম্বর বদলায় না।
- ফাইল: `NumberAllocator`, `PurchaseNumbers`, `SupplierService`, `RetailerService`, `TransferService`।
- আলাদা অস্থায়ী MySQL 8.4 database-এ, ২০টা একসাথে: আগে ২টা সফল, ১৮টা deadlock। পরে ২০টাই সফল, নম্বরে ফাঁক নেই।
- ১০টা আয় ও ১০টা মালিকের entry একসাথে: ২০টাই সফল।
- নতুন test: `tests/Feature/NumberCountersTest.php`। SQLite-এ deadlock ধরা যায় না, তাই এটা শুধু `INSERT IGNORE` ফিরে আসা ঠেকায়।
- পুরো suite: ৬৬০টার ৬৬০টা pass।

## পরীক্ষা হয়নি

- Supplier, retailer ও transfer service আলাদা করে একসাথে চালানো (একই সমাধান, counter table ধরে দেখা)।
