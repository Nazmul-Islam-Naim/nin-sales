# Test report: 005 Audit log

Date: 2026-12-14 · 1440px ও 375px · `php artisan test`: 85 pass

## Browser: pass
- Activity পাতা: বাংলা label, ফিল্টার, `?action=user.*` URL-এ থাকে ও reload-এ টিকে
- Row বিস্তারিত: আগের/নতুন মান পাশাপাশি, `−`/`+` ও রঙ
- Login ইতিহাস: ফল, ঘটনা, IP, browser; console error নেই
- Sales user: `/audit-log` ও `/audit-log/logins` → 403, menu-তে নেই
- 375px: দুই পাতায় অনুভূমিক scroll নেই (scrollWidth 360)

## Bugs found and fixed
1. `/audit-log` row সহ 500 (view `changes()` ডাকছিল, accessor ছিল) → view ঠিক, regression test
2. বাংলা মোডে action label raw key দেখাত (flat dotted lang key) → array lookup

## Not run
- আসল hosting-এ গতি; Lighthouse

Screenshots: 005-activity.png, 005-activity-detail.png, 005-logins.png, 005-activity-375.png
