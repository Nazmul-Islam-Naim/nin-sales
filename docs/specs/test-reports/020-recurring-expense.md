# Test report: 020 Recurring expense

Spec: [020-recurring-expense.md](../specs/020-recurring-expense.md) · Date: 2027-01-01 · App: http://127.0.0.1:8791 (1366px ও 375px), আলাদা সাময়িক MySQL database (DemoSeeder), `accountant@example.com` ও `manager@example.com` · automated: `tests/Feature/RecurringExpensesTest.php` ১৬টা, পুরো suite ৫৫৮টা pass

| # | case | steps | expected | result |
|---|---|---|---|---|
| 1 | যোগ | বাংলা অঙ্কে ১৫০০০, তারিখ ১ | তালিকায় আসে, "আজ দিতে হবে" | pass |
| 2 | পরিশোধ | dialog, double click | একটাই `EXP-000002`, link আসে | pass |
| 3 | পরিশোধের পর | একই পাতা | "এখন দেওয়ার কিছু নেই", মাসের ঘরে তারিখ | pass |
| 4 | 375px | তালিকা ও ফর্ম | অনুভূমিক scroll নেই | pass |

## পরীক্ষা হয়নি
আসল parallel request; browser-এ রসিদ upload (automated test-এ আছে); dark mode।
