# Test report: 022 Staff and salary

Spec: [022-staff-and-salary.md](../specs/022-staff-and-salary.md) · Date: 2027-01-01 · App: http://127.0.0.1:8791 (1366px ও 375px), আলাদা সাময়িক MySQL database (DemoSeeder), `accountant@example.com` ও `manager@example.com` · automated: `tests/Feature/SalaryTest.php` ১২টা, পুরো suite ৫৫৮টা pass

| # | case | steps | expected | result |
|---|---|---|---|---|
| 1 | স্টাফ যোগ | নাম, পদবি, বেতন ২০,০০০ | তালিকায় আসে | pass |
| 2 | অগ্রিম ৫,০০০ | double click | একটাই `SAL-000001` | pass |
| 3 | বেতন ১৫,০০০, কর্তন ৫,০০০ | কর্তনে অ্যাকাউন্টের ঘর নেই | মেটানো বাকি ০ | pass |
| 4 | দ্বিতীয় বেতন | একই মাস | হলুদ সতর্কতা | pass |
| 5 | অনুমতি | manager, `/staff`, `/staff/1` | 403 | pass |
| 6 | 375px | চারটি পাতা | অনুভূমিক scroll নেই | pass |

## পরীক্ষা হয়নি
browser-এ এন্ট্রি ফেরানো (automated test-এ আছে); আসল parallel request; dark mode।

---

# দৃশ্যমান browser-এ পুনঃপরীক্ষা: 2027-01-02, দুপুর

- **Spec:** [022](../specs/022-staff-and-salary.md)
- **App URL:** http://127.0.0.1:8010, database `nin_sales_demo`
- **User:** demo (Super Admin), counter, payer (শুধু `salary.pay`), nosalary (`salary.*` ছাড়া সব)
- **Browser:** আলাদা Playwright script, দৃশ্যমান Chrome (session-এর Playwright MCP তখনো headless ছিল)
- **ফল:** ২১টার ২১টা pass, ১টা ত্রুটি ঠিক করার পর

| # | case | expected | result | note |
|---|---|---|---|---|
| A | স্টাফ form খালি, বেতন ০ | আটকায় | pass | |
| B | স্টাফ যোগ, বাংলা সংখ্যায় | তালিকায় আসে | pass | |
| 1a/11 | অগ্রিম ৳৫,০০০, double click | একটাই entry, cash কমে | pass | `SAL-000001` |
| 1b/7 | বেতন ৳১৫,০০০, cash কম | সতর্ক করে, save হয় | pass | `SAL-000002` |
| 1c/2 | কর্তন ৳৫,০০০ | account-এর ঘর নেই, cash একই, খরচ ২০,০০০ | pass | মেটানো বাকি ০ |
| 2/3 | স্টাফ, টাকা, account, মাস, ভবিষ্যতের তারিখ ভুল | আটকায় | pass | |
| 4 | বেতন entry ফেরানো | কারণ লাগে, cash ও খরচ ফেরে, দ্বিতীয়বার নয় | pass | দ্বিতীয় পর্দা থেকেও আটকায় |
| 4b | কর্তন ফেরানো | cash একই | pass | |
| 5 | edit বা delete | নেই, route-ও শুধু GET | pass | |
| 6 | মাসিক বেতন ১৭,৩৫০ → ১৮,৪৫০ | audit-এ দুটোই, পুরোনো entry একই | pass | |
| 7 | একই মাসে দ্বিতীয় বেতন | সতর্ক করে, save হয় | pass | |
| 8 | entry থাকা স্টাফ | মোছা যায় না, নিষ্ক্রিয় করলে entry form-এ নেই | pass | পুরোনো পর্দা থেকেও আটকায় |
| 8b | entry ছাড়া স্টাফ | মোছা যায় | pass | |
| 9 | এক login দুই স্টাফে | আটকায় | pass | |
| 10a | অনুমতি | counter সবখানে 403, payer শুধু entry form, কোনো বেতনের অঙ্ক নয় | pass | প্রথমবার fail: script `120000`-কে বেতন ধরেছিল |
| 10b | nosalary দিয়ে ৫৩টা পাতা | নাম, SAL নম্বর, মাসিক বেতন কোথাও নেই | pass | **প্রথমবার fail: audit log-এ ছিল**, নিচে দেখুন |
| C | আগের মাস, অন্য account | ঠিক মাস ও account-এ বসে | pass | |
| I1 | খোঁজা ও filter | ঠিক row | pass | |
| I1b | বাংলা সংখ্যায় phone খোঁজা | পাওয়া যায় | pass | |
| R | লাভ, বেতন report ও cash book | বেতন আসে | pass | |
| 15 | Dark mode ও 375px | পড়া যায়, পাশে সরে না | pass | |

একসাথে ২০টা save, আলাদা অস্থায়ী MySQL 8.4 database-এ, দুবার: ২০টাই সফল, `SAL-` নম্বরে ফাঁক নেই। একই token দিয়ে ৮টা: একটাই row।

## যা ঠিক করা হয়েছে

**Audit log-এ বেতন ফাঁস।** `audit.view` থাকলেই মাসিক বেতন আর প্রতিটা বেতন entry-র টাকা দেখা যেত, `salary.view` ছাড়াও। Default Manager role-এ ঠিক এই অবস্থা।

- সমাধান: `salary.view` না থাকলে `salary.*` entry, তার filter ও entity type কিছুই আসে না। Entry মোছা হয় না, অনুমতি থাকলে সব দেখা যায়।
- ফাইল: `app/Domain/Audit/AuditQuery.php`, `app/Livewire/Audit/Activity.php`।
- নতুন test `SalaryTest`-এ। সংশোধন ছাড়া fail, সংশোধনসহ pass।
- পুরো suite: ৬৬১টার ৬৬১টা pass।

## জেনে রাখুন

- Cash book ও account-এর পাতায় `salary.view` ছাড়া user নাম দেখে না, কিন্তু "বেতন" লেখা ও টাকার অঙ্ক দেখে। Spec 023 (item 4) এমনই চায়।
- মালিকের টাকার (`owner.*`) entry audit log-এ `audit.view` থাকলেই দেখা যায়। কোড পড়ে পাওয়া, কোনো spec-এ নিষেধ নেই, তাই বদলানো হয়নি।

## পরীক্ষা হয়নি

- Audit লেখা ব্যর্থ হলে entry বাতিল হওয়া browser-এ (automated test-এ আছে)।
