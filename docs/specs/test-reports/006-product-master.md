# Test report: 006 Product master

Date: 2026-12-14 · 1440px ও 375px · `php artisan test`: 114 pass

## Browser: pass
- তালিকা: SKU, নাম, ক্যাটেগরি, ব্র্যান্ড, base unit, দাম, গড় কেনা দাম (Admin), স্টক "—", status
- খালি form: ৫টা ক্ষেত্র লাল ও বাংলা error (বাগ ঠিক করার পরে)
- wholesale (35) > MRP (30): হলুদ chip ও "তবুও সংরক্ষণ করুন" dialog
- Duplicate barcode: `এই বারকোড আগেই "Mineral Water 500ml" পণ্যে ব্যবহৃত হয়েছে।`
- Base + Carton (২৪) তৈরি; SKU অটো `P000002`; বাংলা অঙ্ক (৭০০) গৃহীত
- MRP ৩০ → ৩২: দামের ইতিহাসে ঠিক ১টা সারি
- নিষ্ক্রিয়/সক্রিয়; ব্যবহৃত ক্যাটেগরি মোছা আটকায়; cycle আটকায়
- Sales user (curl): /products, /products/1 → 200, cost HTML ও Livewire snapshot-এ নেই; /create, /edit, /categories, /brands → 403
- 375px: ছয় পাতায় অনুভূমিক scroll নেই; console error নেই

## Bugs found and fixed
1. খালি/ভুল form-এ উপরে "ভুলগুলো ঠিক করুন" দেখাত কিন্তু কোনো ক্ষেত্রে error বা লাল চিহ্ন ছিল না (`catch ValidationException` error bag ভরত না) → bag ভরা, regression test
2. `/products/{id}` ৩৭৫px-এ ৬৫৮px চওড়া (outer ও inner grid-এ কলাম সংজ্ঞা নেই, table কলাম টানত) → `grid-cols-[minmax(0,1fr)]`, form ও taxonomy-তেও সামঞ্জস্য

## Open / not run
- Name-prefix খোঁজ MySQL-এ index পায়, SQLite-এ নয়; "contains" ধাপ full scan
- ক্যাটেগরি/ব্র্যান্ডের নাম soft delete-এর পরেও আটকে থাকে (unique index)
- দামের ইতিহাসে শুধু বদলানো key; পরে সরানো unit-এর ইতিহাস দেখায় না
- ছবির service-এর error বার্তা ইংরেজি হার্ডকোড
- পণ্য তৈরির পরে পাতার title "নতুন পণ্য" থেকে যায় (edit মোডে); ক্যাটেগরি tab-এর সক্রিয় লিংক `href=""`; পণ্য মোছার পর toast নেই
- Native "Choose File / No file chosen" ইংরেজি (ব্রাউজারের নিজস্ব)
- ব্র্যান্ড পাতা, ছবি আপলোড, Lighthouse ব্রাউজারে চালানো হয়নি

Screenshots: 006-list.png, 006-form-errors.png, 006-detail.png, 006-detail-375.png
