# Test report: 004 User management

Spec: [004](../specs/004-user-management.md) | Date: 2026-12-14 | App: http://localhost:8099 (SQLite) | Browser: Playwright Chromium | PHPUnit: ৬৭টা pass

| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | Validation (AC 2) | খালি form সংরক্ষণ | নাম, ইমেইল, ফোন inline error | pass | **fix:** ইমেইল/ফোন বার্তা ইংরেজি ছিল |
| 2 | Duplicate (AC 2) | `admin@example.test` দিয়ে | "ইমেইল আগেই ব্যবহৃত হয়েছে।" | pass | |
| 3 | User তৈরি (AC 1) | নাম, ইমেইল, `+8801711223344`, Sales role | তৈরি, temp password একবার, কপি বোতাম | pass | ফোন `01711223344` হয়ে সংরক্ষিত |
| 4 | Password একবারই | "হয়েছে" চাপা | HTML-এ আর নেই | pass | |
| 5 | Forced change (AC 1) | নতুন user login, panel URL | সব `/account`-এ, sidebar নেই, ভুল current আটকায়, সঠিকে flag মোছে | pass | curl |
| 6 | সীমিত অ্যাক্সেস (AC 11) | Sales হিসেবে `/roles`, `/users` | 403, menu-তে নেই | pass | |
| 7 | নিষ্ক্রিয় dialog (AC 4) | কারণ ছাড়া, তারপর কারণসহ | "অনুগ্রহ করে একটি কারণ লিখুন।", তারপর নিষ্ক্রিয় | pass | **fix:** dialog খুলতই না (Blade `@js` component attribute-এ) |
| 8 | Session কাটা (AC 4) | নিষ্ক্রিয়ের পর পুরনো session, নতুন login | `/login`, generic বার্তা, `inactive` log, session ০ | pass | |
| 9 | সক্রিয় করা (AC 5) | আবার সক্রিয় করুন | login ফেরে | pass | |
| 10 | Self row (AC 6) | Admin-এর row | শুধু "সম্পাদনা" | pass | |
| 11 | Reset (AC 9) | রিসেট, বন্ধ করা | temp password একবার, বন্ধে HTML ও Livewire snapshot থেকে মুছে যায় | pass | |
| 12 | লগ/DB leak (AC 9) | storage/logs ও sqlite grep | ০ hit; `password_reset` event; flag `true` | pass | |
| 13 | Phone ৩৭৫px | `/users` | পাতা scroll নেই, table ভিতরে scroll | pass | `004-users-phone.png`; email মাঝ-শব্দে ভাঙে (দৃশ্যগত) |
| 14 | Edit পাতায় role বদল | — | — | **not run** | backend test-এ pass |
| 15 | Super Admin flag toggle | — | — | **not run** | backend test-এ pass |

## Fixes made
1. `app/Livewire/Users/Index.php` ও view: `open()` client থেকে নাম নিত এবং Blade-এ `@js()` component tag-এর attribute-এ কম্পাইল হত না, ফলে deactivate/reset dialog খুলতই না (JS SyntaxError)। এখন server `find($id)`-এ নাম নেয়।
2. `lang/{bn,en}/validation.php`: `required_without`, `required_with`, `regex`, `string`, `boolean`, `array`, `exists` ও attribute নাম (email, phone, role_ids, reason)।

## Open
- Email মাঝ-শব্দে ভেঙে পড়ে ছোট পর্দায় (`break-all` বদলে `break-words`/`break-anywhere` ভালো)।
- Edit-এ "active" toggle শুধু দেখানো, বদলানো যায় না।
