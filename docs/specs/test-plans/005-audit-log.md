# Test plan: 005 Audit log

Contract v1। Backend: `tests/Feature/AuditLogTest.php` (17), `AuditPagesWithRowsTest.php` (1)।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | transaction ছাড়া record() error | unit | backend | AuditLogTest |
| 2 | old/new diff শুধু বদলানো field | unit | backend | AuditLogTest |
| 3 | password/token field বাদ | unit | backend | AuditLogTest |
| 4 | insert-only (update/delete ব্যর্থ) | unit | backend | AuditLogTest |
| 5 | role/user call site audit row লেখে | API | backend | AuditLogTest |
| 6 | rollback হলে audit row-ও থাকে না | API | backend | AuditLogTest |
| 7 | /audit-log ও /logins permission ও 403 | API | backend | AuditLogTest |
| 8 | ফিল্টার (action, user, date, entity, text) | API | backend | AuditLogTest |
| 9 | row সহ পাতা render | component | frontend | AuditPagesWithRowsTest |
| 10 | ১ লাখ row-এ গতি | unit | backend | AuditLogTest (slow) |

## Not tested
- আসল hosting-এ ১ লাখ row-এর গতি (শুধু in-memory SQLite)।
- সরাসরি SQL দিয়ে log বদল (docs/deploy.md-এ লেখা)।
