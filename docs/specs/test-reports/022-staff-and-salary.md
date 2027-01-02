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
