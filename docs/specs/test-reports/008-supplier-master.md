# Test report: 008 Supplier master

Spec: [008-supplier-master.md](../specs/008-supplier-master.md) · Contract v1 · Date: 2026-12-15 · App: http://localhost:8766 (1440px ও 375px) · `php artisan test`: 154 pass

## Browser
| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | খালি form | `/suppliers/create` → সংরক্ষণ | নামে বাংলা error | pass | `008-form-errors.png` |
| 2 | তৈরি + Ctrl+S | `  Alam Traders  `, `+88 018-1111-2222`, শুরুর পাওনা 5000 → Ctrl+S | code `S-000001`, নাম trim, ফোন `01811112222` | pass | |
| 3 | detail | `/suppliers/1` | পাওনা ৳ ৫,০০০ ("পাওনা (দেনা)" লেখা), ledger opening ০ / শেষ ৫,০০০ | pass | `008-detail.png` |
| 4 | duplicate নাম | `alam traders` | আটকায়, error-এ বিদ্যমান নাম | pass | |
| 5 | similar নাম + advance | `Alam  Tra ders`, শুরুর পাওনা −800 | সংরক্ষণ হয়, হলুদ chip "কাছাকাছি নামের…", code `S-000002` | pass | |
| 6 | তালিকা | `/suppliers` | advance-এ "অগ্রিম" লেখা, payable-এ "পাওনা (দেনা)" লেখা | pass | `008-list.png` |
| 7 | নিষ্ক্রিয়/সক্রিয় | detail-এ বোতাম ও confirm dialog | status বদলায়, toast আসে | pass | |
| 8 | মোছা (activity নেই) | মুছুন → confirm | soft delete, তালিকায় ফেরত | pass | |
| 9 | 375px | detail পাতা | অনুভূমিক overflow নেই | pass | `008-detail-375.png` |
| 10 | console | সব পাতা | error নেই | pass | |

## Browser-এ পরীক্ষা হয়নি
- Activity থাকা supplier মোছা: এখনো কোনো আসল source নেই, `SuppliersTest`-এ fake source দিয়ে প্রমাণিত।
- `supplier.view` ছাড়া user-এর menu ও 403: `SuppliersTest` ও `SuppliersUiTest`-এ প্রমাণিত।
- Opening due বদলে reason চাওয়া, filter ও sort UI: test-এ আছে, browser-এ চালানো হয়নি।

## পর্যবেক্ষণ (বাগ নয়)
- Duplicate-নামের error ঠিক করে নাম বদলালেও পুরনো error সংরক্ষণ চাপা পর্যন্ত থেকে যায় (নতুন নাম আসলে ঠিক ছিল)। Spec 007-এর "tab title" ত্রুটির মতো এটাও ছোট UX বিষয়।
- Create-এর পরে tab-এর title "নতুন সরবরাহকারী"-ই থাকে (spec 007-এও একই)।

## Fix
কোনো app code ঠিক করতে হয়নি।

## পরিষ্কার করা
পরীক্ষার supplier মুছে ফেলা হয়েছে এবং `counters`-এর supplier ও retailer count শূন্যে ফিরিয়ে দেওয়া হয়েছে। অস্থায়ী user audit log-এ বাঁধা (insert-only), তাই মোছা যায়নি; তাকে নিষ্ক্রিয় করা হয়েছে। Dev server বন্ধ।
