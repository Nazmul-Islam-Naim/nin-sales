# Test plan: 001 Project foundation

Contract v1। Auth নেই, তাই "unauthenticated/wrong role" প্রযোজ্য নয়।

| # | criterion | level | layer | test file (planned) |
|---|---|---|---|---|
| 1 | build ও serve ত্রুটিহীন | manual/CLI | — | (`npm run build`, `artisan serve` smoke, manual-test) |
| 2 | `/` shell দেখায় | API (200, view, layout markers) + manual | backend/frontend | tests/Feature/FoundationTest.php, manual-test |
| 3 | Language switch ও অঙ্ক | API (cookie, 422, bn/en digits, html lang) + unit | backend | tests/Feature/FoundationTest.php, tests/Unit/NumericTest.php |
| 4 | Dark/density persist | manual (localStorage, browser) | frontend | manual-test |
| 5 | `/dev/components` সব component | API (200 local, 404 non-local, component markers) | backend/frontend | tests/Feature/DevComponentsTest.php |
| 6 | `/health` | API (200 ok, 503 db/storage fail) | backend | tests/Feature/FoundationTest.php |
| 7 | `backup:run` | API/command (files, prune, failure flag) | backend | tests/Feature/FoundationTest.php |
| 8 | deploy notes | manual (hosting dry run) | — | বাইরে |
| 9 | কীবোর্ড shortcut, focus ring | manual | frontend | manual-test |
| 10 | Lighthouse a11y ≥ 90 | manual | frontend | manual-test |

Skill: backend-testing (backend), frontend-testing (component markup)।

## Not tested
- 8: আসল hosting দরকার, user করবেন।
- 1, 4, 9, 10: browser আচরণ; `manual-test` কভার করবে।
- `mysqldump` পথ: local-এ MySQL চালু নেই।
