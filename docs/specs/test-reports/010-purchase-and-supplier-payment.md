# Test report: 010 Purchase and supplier payment

Spec: [010-purchase-and-supplier-payment.md](../specs/010-purchase-and-supplier-payment.md) · Contract v1 · Date: 2026-12-15 · App: http://localhost:8768 (1440px ও 375px) · `php artisan test`: 213 pass

## Browser
| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | খালি form | `/purchases/create` → সংরক্ষণ | সরবরাহকারী ও পণ্যের বাংলা error, কাঁচা key নয় | pass | |
| 2 | ক্রয় তৈরি + F2 | সরবরাহকারী বেছে Mt Soap ১০ × ১০০ → F2 | `PUR-000001`, মোট/বাকি ৳ ১,০০০, toast | pass | |
| 3 | supplier due ও ledger | `/suppliers/3` | পাওনা ৳ ১,০০০; ledger-এ `Purchase PUR-000001`, শেষ ব্যালান্স মেলে | pass (fix-এর পরে) | বাগ 1 |
| 4 | মেয়াদ ও পরিশোধ | Mt Milk (মেয়াদ-ট্র্যাক) ৬ × ৫০, পরিশোধ ১২০ | মেয়াদ ছাড়া শুধু মেয়াদের error; মেয়াদ দিয়ে `PUR-000002`, linked `SPAY-000001` | pass (fix-এর পরে) | বাগ 2 |
| 5 | payment: খালি, overpayment, সংরক্ষণ | `/suppliers/3` → "সরবরাহকারীকে পরিশোধ" (`?supplier=3`) | খালিতে বাংলা error; ২০০০-এ সতর্কতা chip, ৫০০-এ নেই; Ctrl+S-এ `SPAY-000002` | pass | |
| 6 | payment reverse | কারণ ছাড়া, তারপর কারণ সহ | "কারণ লিখতে হবে।"; সারিতে "ফেরত", কারণ ও user, বোতাম নেই | pass | |
| 7 | reverse-এর পরে | supplier ও accounts | পাওনা ৳ ১,১৮০ (শুধু ক্রয়-মোট − ১২০), Cash −৳ ১২০ ("ঋণাত্মক") | pass | |
| 8 | purchase void | কারণ ছাড়া, তারপর কারণ সহ | বাংলা error; banner-এ কারণ, user, সময়; linked payment "ফেরত" | pass | |
| 9 | void-এর পরে | supplier ও accounts | পাওনা ৳ ১,০০০, Cash ৳ ০ | pass | |
| 10 | 375px | list, create, detail, payments list ও form | অনুভূমিক overflow নেই | pass | `010-purchase-form-375.png`, `010-payment-form-375.png` |
| 11 | console | সব পাতা | error নেই | pass | |

## বাগ ও fix
1. **Ledger-এ শেষ দিনের এন্ট্রি বাদ:** `entries()` তারিখ তুলনা করত `whereBetween('purchase_date', [from, to])` দিয়ে। SQLite-এ `date` cast মানটা `2026-12-15 00:00:00` রাখে, শেষ তারিখের সঙ্গে স্ট্রিং তুলনায় বাদ পড়ে। তাই আজকের ক্রয় ledger-এ আসত না। চারটি source-এ `whereDate >=` ও `<=` করা হয়েছে (`PurchaseSource`, `SupplierPaymentSource`, `SupplierPaymentAccountSource`, এবং spec 009-এর `TransferSource`, যেখানে একই ভুল ছিল)। নতুন test `test_entries_include_the_last_day_of_the_range` পুরনো code-এ ব্যর্থ হয়, ঠিক করা code-এ পাস করে।
2. **মিথ্যা দ্বিতীয় error:** কোনো আইটেম বাতিল হলে (যেমন মেয়াদ নেই) সেই সারি `$subtotal`-এ ঢুকত না, তাই যেকোনো পরিশোধে "পরিশোধ মোটের চেয়ে বেশি" আসত। এখন আইটেমের error থাকলে ওই তুলনা বাদ। নতুন test `test_a_rejected_line_does_not_cause_a_false_paid_exceeds_total_error`।
3. **Lang key মেলেনি (browser-এর আগে, code পড়ে):** backend ১০টি error key ছোঁড়ে যা UI-র lang ফাইলে ছিল না। দুই ভাষায় যোগ করা হয়েছে; browser-এ বাংলা বার্তা দেখা গেছে।

## Browser-এ পরীক্ষা হয়নি
- Void-এ "stock কম পড়বে" ও "active supplier return আছে": এখনকার ডিফল্ট `NoStockMovementWriter` ও `NoPurchaseReturnCheck` কখনো আটকায় না। fake দিয়ে test-এ প্রমাণিত।
- Average cost-এর আসল মান: `currentStock` ডিফল্টে `999999999`, তাই cost প্রায় নড়ে না। test-এ fake writer দিয়ে প্রমাণিত (spec 011 আসল writer দেবে)।
- `purchase.*`/`supplier_payment.*` ছাড়া user-এর 403 ও menu, cost কলাম লুকানো: `PurchasesUiTest`-এ প্রমাণিত।
- Keyboard grid-এ Enter দিয়ে নতুন সারি, তালিকার filter ও search, একাধিক সারির ক্রয়।
- Double-click-এ একটাই ক্রয়: test-এ token দিয়ে প্রমাণিত।

## পর্যবেক্ষণ (বাগ নয়)
- বাতিল ক্রয়ের সারিতে মোট, পরিশোধ ও বাকি ইচ্ছাকৃতভাবে কাটা দাগ ও ধূসর রঙে দেখানো হয়।
- Ledger-এর বিবরণ `Purchase PUR-…` ও `Payment SPAY-…` ইংরেজিতে (spec অনুযায়ী)।
- Validation error ঠিক করে নতুন মান দিলেও পুরনো error সংরক্ষণ চাপা পর্যন্ত থাকে (আগের specs-এও একই)।

## পরিষ্কার করা
পরীক্ষার ক্রয়, payment, পণ্য, category ও supplier মুছে ফেলা হয়েছে; `counters`-এর `purchase`, `supplier_payment`, `supplier` শূন্যে ফেরানো হয়েছে। Seed-এর Cash account আছে। অস্থায়ী user `manualtest010@example.test` audit log-এ বাঁধা (insert-only), তাই নিষ্ক্রিয় করা হয়েছে। Dev server বন্ধ।
