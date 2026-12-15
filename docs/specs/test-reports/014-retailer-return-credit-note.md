# Test report: 014 Retailer return and credit note

Spec: [014-retailer-return-credit-note.md](../specs/014-retailer-return-credit-note.md) · Contract v1 · Date: 2026-12-15 · App: http://localhost:8772 (1280px ও 375px) · `php artisan test`: 351 pass

ইনভয়েস (দুটি সারি: ১০ পিস ও ১ কার্টন, সারি-ছাড় ৳৫, ১০% ইনভয়েস ছাড়, মোট ৳১৪৮.৫০) থেকে আংশিক ও পুরো ফেরত, damage, void ও ইনভয়েস void-এর আটকানো আসল সেবা দিয়ে browser-এ চালানো হয়েছে।

## Browser
| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | খালি তালিকা ও ইনভয়েসের বোতাম | `/credit-notes`; ইনভয়েস পাতা | খালি অবস্থা; "রিটার্ন" বোতাম আছে | pass | |
| 2 | prefill ও ফর্ম | `?invoice=4` | ইনভয়েস, retailer, তারিখ; সারি-প্রতি বিক্রি/আগে ফেরত/ফেরতযোগ্য/ফেরত পরিমাণ/ধরন | pass | |
| 3 | খালি ও বেশি পরিমাণ | F2 খালি; ১১ | "অন্তত একটি পণ্যের…"; "Mt Soap: ফেরতযোগ্য পরিমাণ সর্বোচ্চ 10.000" | pass | সংখ্যা ইংরেজি অঙ্কে (ছোট অসঙ্গতি) |
| 4 | আনুপাতিক ক্রেডিট | ৩ পিস | preview ৳২০.২৫ (নেট ৬৭.৫০ × ৩/১০); পরে বাকি ৳১২৮.২৫ | pass | |
| 5 | সেভ ও প্রভাব | F2 | `CN-000001`; ledger `Credit note CN-000001`; stock ১৮১ (+৩ "গ্রাহকের ফেরত"); detail-এ খরচ ৳১৫ | pass | |
| 6 | সক্রিয় note থাকলে ইনভয়েস void | ইনভয়েসে void | "সক্রিয় ক্রেডিট নোট আছে। আগে সেটি বাতিল করুন।"; ইনভয়েস সক্রিয় থাকে | pass | |
| 7 | বাকি সব ফেরত: restock + damage | ৭ পিস restock + ১ কার্টন damage | preview ৳৪৭.২৫ + ৳৮১.০০ = ৳১২৮.২৫; পরে বাকি ৳০; `CN-000002` | pass | মোট ক্রেডিট ৳১৪৮.৫০ = ইনভয়েসের মোট |
| 8 | প্রভাব যাচাই | stock, ড্যামেজ, ledger | stock ১৮৮ (শুধু ৭ বাড়ে); ড্যামেজ সারি ১২ একক, ৳৬০ (cost ৳৫ × ১২), "Return from CN-000002"; retailer বাকি ৳০ | pass | |
| 9 | সব ফেরত হয়ে গেলে | আবার ফর্ম | "এই ইনভয়েসের সব পণ্য আগেই ফেরত হয়েছে।" ও quantity ঘর নেই | pass | |
| 10 | note void | `CN-000002`: খালি কারণ, তারপর কারণ সহ | "কারণ লিখতে হবে।"; banner (কারণ, "যিনি বাতিল করেছেন"); stock ১৮১; বাকি ৳১২৮.২৫; তালিকায় "বাতিল" | pass | লেবেল ভুল ছিল, ঠিক করা হয়েছে (নিচে) |
| 11 | বাতিল ড্যামেজ | ড্যামেজ তালিকা | বাতিল সারি আলাদা বোঝা যায় | pass (ঠিক করার পরে) | নিচে Bug 3 |
| 12 | সীমিত user (`credit_note.view/create`, `invoice.view`, `retailer.view`, `product.view`) | detail, ফর্ম | void বোতাম নেই; খরচ/লাভ শব্দ ও কলাম নেই; HTML-এ `cost_at_sale`/`cost_total` নেই; `/stock` ও `/payments/create` 403 | pass | |
| 13 | 375px ও console | তালিকা, detail, ফর্ম, ড্যামেজ | অনুভূমিক overflow নেই; console error নেই | pass (ঠিক করার পরে) | নিচে Bug 4 |

## Bug (browser-এ পাওয়া ও ঠিক করা)
1. **Backend error key:** backend `credit_notes.errors.restock_invalid` ছুঁড়ত, যা lang ফাইলে ছিল না (কাঁচা key দেখাত)। UI-র `mode_invalid`-এ বদলানো হয়েছে।
2. **cost কলাম কখনো আসত না:** UI `cost_total` খুঁজত, backend দিত না। এখন `find()` শুধু `product.view_cost` থাকা user-কে `cost_at_sale × base_qty` দেয়।
3. **বাতিল ড্যামেজ আলাদা বোঝা যেত না:** void হওয়া note-এর ড্যামেজ সারি তালিকায় আগের মতোই দেখাত (শুধু ব্যাজের রং বদলাত)। এখন "বাতিল" লেখা ব্যাজ ও কাটা মূল্য আসে (`damages.blade.php`, `stock.fields.void`)।
4. **375px-এ ফর্মে overflow:** টেবিলের `sr-only` লেবেল cell-এর বাইরে ডানে ছিটকে পাতা চওড়া করত (scrollWidth ৬৯৯)। cell-এ `relative` দিয়ে ঠিক হয়েছে (৩৬০)।
5. **void banner লেবেল:** "যিনি করেছেন" লেখা ছিল বাতিলকারীর নামের জন্য। এখন `credit_notes.fields.voided_by` ("যিনি বাতিল করেছেন")।

## Browser-এ দেখা হয়নি (test দিয়ে প্রমাণিত)
- Stock না থাকলে note void আটকানো, audit ব্যর্থ হলে rollback, সমান্তরাল নম্বর (SQLite পারে না)।
- Filter-এর সব সংমিশ্রণ, ইংরেজি UI, `credit_note.void` ছাড়া user।

## পর্যবেক্ষণ
- Detail পাতায় "বাকি আগে ও পরে" জোড়া নেই (সংরক্ষিত নয়); শুধু এখনকার বাকি দেখায়।
- Stock লেনদেন তালিকায় "ক্রেডিট নোট" সূত্র লিংক নয়, শুধু লেখা।
- `credit_note.create` আছে অথচ `invoice.view` নেই, এমন user ফর্মে ইনভয়েস খুঁজতে "forbidden" পায় (ইনভয়েস খোঁজা `invoice.view` চায়)।
- ছোট UX: সঠিক মান বসালেও আগের error সেভ পর্যন্ত থেকে যায়।

## Cleanup
পরীক্ষার note, ইনভয়েস, ড্যামেজ, লট, ক্রয়, পণ্য, supplier, retailer ও অস্থায়ী role মুছেছি; counter শূন্যে ফিরিয়েছি। অস্থায়ী user audit log-এ বাঁধা, তাই নিষ্ক্রিয় করেছি। Dev server বন্ধ।
