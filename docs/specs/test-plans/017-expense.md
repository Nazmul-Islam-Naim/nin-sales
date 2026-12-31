# Test plan 017 — Expense

Existing: `tests/Feature/ExpensesTest.php` (service and route level, criteria 1–12). New UI tests go to `tests/Feature/ExpensesUiTest.php` (Livewire component tests, `backend-testing`). Browser behaviour is checked by `manual-test`.

| # | criterion | level | layer | test file |
|---|---|---|---|---|
| 1–3 | numbering, balance, bad input, warnings | unit + component: form errors, red notice, old date | backend | ExpensesTest (done), ExpensesUiTest |
| 4 | receipt types and size | unit + component upload | backend | ExpensesTest (done), ExpensesUiTest; manual preview |
| 5 | download permission | API | backend | ExpensesTest (done) |
| 6 | void with reason | component dialog | backend | ExpensesTest (done), ExpensesUiTest |
| 7 | no edit or delete | unit | backend | ExpensesTest (done) |
| 8 | categories screen | component: add, rename, duplicate, deactivate, system category | backend | ExpensesUiTest |
| 9–11 | links, totals, rollback | unit | backend | ExpensesTest (done) |
| 12 | double submit | component: `save` twice | backend | ExpensesUiTest |
| 13 | 403, hidden menu and buttons, list filters and total | component | backend | ExpensesUiTest |

Not tested: real parallel requests.
