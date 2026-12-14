# Test report: 002 Authentication and login history

Spec: [002](../specs/002-authentication-login-history.md) | Date: 2026-12-14 | App: http://localhost:8099 (SQLite) | Browser: Playwright Chromium | PHPUnit: ৩২টা pass

| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | Guest redirect (AC 9) | logout অবস্থায় `/account` | `/login`-এ নিয়ে যায়, login-এর পর `/account`-এ ফেরে | pass | |
| 2 | Login পাতা | খোলা | identifier-এ autofocus, show/hide password, remember me, language switch | pass | |
| 3 | ভুল password (AC 2) | ভুল password submit | একই generic বার্তা, identifier ধরে রাখা, password খালি, `aria-invalid` | pass | |
| 4 | সঠিক login (AC 1) | সঠিক password | intended URL-এ, `login_logs`-এ সফল সারি | pass | |
| 5 | Password change ভুল (AC 7) | ভুল current + ছোট নতুন | দুই error | pass | **fix:** বার্তা ইংরেজি/অর্ধেক অনুবাদ ছিল |
| 6 | Password change সঠিক (AC 7) | সঠিক ফর্ম | toast, ঘর খালি, `password_changed` event | pass | |
| 7 | Preferences (AC 8) | `en` + `compact` সংরক্ষণ | ভাষা ও density বদলায়, localStorage-এর পুরনো মান মোছা | pass | **fix:** Alpine `try{}` expression |
| 8 | Logout + back (AC 5) | Sign out, Back | `/login`-এ থাকে, `logout` event | pass | |
| 9 | Lock (AC 3) | ৬ বার ভুল | ৫টা `unknown_user`, ৬ষ্ঠ `locked` | pass | `login_logs` দেখে |
| 10 | Phone ৩৭৫px | login পাতা | scroll নেই, বোতাম/ঘর পড়া যায় | pass | `002-login-phone.png` |
| 11 | Console | সব পাতা | error নেই (fix-এর পর) | pass | |
| 12 | ২ মিনিটের warning (AC 6) | — | সময়মতো দেখা | **not run** | শুরুতে `display:none` নিশ্চিত, সময় যাচাই হয়নি |

## Fixes made
1. `resources/views/account.blade.php`: `x-on:submit`-এ `try{}` expression অবৈধ ছিল (Alpine error, localStorage density মুছত না)। IIFE দিয়ে ঠিক।
2. `lang/{bn,en}/validation.php`: `current_password` বার্তা ও `attributes` (password, current_password, identifier, ...) যোগ।

## Open
- অজানা user-এ password hash যাচাই হয় না (সময়ের ছোট পার্থক্য)।
- Lock-এর ১৫ মিনিট প্রথম ব্যর্থতা থেকে গোনা হয়।
