# Test plan: 007 Retailer master

Contract v1। Backend: `tests/Feature/RetailersTest.php` (15)। UI: `tests/Feature/RetailersUiTest.php` (নতুন, Livewire component)।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | কোড R-000001, phone normalise, duplicate phone | unit | backend | RetailersTest |
| 2 | opening due only, advance, limit 0 ও due>0 over_limit | unit | backend | RetailersTest |
| 3 | fake source (1000, 400, 100) | unit | backend | RetailersTest |
| 4 | list query সংখ্যা constant | API | backend | RetailersTest |
| 5 | credit limit permission, forged অনুরোধ, audit | unit + component | backend+frontend | RetailersTest + RetailersUiTest (read-only input, forged value উপেক্ষা) |
| 6 | opening due-তে reason, একই transaction-এ audit | unit + component | backend+frontend | RetailersTest + RetailersUiTest (reason ছাড়া error) |
| 7 | activity থাকলে delete নিষেধ, deactivate চলে, picker | unit | backend | RetailersTest |
| 8 | ব্যবহৃত area মোছা যায় না | unit | backend | RetailersTest |
| 9 | over-limit/advance icon + লেখা | component | frontend | RetailersUiTest (HTML-এ লেখা) + manual |
| 10 | অনুমতি ছাড়া 403, menu নেই | API | backend | RetailersTest + RetailersUiTest (menu) |
| 11 | একই নাম+area সতর্কতা, তবু সংরক্ষণ | unit + component | backend+frontend | RetailersTest + RetailersUiTest (chip) |
| — | ledger closing = balance, void লুকানো | unit | backend | RetailersTest |
| — | সব source-এ entries() | unit | backend | RetailersTest |
| — | অজানা id 404, guest redirect | API | backend | RetailersTest |

## Not tested
- ledger-এর document link (এখনো কোনো source route নেই)।
- Responsive/visual (শুধু `manual-test`)।
- MySQL-নির্দিষ্ট index ব্যবহার (test SQLite-এ)।
