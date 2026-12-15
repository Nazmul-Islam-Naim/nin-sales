# Test report: 012 Order and invoice

Spec: [012-order-and-invoice.md](../specs/012-order-and-invoice.md) · Contract v1 · Date: 2026-12-15 · App: http://localhost:8770 (1440px ও 375px) · `php artisan test`: 284 pass

এই spec-এ stock, retailer-এর বাকি, cost গোপনীয়তা ও নম্বর একসঙ্গে জড়ানো। তাই cost লুকানো `product.view_cost` ছাড়া একটি সীমিত user দিয়েও আসল HTML ও Livewire snapshot-এ যাচাই করা হয়েছে।

## Browser
| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | খালি তালিকা ও ফর্ম | `/invoices`, `/orders/create`, F2 | খালি অবস্থা; বাংলা error (retailer, আইটেম); "এখন পরিশোধ" ঘর নেই | pass | recorder এখনো অনুপস্থিত |
| 2 | retailer থেকে নতুন অর্ডার | retailer detail → "নতুন অর্ডার" | `?retailer=` দিয়ে preselect; বাকি, লিমিট ও অবশিষ্ট দেখায় | pass | |
| 3 | সারি যোগ | পণ্য বাছা | "স্টকে আছে", তালিকা দাম, দাম সম্পাদনাযোগ্য (boss) | pass | |
| 4 | stock ও limit সতর্কতা | পরিমাণ ৫০ | short badge, সেভ বন্ধ, দুটি সতর্কতা | pass | |
| 5 | দাম, ছাড় ও মোট | দাম বদল, সারি ছাড়, ১০% ইনভয়েস ছাড় | subtotal ৳৮৬, ছাড় ৳১৩.১০, মোট ৳৭২.৯০; মেয়াদোত্তীর্ণ লট বাদ ("আছে ১০") | pass | |
| 6 | সেভ (F2) | F2 | `INV-000001`; লট #৭ থেকে বিক্রি (মেয়াদোত্তীর্ণ নয়); boss cost ও লাভ দেখে | pass | |
| 7 | বাকি, ledger ও stock | retailer detail, stock | বাকি ৳৭২.৯০; ledger-এ `INV-000001`; stock কমে; history-তে "বিক্রি" | pass | |
| 8 | over-limit | বাকি লিমিট ছাড়ালে F2 | নিশ্চিতকরণ ডায়ালগ; "ফিরে যান"-এ কিছু সেভ হয় না | pass | |
| 9 | over-limit নিশ্চিত | নিশ্চিত | `INV-000002`, "লিমিট পার" badge; নম্বর গ্যাপহীন | pass | |
| 10 | cost গোপনীয়তা (তালিকা, বিস্তারিত) | সীমিত user | cost/লাভ কলাম ও শব্দ নেই; HTML ও Livewire snapshot-এ `cost_at_sale`, `avg_cost` নেই; void বোতাম নেই | pass | |
| 11 | সীমিত user, ফর্ম ও 403 | `/orders/create`, `/stock`, `/purchases`, `/suppliers` | দাম read-only; HTML ও snapshot-এ cost নেই; nav-এ শুধু অনুমোদিত item; বাকি পাতা 403 | pass | console-এর 403 ইচ্ছাকৃত |
| 12 | void | `INV-000001` | খালি কারণে error; কারণ দিলে banner (কারণ/user/সময়); stock ফেরে; বাকি কমে; নম্বর ব্যবহৃতই থাকে | pass | |
| 13 | 375px ও console | চারটি পাতা | অনুভূমিক overflow নেই; console error নেই | pass | `012-order-form-375.png`, `012-invoice-375.png`, `012-invoice-list.png`, `012-invoice-detail.png` |

## Bug
- Browser-এ app code-এর কোনো বাগ মেলেনি।
- ছোট উন্নতি: stock movements-এ বিক্রির source আগে শুধু লেখা "ইনভয়েস" ছিল। এখন `invoice.view` থাকলে `/invoices/INV-…`-এ লিংক হয় (`Stock\Movements` ও তার view)।

## Browser-এ দেখা হয়নি (test দিয়ে প্রমাণিত বা পরবর্তী spec-এ)
- Esc দিয়ে বেরোনোর প্রশ্ন, তালিকার filter, ইংরেজি UI।
- Credit note বা delivery থাকলে void আটকানো (fake seam; spec 014/017/019)।
- আসল payment গ্রহণ (spec 013), print (015), VAT ও fiscal year (024)।
- সমান্তরাল নম্বর: SQLite পারে না; test শুধু লক-এর অবস্থান ও গ্যাপহীন ক্রম প্রমাণ করে।

## পর্যবেক্ষণ
- Stock list-এর মোটে মেয়াদোত্তীর্ণ লট ধরা হয় (spec 011-এর আচরণ), কিন্তু বিক্রিতে বাদ।
- `InsufficientStock`-এর বার্তার "available N" অংশ service থেকে ইংরেজিতে আসে।
- UI-র বোতাম `invoices.print`, `credit-notes.create`, `deliveries.create` route থাকলেই দেখায়; spec 014, 015, 019-এ নাম মিলিয়ে নিতে হবে।

## Cleanup
পরীক্ষার ইনভয়েস, লট, movement, ক্রয়, পণ্য, supplier, retailer ও অস্থায়ী role মুছেছি; counter শূন্যে ফিরিয়েছি। অস্থায়ী user audit log-এ বাঁধা, তাই নিষ্ক্রিয় করেছি। Dev server বন্ধ।
