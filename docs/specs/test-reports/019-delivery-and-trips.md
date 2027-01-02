# Test report: 019 Delivery and trips

Spec: [019-delivery-and-trips.md](../specs/019-delivery-and-trips.md) · Date: 2027-01-01 · App: http://127.0.0.1:8791 (1366px ও 375px), আলাদা সাময়িক MySQL database (DemoSeeder), `manager@example.com` ও `delivery@example.com` · automated: `tests/Feature/DeliveriesTest.php` ১৬টা, পুরো suite ৫১১টা pass

| # | case | steps | expected | result |
|---|---|---|---|---|
| 1 | ডেলিভারি তৈরি | ইনভয়েস নম্বর, সেভে double click | একটাই ডেলিভারি | pass |
| 2 | প্যাক | "এগিয়ে নিন: প্যাক হয়েছে" | অবস্থা বদলায়, ইতিহাসে নাম ও সময় | pass |
| 3 | কুরিয়ার ভাড়া | খরচে যোগ | `EXP-000001`, পাতায় link | pass |
| 4 | ট্রিপ তৈরি | চালক, গাড়ি, একটি ডেলিভারি | `TRIP-000001` | pass |
| 5 | চালকের সীমা | অন্যের ডেলিভারি, নতুন ডেলিভারি, ইনভয়েস URL | 403 | pass |
| 6 | চালকের কাজ | রওনা, পৌঁছেছে, ট্রিপ সম্পন্ন | প্রতিটি ধাপ হয় | pass |
| 7 | দাম লুকানো | চালকের ডেলিভারি পাতার HTML | টাকা বা দামের field নেই | pass |
| 8 | ট্রিপ শিট | print পাতা | দোকান, ঠিকানা, পণ্য, স্বাক্ষর; দাম নেই | pass |
| 9 | 375px | তালিকা, ট্রিপ, ডেলিভারি | অনুভূমিক scroll নেই | pass |

## যা ঠিক করা হয়েছে
- অবস্থা বদলের সময় চালকের অধিকার পুরনো তথ্য দিয়ে যাচাই হতো, তাই ট্রিপ থেকে সরানো ডেলিভারিও পুরনো চালক বদলাতে পারত। এখন lock করা row দিয়ে যাচাই হয়, test আছে।

## পরীক্ষা হয়নি
আসল parallel request; dark mode; আসল printer-এ ট্রিপ শিট।
