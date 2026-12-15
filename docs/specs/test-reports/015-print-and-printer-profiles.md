# Test report: 015 Print and printer profiles

Spec: [015-print-and-printer-profiles.md](../specs/015-print-and-printer-profiles.md) · Contract v1 · Date: 2026-12-15 · App: http://localhost:8773 (1280px ও 375px) · `php artisan test`: 393 pass

`window.print()` browser-এ সত্যিকারের ডায়ালগ খোলে, তাই পরীক্ষায় সেটাকে গণনার হুকে বদলে ডাকা হয়েছে (কখন, কতবার, আর তখন ফন্ট লোড হয়েছে কি না দেখতে)। **আসল থার্মাল 58/80 mm ও A4 প্রিন্টারে ছাপা এখানে পরীক্ষা হয়নি**; spec-এর deploy note অনুযায়ী go-live-এর আগে একবার ম্যানুয়াল চেকলিস্ট চালাতে হবে।

## Browser
| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | Hub কার্ড ও K4 পাতা | `/settings`, `/settings/printer` | কার্ড `/settings/printer`-এ যায়; ডিফল্ট প্রোফাইল ব্যাজ ও live preview | pass | |
| 2 | validation | খালি নাম, একই নাম, ফন্ট ৩০, মার্জিন ৫০ | সব বার্তা বাংলায়, কাঁচা key নয় | pass | |
| 3 | তৈরি ও preview | `Office A4`, A4, ফন্ট ১১, মার্জিন ১০, footer | তালিকায় "A4 · ১১ pt"; preview-তে footer | pass | K4-তে Ctrl+S সেভ করে না, "সংরক্ষণ" বোতাম লাগে |
| 4 | ডিফল্ট ও মোছা | "ডিফল্ট করুন"; মোছা | ব্যাজ সরে; ডিফল্ট প্রোফাইলে "মুছুন" বোতাম নেই; ডায়ালগে নিশ্চিতকরণ; শেষ প্রোফাইলে মুছুন নেই | pass | |
| 5 | ইনভয়েস প্রিন্ট (80 mm) | `/invoices/5/print` | `@page { size: 80mm auto; margin: 2mm }`; ফন্ট (Noto Sans Bengali ও Fira Sans ৪০০/৫০০/৬০০) `loaded`; `print()` একবার, তখন ফন্ট `loaded` | pass | |
| 6 | পুনরায় প্রিন্ট | একই ইনভয়েস দ্বিতীয় ও তৃতীয়বার | "পুনরায় প্রিন্ট" ব্যান্ড; audit `copy_no` ১/২/৩, `is_reprint` false/true/true; `print_count` ৩ | pass | |
| 7 | রসিদ ও ক্রেডিট নোট | `PAY-000001/receipt`, `CN-000001/print` | আদায় রসিদ (অ্যাকাউন্ট নাম `Cash`, নম্বর নয়); ক্রেডিট নোট; "এরপর বাকি" ৳৮৫ (১৪৮.৫০ − ১৩.৫০ − ৫০) | pass | |
| 8 | A4 প্রোফাইল | `?profile=2` | `@page { size: A4; margin: 10mm }`; টেবিলে এমআরপি, দাম, মোট কলাম; "পুনরায় প্রিন্ট" ব্যান্ড | pass | |
| 9 | অজানা প্রোফাইল | `?profile=999` | 404 | pass | |
| 10 | test print | `/settings/printer/test?profile=1` | স্কেল পরীক্ষার রুলার; `print()` ডাকা হয় না; `print_count` ও audit অপরিবর্তিত | pass | |
| 11 | print media | `emulateMedia print` | উপরের "প্রিন্ট" বার লুকায় | pass | |
| 12 | cost ফাঁস | তিনটি print পাতার HTML স্ক্যান | `cost_at_sale`, `avg_cost`, `unit_cost`, "লাভ", "খরচ", "ক্রয়মূল্য" কিছুই নেই | pass | সীমিত user-এর ইনভয়েস প্রিন্টেও |
| 13 | বোতাম বসানো | ইনভয়েস detail, পেমেন্ট তালিকা, ক্রেডিট নোট detail | লিংক `invoices.print`, `payments.receipt` (PAY- নম্বরে), `credit-notes.print`; `?profile=` ডিফল্ট প্রোফাইলের; একটি প্রোফাইল থাকলে picker নেই | pass | |
| 14 | সীমিত user (`invoice.view/print`, `payment.view`, `credit_note.view`, `retailer.view`) | print, `/settings/printer`, `/settings/printer/test`, `/stock` | print ২০০; বাকি তিনটি 403; Hub কার্ড নেই | pass | console-এর 403 ইচ্ছাকৃত |
| 15 | 375px ও console | K4 (তালিকা ও ফর্ম), ইনভয়েস, পেমেন্ট, ক্রেডিট নোট, Hub | overflow নেই; console error নেই | pass | নিচের পর্যবেক্ষণ দেখুন |

## Bug
Browser-এ app code-এর কোনো বাগ মেলেনি। একটি ফাঁক ছিল: নতুন audit action দুটির (`printer_profile.saved`, `printer_profile.deleted`) লেবেল `lang/{bn,en}/audit.php`-এ ছিল না, ফলে audit লগে কাঁচা key দেখাত। যোগ করা হয়েছে।

## Browser-এ দেখা হয়নি
- আসল থার্মাল 58 mm, 80 mm ও A4 প্রিন্টারে ছাপা (ম্যানুয়াল চেকলিস্ট)। ৫৮ মিমি ও কাস্টম প্রস্থের CSS-ও শুধু test দিয়ে প্রমাণিত।
- browser-এর "margins/scale/headers" বিকল্প মেনে চলা।
- Void ইনভয়েসের "বাতিল" নোট ও `visible_fields`-এর সব সংমিশ্রণ (test দিয়ে প্রমাণিত)।
- VAT/BIN লাইন (spec 024)।

## পর্যবেক্ষণ
- Print পাতা কাগজের মাপে (A4 প্রোফাইলে প্রায় ৭৯৩px)। ৩৭৫px ফোনে দেখলে তা চওড়া ও অনুভূমিক scroll হয়। এটা কাগজের পাতা, রেসপন্সিভ পাতা নয়।
- রসিদ ও ক্রেডিট নোটের "এরপর বাকি" মানে এখনকার বাকি। পুরনো রসিদ আবার ছাপলে আজকের বাকি আসে।
- আসল print পাতায় প্রোফাইল picker নেই (বদলে পাতা আবার লোড হলে প্রিন্ট গোনা হয়ে যেত)। প্রোফাইল বাছা হয় document পাতার বোতামের পাশের picker থেকে (একের বেশি থাকলে)।
- প্রোফাইলের `copies` অনুযায়ী এক প্রিন্টে একাধিক কপি আসে, কিন্তু `print_count` একবারই বাড়ে।
- Company লোগোটি আগের spec 025-এর পরীক্ষার ছবি, এখানে একটি নীল চতুর্ভুজ।

## Cleanup
পরীক্ষার ইনভয়েস, পেমেন্ট, ক্রেডিট নোট, লট, ক্রয়, পণ্য, supplier, retailer ও অস্থায়ী role মুছেছি; counter শূন্যে ফিরিয়েছি। প্রোফাইল তালিকা আবার শুধু ডিফল্ট `Counter 80mm`। Audit লগের সারি মোছা যায় না (insert-only), তাই ছয়টি `invoice.printed` ও প্রোফাইলের সারি থেকে গেছে। অস্থায়ী user দুটি নিষ্ক্রিয়। Dev server বন্ধ।
