# Test report: 007 Retailer master

Spec: [007-retailer-master.md](../specs/007-retailer-master.md) · Contract v1 · Date: 2026-12-15 · App: http://localhost:8765 (1440px ও 375px) · `php artisan test`: 136 pass

## Browser
| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | খালি form | `/retailers/create` → সংরক্ষণ | দোকানের নাম ও ফোনে বাংলা error | pass | `007-form-errors.png` |
| 2 | তৈরি + Ctrl+S | নাম, `+88 017-1234-5678`, limit 1000, due 1500 → Ctrl+S | code `R-000001`, ফোন `01712345678` | pass | |
| 3 | detail ও over-limit | `/retailers/1` | due ১,৫০০, limit ১,০০০, অবশিষ্ট −৫০০, সতর্ক লেখা, ledger opening ০ / শেষ ১,৫০০ | pass | `007-detail.png` |
| 4 | duplicate নাম chip | `rahim  store` (একই এলাকা) | হলুদ chip, সংরক্ষণ চলে | pass | বড়/ছোট হাতের ও বাড়তি স্পেস উপেক্ষিত |
| 5 | duplicate phone (বাংলা অঙ্ক) | `০১৭১২৩৪৫৬৭৮` | error-এ বিদ্যমান দোকানের নাম | pass | |
| 6 | inline এলাকা যোগ | "নতুন এলাকা" → Mirpur | যোগ হয়, নিজে select হয় | pass | |
| 7 | ব্যবহৃত এলাকা মোছা | তালিকায় "এলাকা ব্যবস্থাপনা" → মুছুন | আটকায়, বাংলা error | pass | |
| 8 | তালিকা | `/retailers` | code, নাম, ফোন, due, limit, "লিমিট ছাড়িয়েছে" লেখা, status | pass | `007-list.png` |
| 9 | 375px | detail পাতা | অনুভূমিক overflow নেই | pass | `007-detail-375.png` |
| 10 | console | সব পাতা | error নেই | pass | |

## Browser-এ পরীক্ষা হয়নি
- `retailer.credit_limit` ছাড়া user (read-only input, forged value): `RetailersUiTest`-এ প্রমাণিত।
- Activity থাকা retailer মোছা: এখনো কোনো আসল `BalanceSource` নেই, `RetailersTest`-এ fake source দিয়ে প্রমাণিত।
- Filter ও sort UI, deactivate/delete বোতাম: test-এ আছে, browser-এ চালানো হয়নি।

## পর্যবেক্ষণ (বাগ নয়)
- Create-এর পরে URL `/retailers/N/edit` হয়ে যায় ও heading বদলায়, কিন্তু browser tab-এর title "নতুন রিটেইলার"-ই থাকে।

## Fix
কোনো app code ঠিক করতে হয়নি।

## পরিষ্কার করা
পরীক্ষার retailer ও এলাকা মুছে ফেলা হয়েছে। অস্থায়ী user audit log-এ বাঁধা (insert-only), তাই মোছা যায়নি; তাকে নিষ্ক্রিয় করা হয়েছে। Dev server বন্ধ।
