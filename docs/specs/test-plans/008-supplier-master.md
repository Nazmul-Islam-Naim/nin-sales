# Test plan: 008 Supplier master

Contract v1। Backend: `tests/Feature/SuppliersTest.php` (13)। UI: `tests/Feature/SuppliersUiTest.php` (নতুন, Livewire component)।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | code `S-000001`, ক্রমিক; case-insensitive trimmed duplicate নাম | unit | backend | SuppliersTest |
| 2 | শুধু opening due, ঋণাত্মক = advance | unit | backend | SuppliersTest |
| 3 | fake source (5000, 2000, 500) ও sign convention | unit | backend | SuppliersTest |
| 4 | list query সংখ্যা constant | API | backend | SuppliersTest |
| 5 | opening due-তে reason, একই transaction-এ audit | unit + component | backend+frontend | SuppliersTest + SuppliersUiTest (reason ছাড়া error) |
| 6 | activity থাকলে delete নিষেধ, deactivate চলে, picker, soft delete | unit | backend | SuppliersTest |
| 7 | similar name সতর্কতা, তবু সংরক্ষণ | unit + component | backend+frontend | SuppliersTest + SuppliersUiTest (chip) |
| 8 | advance/due icon + লেখা | component | frontend | SuppliersUiTest (HTML-এ লেখা) + manual |
| 9 | অনুমতি ছাড়া 403, menu নেই | API + component | backend+frontend | SuppliersTest + SuppliersUiTest (nav) |
| — | ledger closing = balance, void লুকানো | unit | backend | SuppliersTest |
| — | সব source-এ entries() | unit | backend | SuppliersTest |
| — | guest redirect, write-এ `supplier.update` | API | backend | SuppliersTest |
| — | Index, Form (create ও edit), Show row সহ render | component | frontend | SuppliersUiTest |

## Not tested
- ledger-এর document link (এখনো কোনো source route নেই)।
- Responsive/visual (শুধু `manual-test`)।
- MySQL-নির্দিষ্ট index ব্যবহার (test SQLite-এ)।
