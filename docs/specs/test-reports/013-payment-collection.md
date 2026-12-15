# Test report: 013 Payment collection

Spec: [013-payment-collection.md](../specs/013-payment-collection.md) · Contract v1 · Date: 2026-12-15 · App: http://localhost:8771 (1280px ও 375px) · `php artisan test`: 315 pass

এই spec ইনভয়েসের "এখন পরিশোধ" চালু করে। তাই ইনভয়েস সেভ ও void আসল `InvoicePaymentRecorder` দিয়ে browser-এ চালানো হয়েছে।

## Browser
| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | খালি তালিকা | `/payments` | খালি অবস্থা, filter (retailer, account, তারিখ, অবস্থা) | pass | |
| 2 | retailer prefill ও কার্ড | `/payments/create?retailer=4` | retailer বাছা; বাকি ৳৫০০, লিমিট ৳১,০০০, ব্যবহারযোগ্য ৳৫০০; account Cash ও ব্যালান্স | pass | |
| 3 | খালি ও ভুল পরিমাণ | F2 খালি; `abc` | বাংলা error, কাঁচা key নয় | pass | |
| 4 | "সব বাকি" ও preview | বোতাম; ৮০০ | পরিমাণ `500.00`, "এই পেমেন্টের পর বাকি ৳০.০০", অ্যাকাউন্ট ব্যালান্স; ৮০০-এ "বাড়তি অংশ অগ্রিম হবে" | pass | |
| 5 | advance নিশ্চিতকরণ | ৮০০ + F2 | ডায়ালগে বাকি ৳৫০০ ও পরে −৳৩০০; "ফিরে যান"-এ কিছু সেভ হয় না | pass | |
| 6 | সাধারণ collection | ৩০০ + F2 | `PAY-000001`; ledger-এ `Payment PAY-000001`, বাকি ৳২০০; Cash ৳৩০০ | pass | |
| 7 | advance সেভ | ৩০০ (বাকি ৳২০০) → "অগ্রিম হিসেবে সেভ করুন" | `PAY-000002`; retailer "বর্তমান অগ্রিম", ledger −৳১০০ | pass | |
| 8 | ইনভয়েসে এখন পরিশোধ | `/orders/create`, ১০ × ৳৮, পরিশোধ ৳৪০ | "এখন পরিশোধ" ঘর ও account দেখায়; `INV-000001` মোট ৳৮০, পরিশোধ ৳৪০, বাকি ৳৪০; তালিকায় `PAY-000003` সূত্র `INV-000001` | pass | Cash ৳৬৪০, retailer −৳৬০ (হিসাব মেলে) |
| 9 | ইনভয়েস void | `INV-000001` void, কারণ সহ | শুধু `PAY-000003` রিভার্স; `PAY-000001/2` অক্ষত; Cash ৳৬০০; retailer −৳১০০ | pass | |
| 10 | payment রিভার্স | `PAY-000002`: খালি কারণ, তারপর কারণ সহ | "কারণ লিখতে হবে।"; সারি রিভার্স + কারণ; ledger থেকে বাদ, বাকি ৳২০০; Cash ৳৩০০ | pass | |
| 11 | পুরনো ও ভবিষ্যৎ তারিখ | ০১ অক্টো; ০৫ জানু ২০২৭ | "তারিখটি অনেক পুরনো" সতর্কতা; "ভবিষ্যতের তারিখ দেওয়া যাবে না।" | pass | তারিখ ঘরের `max` আজ |
| 12 | ভবিষ্যৎ তারিখের ইনভয়েস + paid now | `#date` ২০২৭ | ইনভয়েস ফর্মেই বাংলা error, কিছু সেভ হয় না | pass | recorder-এ ভবিষ্যৎ-তারিখ ঝুঁকি মিটেছে |
| 13 | সীমিত user (`payment.view`, `retailer.view`) | তালিকা, `/payments/create`, `/orders/create`, retailer পাতা | তালিকা দেখে; "পেমেন্ট নিন" ও "রিভার্স" বোতাম নেই; দুটো URL-ই 403; nav-এ শুধু পেমেন্ট, রিটেইলার, আমার অ্যাকাউন্ট | pass | console-এর 403 ইচ্ছাকৃত |
| 14 | 375px ও console | তালিকা, ফর্ম, অর্ডার ফর্ম | অনুভূমিক overflow নেই; console error নেই | pass | `013-list-375.png`, `013-form-375.png` |

## Bug
Browser-এ app code-এর কোনো বাগ মেলেনি।

## Browser-এ দেখা হয়নি (test দিয়ে প্রমাণিত বা পরবর্তী spec-এ)
- Filter-এর প্রতিটি সংমিশ্রণ ও ইংরেজি UI।
- Audit ব্যর্থ হলে rollback, সমান্তরাল নম্বর (SQLite পারে না)।
- Receipt print বোতাম (spec 015)।

## পর্যবেক্ষণ
- ছোট UX: সঠিক মান বসালেও আগের "সঠিক পরিমাণ লিখুন" error সেভ পর্যন্ত থেকে যায় (spec 008, 009-এও একই)।
- ৩০ দিনের বেশি পুরনো তারিখ audit হয় না (contract-এ action নেই); সতর্কতা শুধু preview-তে।
- `reverseNow()` permission যাচাই করে না, শুধু ইনভয়েস void-এর পথে ডাকা হয়।

## Cleanup
পরীক্ষার payment, ইনভয়েস, লট, ক্রয়, পণ্য, supplier, retailer ও অস্থায়ী role মুছেছি; counter শূন্যে ফিরিয়েছি। আগের spec 012-এর পরীক্ষায় রয়ে যাওয়া `MT012 Shop`-ও এবার সরানো হয়েছে (সেই পরিষ্কারে ভুল কলাম `name` ধরা হয়েছিল, আসলে `shop_name`)। অস্থায়ী user audit log-এ বাঁধা, তাই নিষ্ক্রিয় করেছি। Dev server বন্ধ।
