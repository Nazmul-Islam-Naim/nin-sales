# Test plan: 015 Print and printer profiles

Contract v1। Backend: `tests/Feature/PrintingTest.php` (20)। UI: `tests/Feature/PrintingUiTest.php` (test-writer)।

| # | criterion | level | layer | test file |
|---|---|---|---|---|
| 1 | mm80/mm58/custom/a4 প্রোফাইলে print পাতার CSS-এ `@page` আকার, font size ও margin | service + rendered HTML | backend-testing | PrintingTest |
| 2 | ঠিক একটি ডিফল্ট; ডিফল্ট বা শেষ প্রোফাইল মোছা বাতিল | service + component | backend-testing, frontend-testing | PrintingTest, PrintingUiTest |
| 3 | প্রথম প্রিন্টে `print_count=1`, `copy_no=1`, `is_reprint=false`; দ্বিতীয়টিতে 2/true ও "REPRINT" | service + route | backend-testing | PrintingTest |
| 4 | test print কিছু গোনে না, audit লেখে না | route | backend-testing | PrintingTest |
| 5 | print view ও HTML-এ cost, profit, অভ্যন্তরীণ field নেই | service + rendered HTML | backend-testing | PrintingTest |
| 6 | `visible_fields`-এ না থাকা field দেখা যায় না | service + component | backend-testing, frontend-testing | PrintingTest, PrintingUiTest |
| 7 | Bangla ফন্ট লোড হয়ে তারপর `window.print()` | manual | manual-test | — |
| 8 | print বোতাম শুধু `invoice.print` থাকা user-এর; document view অনুমতি ছাড়া 403 | route + component | backend-testing, frontend-testing | PrintingTest, PrintingUiTest |
| 9 | লোগো আপলোড (spec 025-এ আগেই আছে) | — | — | spec 025 |
| 10 | `settings.printer` ছাড়া 403 ও menu নেই | route + component | backend-testing, frontend-testing | PrintingTest, PrintingUiTest |
| 11 | K4 পাতা: তালিকা, তৈরি/সম্পাদনা/মোছা, ডিফল্ট সুইচ, live preview, validation বার্তা | component | frontend-testing | PrintingUiTest |

## Not tested
- আসল থার্মাল 58/80 mm ও A4 প্রিন্টার (ম্যানুয়াল চেকলিস্ট, go-live-এর আগে)।
- `window.print()`-এর ঠিক সময় ও browser-এর margin অনুসরণ (শুধু `manual-test`)।
- VAT/BIN লাইন (spec 024), লোগো আপলোড (spec 025)।
