# Test report: 023 Cash book and day-end cash count

Spec: [023-cash-book-and-cash-count.md](../specs/023-cash-book-and-cash-count.md) · Date: 2027-01-01 · App: http://127.0.0.1:8791 (1366px ও 375px), আলাদা সাময়িক MySQL database (DemoSeeder), `accountant@example.com` ও `sales@example.com` · automated: `tests/Feature/CashBookTest.php` ১৩টা, পুরো suite ৫৭১টা

| # | case | steps | expected | result |
|---|---|---|---|---|
| 1 | আজকের বই | Cash অ্যাকাউন্ট | ২১১,৫৬৫ + ৭,২৭১ − ৩৫,১২০ = ১৮৩,৭১৬, শেষ সারিও একই | pass |
| 2 | বাতিলও দেখান | টিক দিলে | বাতিল `OWN-000001` আসে, মোট বদলায় না | pass |
| 3 | গণনা, কম টাকা | নোট ছাড়া F2 | নোট চায় | pass |
| 4 | গণনা সেভ | নোটসহ, double click | ইতিহাসে একটাই সারি | pass |
| 5 | প্রিন্ট | A4 পাতা | screen-এর একই মোট | pass |
| 6 | অনুমতি | sales user, দুটি URL | 403 | pass |
| 7 | 375px | দুটি পাতা | অনুভূমিক scroll নেই | pass |

## যা ঠিক করা হয়েছে
- মাসে ৫,০০০ সারিতে পাতা ১.৪১ সেকেন্ড নিচ্ছিল। টাকা আদায়ের source হালকা query-তে নেওয়ায় এখন ০.৪২ সেকেন্ড (sqlite test-এ মাপা)।
- suite-এ `DeliveriesTest`-এর একটা পরীক্ষা মাঝে মাঝে ফেল করত, কারণ সেটা random সংখ্যার ভেতর "261" পেয়ে যেত। এখন `261.00` খোঁজে।

## পরীক্ষা হয়নি
আসল printer; আসল parallel request; dark mode।
