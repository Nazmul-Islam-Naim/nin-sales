# Test report: 021 Other income and owner money

Spec: [021-other-income-and-owner-money.md](../specs/021-other-income-and-owner-money.md) · Date: 2027-01-01 · App: http://127.0.0.1:8791 (1366px ও 375px), আলাদা সাময়িক MySQL database (DemoSeeder), `accountant@example.com` ও `manager@example.com` · automated: `tests/Feature/OtherMoneyTest.php` ১৯টা, পুরো suite ৫৫৮টা pass

| # | case | steps | expected | result |
|---|---|---|---|---|
| 1 | আয় যোগ | F2 দিয়ে সেভ | `INC-000001`, মোট ৫০০ | pass |
| 2 | বেশি উত্তোলন | ব্যালেন্সের বেশি টাকা | লাল সতর্কতা | pass |
| 3 | উত্তোলন সেভ | double click | একটাই `OWN-000001` | pass |
| 4 | বাতিল | কারণসহ | কাটা দাগ, কারণ, নাম, সময়; মোট থেকে বাদ | pass |
| 5 | অনুমতি | manager, `/owner-money` | 403 | pass |
| 6 | 375px | দুটি তালিকা | অনুভূমিক scroll নেই | pass |

## জানা দরকার
Manager-এর default role থেকে `income.manage` বাদ গেছে (spec অনুযায়ী)। আগে তৈরি database-এ role নিজে বদলায় না, রোল পাতা থেকে তুলে নিতে হবে।

## পরীক্ষা হয়নি
আসল parallel request; dark mode।
