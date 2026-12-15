# Test report: 011 Stock

Spec: [011-stock.md](../specs/011-stock.md) · Contract v1 · Date: 2026-12-15 · App: http://localhost:8769 (1440px ও 375px) · `php artisan test`: 242 pass

এই spec-এ spec 010-এর ক্রয় ও void প্রথমবার **আসল writer** দিয়ে browser-এ চালানো হয়েছে।

## Browser
| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | খালি stock তালিকা | `/stock` | সব পণ্য "স্টক শেষ", header-এ মূল্য ৳ ০ | pass | |
| 2 | ক্রয় থেকে stock বাড়া | Mt Rice ৩০ @১০ (ক্রয় ফর্ম, F2) | তালিকায় ৩০ ("২ Carton ৬ Piece"), min ২০ তাই "স্টকে আছে", ১ লট | pass | |
| 3 | মেয়াদ-ট্র্যাক, দুই লট | Mt Yogurt ৫ (মেয়াদ ০১ মার্চ ২০২৭) ও ৪ (মেয়াদ ৩০ ডিসে ২০২৬) | মোট ৯, ২ লট, কাছের মেয়াদ ৩০ ডিসে, "শিগগির মেয়াদ শেষ"; header ৳ ৪৮৮ (৩০০+১০০+৮৮) | pass | |
| 4 | ক্রয় void (আসল writer) | `PUR-000003` void | Yogurt ৫ ফেরে; history-তে "ক্রয় +৪" ও "ক্রয় বাতিল −৪", ক্রয়ের লিংক | pass | spec 010-এর দীর্ঘদিনের খোলা বিষয় এখন মিটেছে |
| 5 | গণনা: খালি ও ভুল পরিমাণ | খালি, `abc` | বাংলা error, কাঁচা key নয়; কিছু সেভ হয় না | pass | |
| 6 | গণনা: সব সমন্বয় | Mt Rice ২৭ (সিস্টেম ৩০) → "সব পার্থক্য সমন্বয়" | ডায়ালগে "−৩ (স্টক ৩ কমবে)"; নিশ্চিতের পর "সমন্বয় হয়েছে", বোতাম নেই, stock ২৭, history-তে "গণনার সমন্বয় −৩, তাকে কম" | pass | |
| 7 | ড্যামেজ | খালি; পরিমাণ ৯৯; পরিমাণ ২ | বাংলা error; "Mt Yogurt-এর স্টক যথেষ্ট নয়। ৯৪ কম আছে।"; সংরক্ষণে লোকসান ৳ ৪০, stock ৫→৩, header ৳ ৩৩০ | pass | |
| 8 | পণ্যের পাতা | `/products`, `/products/6`, filter | তালিকায় আসল stock; detail-এ chip, লট-অনুযায়ী stock, সাম্প্রতিক লেনদেন; "স্টক শেষ" filter শুধু ০-stock | pass | |
| 9 | 375px | stock, movements, counts, damages, products, product detail | অনুভূমিক overflow নেই | pass | `011-stock-375.png`, `011-counts-375.png` |
| 10 | console | সব পাতা | error নেই | pass | |
| 11 | গণনা: per-row সমন্বয় | Mt Rice ৩০ (সিস্টেম ২৭) → সারির "সমন্বয়" | ডায়ালগে "+৩ (স্টক ৩ বাড়বে)"; নিশ্চিতের পর stock ৩০ | pass | |

## বাগ ও fix
1. **ড্যামেজ ফর্মে অর্থহীন প্রথম বিকল্প:** "কারণ" ঘরের প্রথম বিকল্প ছিল "সব কারণ" (তালিকার filter-এর লেখা)। এখন "কারণ বাছুন" (`stock.fields.choose_reason`, bn ও en)। আচরণ আগের মতোই (খালি পাঠালে "একটি কারণ বাছুন।" error)।

## Browser-এ পরীক্ষা হয়নি
- `stock.view`, `stock.adjust`, `damage.create` ছাড়া user-এর 403 ও menu: `StockTest` ও `StockUiTest`-এ প্রমাণিত।
- Movement তালিকার filter (পণ্য, ধরন, তারিখ), মেয়াদোত্তীর্ণ filter, "কম" (low stock) filter, ইংরেজি ভাষা।
- সত্যিকারের সমান্তরাল বিক্রি (acceptance 4): SQLite পারে না; test শুধু lock-এর অবস্থান প্রমাণ করে।
- `stock:verify` command: test-এ প্রমাণিত, হাতে চালানো হয়নি।

## পর্যবেক্ষণ (বাগ নয়)
- গণনায় বাড়ানো stock "মেয়াদহীন সমন্বয় লট"-এ যায়, তাই মেয়াদহীন পণ্যে একটি গণনার পরে লট সংখ্যা ২ হয় (spec-এর নিয়ম অনুযায়ী)।
- মোবাইলে মূল "স্টক" কলামটা প্রথম দৃশ্যে ডানে ঢাকা পড়ে, টেবিল কার্ডের ভেতরে স্ক্রল হয়।
- `product.view_cost` থাকলে পণ্যের তালিকা প্রতি পণ্যে আলাদা `avg_cost` query চালায় (spec 006-এর পুরনো ব্যাপার, stock query প্রভাবিত নয়)। `StockQuery::breakdown()`-ও সারি-প্রতি একটি ছোট query চালায়।
- Damage-এর audit এখন `stock.adjusted` key দিয়ে (আলাদা `damage.created` key নেই)।
- আমার প্রথম দুটি ক্লিক ঘর sync-এর আগে গিয়েছিল এবং একটি locator ভুল সারি ধরেছিল। এগুলো পরীক্ষার তাড়াহুড়ো, app-এর বাগ নয়।

## পরিষ্কার করা
পরীক্ষার লট, movement, গণনা, ড্যামেজ, ক্রয়, পণ্য, category ও supplier মুছে ফেলা হয়েছে; `counters` শূন্যে ফেরানো হয়েছে। আগে থেকে থাকা দুটি পণ্য অক্ষত। অস্থায়ী user `manualtest011@example.test` audit log-এ বাঁধা (insert-only), তাই নিষ্ক্রিয় করা হয়েছে। Dev server বন্ধ।
