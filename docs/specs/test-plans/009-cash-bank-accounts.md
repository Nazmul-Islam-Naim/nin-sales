# Test plan: 009 Cash and bank accounts

Contract v2। Backend: `tests/Feature/AccountsTest.php` (17)। UI: `tests/Feature/AccountsUiTest.php` (নতুন, Livewire component)।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | একটিই default Cash seed; মোছা/নিষ্ক্রিয়/default খোলা যায় না | unit | backend | AccountsTest |
| 2 | bank তৈরি (opening + date), নাম unique | unit | backend | AccountsTest |
| 3 | opening-ই balance; fake source in 1000 / out 400 | unit | backend | AccountsTest |
| 4 | Cash→Bank 500, মোট অপরিবর্তিত | unit | backend | AccountsTest |
| 5 | from==to, শূন্য/ঋণাত্মক amount, inactive reject | unit | backend | AccountsTest |
| 6 | ঋণাত্মক origin-এ সতর্কতা, তবু সংরক্ষণ | unit + component | backend+frontend | AccountsTest + AccountsUiTest (chip, role="status") |
| 7 | void বাদ পড়ে, কারণ দেখায়, দুবার void নয়, edit/delete নেই | unit + component | backend+frontend | AccountsTest (route ও method স্ক্যান) + AccountsUiTest (void সারিতে বোতাম নেই) |
| 8 | opening বদলে reason, audit একই transaction, rollback | unit + component | backend+frontend | AccountsTest + AccountsUiTest (reason ছাড়া error) |
| 9 | activity থাকলে delete বন্ধ, deactivate চলে, picker থেকে বাদ | unit | backend | AccountsTest |
| 10 | ঋণাত্মক balance icon + লেখা | component | frontend | AccountsUiTest (HTML-এ লেখা) + manual |
| 11 | অনুমতি ছাড়া 403, menu নেই | API + component | backend+frontend | AccountsTest + AccountsUiTest (nav) |
| — | history closing = balance; প্রতিটি source-এ entries() | unit | backend | AccountsTest |
| — | Index, Form (create ও edit), Show, Transfers row সহ render | component | frontend | AccountsUiTest |
| — | বিদ্যমান `/account` ("আমার অ্যাকাউন্ট") ও nav item অক্ষত | API | frontend | AccountsUiTest |

## Not tested
- Responsive/visual (শুধু `manual-test`)।
- MySQL-এর `from <> to` CHECK constraint (test SQLite-এ, service যাচাই করে)।
- Cash Book ও day-end count (spec 023)।
