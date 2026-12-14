# Test plan: 025 Settings and company profile

Contract v2। Backend: `tests/Feature/SettingsTest.php` (12), `GuestForbiddenPageTest.php` (1)।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | unknown key ও invalid value নাকচ, default | unit | backend | SettingsTest |
| 2 | প্রতি বদলে ১টা audit row, rollback, secret | unit | backend | SettingsTest |
| 3 | hub card ও 403 | API | backend+frontend | SettingsTest |
| 4 | company সংরক্ষণ (invoice দেখানো বাকি) | component | frontend | manual-test |
| 5 | logo যাচাই, re-encode, নাম, পুরনো ফাইল মোছা | unit | backend | SettingsTest + manual |
| 6 | BIN শর্ত ও যাচাই | unit | backend | SettingsTest |
| 7 | login limit throttle বদলায় | API | backend | SettingsTest + manual |
| 8 | warning days (spec 011/013/017) | — | — | বাকি |
| 9 | backup তালিকা, run, ব্যর্থতায় অর্ধেক ফাইল নেই | API | backend | SettingsTest + manual |
| 10 | download অনুমতি, audit, নাম যাচাই | API | backend | SettingsTest + manual |
| 11 | ব্যর্থ backup banner | component | backend | SettingsTest |
| 12 | crafted request ঠেকানো | API | backend | SettingsTest |
| — | guest forbidden URL 403 (500 নয়) | API | backend | GuestForbiddenPageTest |

## Not tested
- 4 (invoice-এ দেখানো): spec 015 অবিল্ট। 8: spec 011/013/017 অবিল্ট।
- Company ও Backup Livewire action-এর 403 আলাদা করে (route ও service স্তরে আছে)।
- Hosting-এ `mysqldump` পথ, `storage:link`।
