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

---

# দৃশ্যমান browser-এ পুনঃপরীক্ষা: 2027-01-02, দুপুর

- Spec: [020](../specs/020-recurring-expense.md)
- App: http://127.0.0.1:8010/expenses/recurring, database `nin_sales_demo`, দৃশ্যমান Chrome (আলাদা Playwright script)
- User: `demo`, `cashier` (শুধু `expense.view` ও `expense.create`), `counter` (`@example.com`)
- ফল: browser-এ ১৫টার ১৫টা pass, সাথে একসাথে পরিশোধের ১টা পরীক্ষা pass। কোড বদলাতে হয়নি।

| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | কখন দিতে হবে | আজ ২ তারিখ; খরচের দিন ১, ২, ২৮ | "১ দিন দেরি", "আজ দিতে হবে", "সামনে আছে" | pass | পরিমাণ ও দিন বাংলা অঙ্কেও নেয় |
| 2 | আগের মাসের পরিশোধ | ডিসেম্বরের তারিখে দেওয়া | জানুয়ারির বাকি তবু দেখায় | pass | |
| 3 | পরিশোধ | রসিদসহ, double click | একটাই খরচ, রসিদ থাকে, মাস বসে | pass | EXP-000003 |
| 4 | একই মাসে আবার | পুরোনো পর্দা থেকে | আটকায় | pass | |
| 4b | একসাথে ৮টা পরিশোধ | আলাদা ৮টা process, browser ছাড়া | একটাই খরচ | pass | ১টা হয়েছে, ৭টা আটকেছে |
| 5 | খরচ বাতিল | EXP-000003 বাতিল | আবার বাকি দেখায়, শেষ মাস ডিসেম্বরে ফেরে | pass | |
| 6 | অন্য পরিমাণ, তারিখ, account | ৳১৫,৫০০, ৫ ডিসেম্বর, Demo Bank | খরচে বসে, মূল খরচ বদলায় না | pass | EXP-000002 |
| 7 | শুধু পরিশোধের অনুমতি | `cashier`, জোর করে edit খোলা | দিতে পারে; edit নেই, জোর করলেও আটকায় | pass | EXP-000004 |
| 8 | audit | যোগ ও ৳১৫,০০০ → ৳১৬,০০০ | আগের ও পরের মান থাকে | pass | |
| 9 | নিষ্ক্রিয় | খোলা পরিশোধ dialog থাকতে নিষ্ক্রিয় | তালিকা থেকে যায়, পরিশোধ আটকায়, মোছার বোতাম নেই | pass | |
| 9b | filter, আবার সক্রিয় | সক্রিয়, নিষ্ক্রিয়, সব | ২, ১, ৩ সারি | pass | |
| 10 | ভুল তথ্য | খালি, শূন্য, ঋণাত্মক, দিন ২৯ ও ০ | প্রতিটায় বাংলা বার্তা | pass | |
| 10b | পরিশোধে ভুল | ভবিষ্যতের তারিখ, শূন্য টাকা, .txt রসিদ | বার্তা, কিছু সেভ হয় না | pass | |
| 10c | নিষ্ক্রিয় account ও ধরন | form খোলা থাকতে নিষ্ক্রিয় করা | আটকায় | pass | demo-তে পরে আবার সক্রিয় |
| 12 | অনুমতি নেই | `counter` | menu নেই, ৪০৩ | pass | |
| 15 | dark mode, 375px | তালিকা ও পরিশোধ dialog | পাশে scroll নেই | pass | |

Console: শুধু ৪০৩, `counter`-এর আর `cashier`-এর জোর করা চেষ্টার।

## পরীক্ষা হয়নি

- মাসের শেষ ও leap year-এর হিসাব (criterion 11): শুধু automated test দেখে, browser-এ তারিখ বদলানো হয়নি।
