# Test report: 017 Expense

Spec: [017-expense.md](../specs/017-expense.md) · Contract v2 · Date: 2026-12-31 · App: http://127.0.0.1:8777 (1366px ও 375px), আলাদা demo database, `accountant@example.com` ও `sales@example.com` · `php artisan test`: 476 pass

| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | খালি ও ভুল ফর্ম | কিছু ছাড়া সেভ; পরিমাণ ০; ভবিষ্যতের তারিখ | field-এর নিচে বাংলা বার্তা | pass | |
| 2 | সতর্কতা | ব্যালেন্সের বেশি পরিমাণ, পুরনো তারিখ | দুটি সতর্কতা, সেভ আটকায় না | pass | |
| 3 | receipt | `.txt`, তারপর `.jpg` | txt বাতিল; ছবির preview | pass | ২৪০০px ছবি ১৬০০px হয়ে রাখা হয় |
| 4 | সেভ | F2; PDF-সহ double click; Ctrl+S | `EXP-000001`–`000003`, বাড়তি সারি নেই | pass | |
| 5 | তালিকা ও filter | মোট; "বাতিল" ও "শুধু রসিদসহ" | সক্রিয় খরচের মোট ঠিক | pass | |
| 6 | detail ও download | `EXP-000001`, `/expenses/2/receipt` | ছবি দেখায়; PDF inline, `nosniff` | pass | |
| 7 | void | কারণ ছাড়া, তারপর কারণসহ | বার্তা; banner; ব্যালেন্স ফেরে | pass | |
| 8 | category | যোগ, একই নাম, নিষ্ক্রিয় করা | duplicate বাতিল; নিষ্ক্রিয়টি ফর্মে নেই; কুরিয়ার নিষ্ক্রিয় করা যায় না | pass | |
| 9 | অনুমতি | `sales` user | menu নেই; পাঁচটি URL-এ 403 | pass | |
| 10 | 375px ও console | চারটি screen | অনুভূমিক scroll নেই, console error নেই | pass | |

## যা ঠিক করা হয়েছে
- ভুল মান ঠিক করার পরও পুরনো error বার্তা থেকে যেত। `Expenses\Form::updated()` এখন ওই field-এর error মুছে দেয়। automated test দিয়ে প্রমাণিত, browser-এ আবার দেখা হয়নি।

## পরীক্ষা হয়নি
আসল parallel request; ফোনের camera দিয়ে তোলা ছবি; dark mode।
