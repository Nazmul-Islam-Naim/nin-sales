# Test report: 023 Cash book and day-end cash count

Spec: [023-cash-book-and-cash-count.md](../specs/023-cash-book-and-cash-count.md) · Date: 2027-01-01 · App: http://127.0.0.1:8791 (1366px ও 375px), আলাদা সাময়িক MySQL database (DemoSeeder), `accountant@example.com` ও `sales@example.com` · automated: `tests/Feature/CashBookTest.php` ১৩টা, পুরো suite ৫৭১টা

| # | case | steps | expected | result |
|---|---|---|---|---|
| 1 | আজকের বই | Cash অ্যাকাউন্ট | ২১১,৫৬৫ + ৭,২৭১ − ৩৫,১২০ = ১৮৩,৭১৬, শেষ সারিও একই | pass |
| 2 | বাতিলও দেখান | টিক দিলে | বাতিল `OWN-000001` আসে, মোট বদলায় না | pass |
| 3 | গণনা, কম টাকা | নোট ছাড়া F2 | নোট চায় | pass |
| 4 | গণনা সেভ | নোটসহ, double click | ইতিহাসে একটাই সারি | pass |
| 5 | প্রিন্ট | A4 পাতা | screen-এর একই মোট | pass |
| 6 | অনুমতি | sales user, দুটি URL | 403 | pass |
| 7 | 375px | দুটি পাতা | অনুভূমিক scroll নেই | pass |

## যা ঠিক করা হয়েছে
- মাসে ৫,০০০ সারিতে পাতা ১.৪১ সেকেন্ড নিচ্ছিল। টাকা আদায়ের source হালকা query-তে নেওয়ায় এখন ০.৪২ সেকেন্ড (sqlite test-এ মাপা)।
- suite-এ `DeliveriesTest`-এর একটা পরীক্ষা মাঝে মাঝে ফেল করত, কারণ সেটা random সংখ্যার ভেতর "261" পেয়ে যেত। এখন `261.00` খোঁজে।

## পরীক্ষা হয়নি
আসল printer; আসল parallel request; dark mode।

---

# দৃশ্যমান browser-এ পুনঃপরীক্ষা: 2027-01-02, দুপুর

- **Spec:** [023](../specs/023-cash-book-and-cash-count.md)
- **App URL:** http://127.0.0.1:8010, database `nin_sales_demo`
- **User:** demo (Super Admin), bookonly (শুধু `account.view`), countonly (শুধু `account.cash_count`), counter, nosalary
- **Browser:** আলাদা Playwright script, দৃশ্যমান Chrome (session-এর Playwright MCP তখনো headless ছিল)
- **ফল:** ২০টার ২০টা pass, একটা বার্তা ঠিক করার পর

| # | case | expected | result | note |
|---|---|---|---|---|
| 1a | আজকের Cash বই | প্রতিটা row-এর ব্যালেন্স, মোট ও শেষ ব্যালেন্স মেলে | pass | `AccountBalance`-এর সাথেও মেলে |
| 1b | পুরো সময়, দুই account | একই | pass | |
| T | Account-এ account-এ transfer | দুই বইতেই আসে, মোট মেলে | pass | `TRF-000001`, `TRF-000002` |
| 2 | বাতিলও দেখান | বাতিল row লেবেলসহ আসে, মোট একই | pass | |
| 3 | শুরুর ব্যালেন্স | আগের দিন পর্যন্ত ব্যালেন্স | pass | ০ ও ৳৫০০, দুভাবেই |
| 4 | `salary.view` ছাড়া | নাম, SAL নম্বর ও link নেই, print-এও নয় | pass | |
| 5 | প্রতিটা row-এর link | খোলে | pass | ২৬টা row |
| 6a | খালি, ঋণাত্মক, অক্ষর, ৩ দশমিক, ভবিষ্যতের তারিখ | আটকায় | pass | |
| 6b | একই দিনে দ্বিতীয় গণনা | আটকায় | pass | |
| 7 | ৳৪২.৫০ কম | নোট চায়, double click-এ একটাই row, audit হয় | pass | |
| 7b | পুরো মিলে গেছে | নোট লাগে না, audit হয় না | pass | |
| 7c/8 | বেশি আছে, অন্য account | save হয়, কোনো ব্যালেন্স বদলায় না | pass | |
| 9 | edit বা delete | নেই, route শুধু GET | pass | |
| C | গণনার পর পুরোনো তারিখে entry | save করা গণনা একই থাকে | pass | |
| 12 | Print | screen-এর একই মোট ও row, গণনা, নোট, স্বাক্ষর | pass | |
| 13 | অনুমতি | 403, menu ও বোতাম নেই | pass | |
| L12 | গণনার filter | ঠিক row | pass | |
| E | উল্টো তারিখ, খালি দিন, অজানা account | বার্তা, 404 | pass | |
| E2 | তারিখ খালি | "সঠিক তারিখ দিন" | pass | প্রথমে ভুল বার্তা আসত, নিচে দেখুন |
| 15 | Dark mode ও 375px | পড়া যায়, পাশে সরে না | pass | |

একই দিনের গণনা ২০ জন একসাথে save, আলাদা অস্থায়ী MySQL 8.4 database-এ, ৩ বার: প্রতিবার ১টা save, ১৯টা "আগেই হয়েছে", audit-ও ১টা।

## যা ঠিক করা হয়েছে

- Cash book-এ তারিখ খালি করলে "শুরুর তারিখ শেষ তারিখের পরে হতে পারে না" আসত। এখন "সঠিক তারিখ দিন" আসে (`resources/views/livewire/cash-book/index.blade.php`)। `CashBookTest`-এ যাচাই যোগ হয়েছে।
- পুরো suite: ৬৬১টার ৬৬১টা pass।

## পরীক্ষা হয়নি

- আসল printer, আর A4 printer profile বদলে print (automated test-এ আছে)।
- ৫,০০০ row-এর গতি ও ১০০ row-এর পরের পাতা browser-এ (automated test-এ আছে)।
