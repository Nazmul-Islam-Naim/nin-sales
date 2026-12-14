# Test report: 001 Project foundation

Spec: [001](../specs/001-project-foundation.md) | Date: 2026-12-14 | App: http://localhost:8099 (`php artisan serve`, SQLite) | Browser: Playwright Chromium

| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | Shell দেখায় (AC 2) | `/` খোলা, 1440px | সাদা sidebar (248px), নীল `#2f5bd6`, active item-এ amber (`#e08a1e`) ৩px edge, ১২ nav item, topbar | pass | screenshot: `001-home.png` |
| 2 | Fonts | document.fonts | Fira Sans 400/500/600, Noto Sans Bengali load | pass | |
| 3 | Search shortcut (AC 9) | `/` চাপা | search input focus | pass | |
| 4 | Language switch (AC 3) | "বাংলা" click | `<html lang=bn>`, label ও title বাংলা, অঙ্ক বাংলা (`৳ ১২৫,০০০.৫০`) | pass | |
| 5 | Dark mode (AC 4) | toggle click, পাতা বদল ও reload | `data-mode=dark`, থাকে | pass | |
| 6 | Density (AC 4) | toggle click, পাতা বদল | `data-density=compact`, থাকে | pass | |
| 7 | `/dev/components` (AC 5) | খোলা | সব component | pass | |
| 8 | Modal ও `Esc` (AC 9) | "Open modal" click, `Esc` | dialog খোলে, `Esc`-এ বন্ধ | pass | |
| 9 | Phone 375px | resize, `/` | অনুভূমিক scroll নেই | pass | scrollWidth = clientWidth = 375; screenshot `001-phone-dark.png` |
| 10 | Contrast AA (AC 10, আংশিক) | সব text-এর contrast মাপা, light ও dark | ≥ 4.5:1 | pass | সর্বনিম্ন light ৪.৯৬, dark ৫.০৮ |
| 11 | Console | সব পাতা | error/warning নেই | pass | |
| 12 | Lighthouse a11y ≥ 90 (AC 10) | — | — | **not run** | Lighthouse tool নেই; contrast ও aria হাতে যাচাই |
| 13 | Hosting dry run (AC 8) | — | — | **not run** | আসল hosting লাগবে |

## Fixes made
কোনো app code বদলাতে হয়নি। Local `.env` sqlite ফাইল না থাকায় `/` 500 দিচ্ছিল; `database/database.sqlite` বানিয়ে `migrate` চালানো হয়েছে (code নয়, environment)।

## Open
- Lighthouse ও hosting dry run বাকি (user)।
- Nav-এর ১১টা item `#` (screen এখনো নেই), স্বাভাবিক।
