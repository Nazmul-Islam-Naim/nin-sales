# Test report: 003 Dynamic roles and permissions

Spec: [003](../specs/003-dynamic-roles-permissions.md) | Date: 2026-12-14 | App: http://localhost:8099 (SQLite) | Browser: Playwright Chromium | PHPUnit: ৫১টা pass

| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | Admin role তালিকা | Super Admin `/roles` | ৫ default role, permission ও user সংখ্যা, "ডিফল্ট রোল" চিহ্ন | pass | `003-roles-index.png` |
| 2 | Menu ছাঁকা (AC 4, 5) | Admin, Sales, Delivery login (curl + HTML) | Admin সব, Sales কম, Delivery শুধু dashboard/delivery/account | pass | |
| 3 | 403 (AC 4) | Sales `/roles`, `/roles/create`, `/roles/1`, `/roles/999` | 403 বাংলা বার্তা, stack trace নেই | pass | |
| 4 | Role grid | `/roles/2` | module বাংলা নামে, "স্পর্শকাতর" চিহ্ন, select-all/clear | pass | `003-role-edit.png` |
| 5 | Validation | নাম খালি, সংরক্ষণ | inline error | pass | **fix:** বার্তায় "name" অনুবাদ হয়নি |
| 6 | নতুন role | নাম + dashboard ও delivery module সব বাছা, সংরক্ষণ | toast, ৫টা permission DB-তে | pass | |
| 7 | Search | `role.manage` লিখে | শুধু ১টা permission দেখায় | pass | |
| 8 | Delete default (AC 8) | Sales মুছতে চাওয়া | "ডিফল্ট রোল মোছা যায় না।" | pass | |
| 9 | Delete অব্যবহৃত (AC 8) | Test Cashier মোছা | soft delete (trashed) | pass | |
| 10 | পরের request-এ কার্যকর (AC 6) | login থাকা Sales-এ `role.manage` দেওয়া, তারপর সরানো | re-login ছাড়া 403→200→403 | pass | |
| 11 | Admin read-only (AC 9) | `/roles/1` | সব checkbox ও নাম disabled, save নেই, ব্যাখ্যা | pass | |
| 12 | Phone ৩৭৫px | `/roles/3` | এক কলাম, scroll নেই | pass | `003-role-edit-phone.png` |
| 13 | Console | সব পাতা | error/warning নেই | pass | |
| 14 | "ব্যবহারে থাকা role মোছা" UI | Delivery মোছা | `roles.cannot_delete_in_use` | **not run** | backend test-এ pass |

## Fixes made
1. `roles.modules.*` key (দুই ভাষা) ও edit view: module নাম বাংলায়।
2. `lang/{bn,en}/validation.php`: `attributes.name`।

## Open
- Guest-এর 403-এ `errors.403` layout ভাঙতে পারে (এখন guest আগে `/login`-এ যায়)।
- Role name unique SQLite-এ case-sensitive।
- নতুন key পরে এলে default role চারটিতে হাতে tick করতে হবে।
