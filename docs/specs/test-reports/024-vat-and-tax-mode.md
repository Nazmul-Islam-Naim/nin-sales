# Test report: 024 VAT and tax mode

Spec: [024-vat-and-tax-mode.md](../specs/024-vat-and-tax-mode.md) · Date: 2027-01-01 · App: http://127.0.0.1:8791 (1366px ও 375px), আলাদা সাময়িক MySQL database (DemoSeeder), admin, manager, accountant ও sales user · automated: `tests/Feature/VatTest.php` ২৯টা, সব spec মিলিয়ে ৬৫০টা, সবগুলো পাস

| # | case | expected | result |
|---|---|---|---|
| 1 | নিবন্ধিত মোড চালু | BIN লাগে, নিশ্চিত করার dialog আসে | pass |
| 2 | POS, ৩টি cart × ২ রকম দাম (ভ্যাট আলাদা / ভেতরে), ছাড়সহ | browser-এর ভ্যাট ও মোট = সেভ হওয়া ইনভয়েস, পয়সা পর্যন্ত | pass |
| 3 | ক্রয় form | ১৫% প্রস্তাব, হাতে ১৪.৫০ দিলে মোট ১১৪.৫০ | pass |
| 4 | প্রিন্ট ৮০ মিমি ও A4 | BIN, লাইন ধরে ভ্যাট, মোট, খসড়া লেখা | pass |
| 5 | ভ্যাট রিপোর্ট | ৬টি ইনভয়েসের ভ্যাটের যোগফল ৪১০.০৯ | pass |
| 6 | একসাথে ২০টি বিক্রি, ১০টি process, MySQL | সব সফল, নম্বরে ফাঁক নেই | fail, ঠিক করার পর pass |
| 7 | manager ও sales, `/settings/vat` | 403 | pass |
| 8 | 375px, ৭টি পাতা | অনুভূমিক scroll নেই, console error নেই | pass |

## পাওয়া bug
একসাথে বিক্রি করলে MySQL deadlock হয়ে ২০টির ১১টি ব্যর্থ হচ্ছিল। এটি spec 024-এর আগে থেকেই ছিল; test sqlite-এ চলে বলে ধরা পড়েনি। কারণ: প্রতিবার নম্বর নেওয়ার আগে `insertOrIgnore`। এখন সারি না থাকলেই শুধু তা চলে (ইনভয়েস, ক্রয়, রিটেইলার, সরবরাহকারী ও ট্রান্সফারের নম্বর)। সমান্তরাল পরীক্ষা শুধু ইনভয়েসে চালানো হয়েছে।

## সিদ্ধান্ত
- ছাড়ের ভাগের বাকি পয়সা শেষ লাইনে যায়। তাতে শেষ লাইনের ভাগ ঋণাত্মক বা লাইনের চেয়ে বড় হলে চলমান যোগফল ধরে ভাগ হয়।
- নতুন column: `purchases.vat_mode_snapshot`, `supplier_returns.vat_total`, `supplier_return_items.vat_amount`। এগুলো ছাড়া ইনপুট ভ্যাট ঠিকভাবে বাদ দেওয়া যেত না।
- ক্যাটাগরি মোছার কোনো পথ রাখা হয়নি, শুধু নিষ্ক্রিয় করা যায়।
- রিপোর্ট (J12) মাসের বদলে তারিখের সীমা নেয়; শুরুতে চলতি মাস।
- টার্নওভার কর আজকের হারে হিসাব হয়, হারের ইতিহাস রাখা হয় না।

## পরীক্ষা হয়নি
আসল প্রিন্টার; dark mode চোখে দেখা; ভ্যাটের হার, নিয়ম ও মূসক বিন্যাস (পরামর্শকের কাজ)।

---

# দৃশ্যমান browser-এ পুনঃপরীক্ষা: 2027-01-02, বিকেল

- **Spec:** [024](../specs/024-vat-and-tax-mode.md)
- **App URL:** http://127.0.0.1:8010, database `nin_sales_demo`
- **User:** demo (Super Admin), accountant (`settings.vat` আছে), counter, cashier
- **Browser:** আলাদা Playwright script, দৃশ্যমান Chrome (session-এর Playwright MCP তখনো headless ছিল)
- **ফল:** browser-এ ২৪টার ২৪টা pass। Case 1-এর ত্রুটি ঠিক করে automated test দিয়ে দেখা, case 20 MySQL-এ parallel script দিয়ে

| # | case | expected | result | note |
|---|---|---|---|---|
| 1 | VAT কখনো চালু হয়নি | কোথাও VAT-এর কথা নেই | pass (ঠিক করার পর) | শুধু automated test, demo-তে এখন VAT-সহ invoice আছে |
| 1b | চালু করে আবার বন্ধ | নতুন পর্দা পরিষ্কার, পুরোনো invoice-এ VAT থাকে | pass | `/reports/vat` তখন 404 |
| 2 | ভবিষ্যতের rate | আজ লাগে না | pass | |
| 3a/4/5 | VAT আলাদা, ৳১০ ছাড় | VAT ৯৪.৬৭, মোট ১,০০৯.৬৭ | pass | `INV-2026-2027-000001` |
| 3b | দামের ভেতরে VAT | VAT ৮৭.১৪, মোট ৯১৫ | pass | `INV-2026-2027-000002` |
| 6 | Rate বদল | আগের invoice একই থাকে | pass | |
| 7 | ৩ বারে পুরো ফেরত | VAT-এর যোগফল মূলের সমান | pass | ৩৪.৮৭ + ৩৪.৮৭ + ১৩.৯৫ = ৮৩.৬৯ |
| 8 | অর্থবছরের নম্বর | `INV-2026-2027-` | pass | |
| 9 | ভুল BIN | আটকায়, বাংলা বার্তা | pass | |
| 10 | টার্নওভার মোড | কাগজে VAT নেই, report-এ ৪% | pass | ৳৪৭০-এ ৳১৮.৮০ |
| 11a | নিবন্ধিত মোডে ক্রয় | VAT বাকিতে যোগ, গড় দামে নয় | pass | VAT ৪২ থেকে ৪০ করা যায় |
| 11b | টার্নওভার মোডে ক্রয় | VAT গড় দামে যোগ | pass | |
| 11c | ক্রয় বাতিল | Stock ফেরে, গড় দাম আবার হিসাব হয় | pass | ৬৬.৭২, নিচে দেখুন |
| 12 | পণ্যের VAT category বদল | Audit হয় | pass | |
| 12/14 | মোড ও settings বদল | জিজ্ঞেস করে, audit হয় | pass | |
| 13 | Category ও rate | Edit বা delete route নেই | pass | |
| 15 | Invoice print | দুই BIN, VAT, মোট, খসড়া লেখা; লাভ বা খরচ নেই | pass | |
| 15b | Credit note print | মূসক ৬.৭, BIN, খসড়া | pass | |
| 16a | VAT report | বিক্রি ৯৮.১২, ক্রয় ৪০, দিতে হবে ৫৮.১২ | pass | এক মাসে দুই মোড |
| 16b | বাতিল invoice | Report থেকে বাদ যায় | pass | |
| 17 | অনুমতি | accountant ঢোকে, counter ও cashier 403 | pass | |
| 20 | ২০টা invoice একসাথে, নতুন ও চলতি অর্থবছরে | সব সফল, ফাঁক নেই | pass | ২ × ২০, আলাদা temp MySQL database |
| K3, K3b | Category ও rate-এর নিয়ম, নিষ্ক্রিয় category | ভুল আটকায়, নিষ্ক্রিয়টা আসে না | pass | ২টা case |
| R | Retailer-এর BIN | ভুল আটকায়, ঠিকটা save হয় | pass | |
| M | Dark ও 375px | ভাঙে না | pass | |

## যা ঠিক করা হয়েছে

- VAT কখনো চালু না হলেও লাভ-ক্ষতি report-এ "ইনভয়েস (ভ্যাট ছাড়া)", আর বিক্রির দুই report-এ VAT-এর নোট বা কলাম আসত। এখন VAT চালু থাকলে বা কোনো invoice-এ VAT থাকলে তবেই আসে (`TaxSettings::everUsed()`)।
- নতুন test: `VatTest::test_reports_mention_vat_only_once_it_has_been_used`। পুরো suite: 662 passed।

## জেনে রাখুন

- ক্রয় বাতিলের পর গড় দাম শুরুর stock আর টিকে থাকা ক্রয় থেকে আবার হিসাব হয়, মাঝের বিক্রি ধরা হয় না (spec 018-এর নিয়ম)। তাই মাঝে বিক্রি থাকলে দাম হুবহু আগেরটায় ফেরে না: এখানে ৬৬.৬৮ ছিল, হয়েছে ৬৬.৭২।
- সব মোড বন্ধ থাকলে VAT report খোলে না, আগের মাসেরও নয়। Spec-এ এমনই বলা আছে।

## পরীক্ষা হয়নি

- আসল printer। VAT-এর rate, নিয়ম আর Mushak-এর ছক আইন অনুযায়ী ঠিক কি না, তা consultant দেখবেন।
