# Test report: 025 Settings and company profile

Date: 2026-12-14 · 1440px ও 375px · `php artisan test`: 99 pass

## Browser: pass
- Company: খালি নাম বাংলা error; ভুয়া `.png` "লোগো একটি ছবি হতে হবে।"; আসল ৯০০×৩০০ ছবি সংরক্ষণে ৪০০×১৩৩, random নাম; BIN লুকানো (tax mode off)
- Audit: ৫টা `settings.changed` row, প্রতি বদলানো key-এ একটা (অপরিবর্তিত currency_symbol-এর row নেই)
- Security: ২ ও ১০০ নাকচ (inline বাংলা error); ৩ ও ৫ সংরক্ষণ; এরপর ৩টা ভুল চেষ্টার পর ৪র্থ `locked`
- Backup: "এখনই ব্যাকআপ" দুই ফাইল তৈরি; admin download 200; `..%2F.env` ও অজানা নাম 404; guest 302; Sales user সব ৪ পাতায় 403
- Hub: status লাইন (সর্বোচ্চ ৩ বার ভুল, শেষ ব্যাকআপ), VAT ও Printer ধূসর "শীঘ্রই"
- 375px: চার পাতায় অনুভূমিক scroll নেই (scrollWidth 360); console error নেই

## Bugs found and fixed
1. "এখনই ব্যাকআপ"-এর ফল ইংরেজি ও server-এর ফোল্ডার পথ দেখাত (ব্যর্থ হলে exception লেখাও) → UI-তে শুধু অনূদিত বার্তা
2. Guest কোনো forbidden URL (`/storage/...`) খুললে 500: `errors.403` app layout ব্যবহার করত, যা user ছাড়া ভাঙে (spec 003 থেকে ছিল) → guest-এ guest layout, নতুন test
3. spec 001-এর `test_backup_run_creates_files_prunes_old` test শেষে আসল `storage/backups`-এর ফাইল মুছত → অস্থায়ী storage path
4. সব settings পাতার title "বিক্রয় ম্যানেজার | বিক্রয় ম্যানেজার" ছিল → প্রতি পাতার নিজের নাম

## Open / not run
- Invoice-এ company নাম/footer/logo (spec 015) ও warning days (011/013/017): সংরক্ষণ ও পড়া কাজ করে, ব্যবহারকারী spec অবিল্ট
- Validation বার্তায় `:min/:max` ইংরেজি অঙ্ক (প্রকল্প-জুড়ে একই, আলাদা কাজ)
- Audit-এর "রেকর্ড" ঘরে entity type অনুবাদহীন (spec 005 ডিজাইন)
- Hosting-এ `storage:link` ও `mysqldump`; scheduled backup মাঝপথে ব্যর্থ হলে আধা ফাইল ৭ দিন ডিস্কে থাকে (তালিকায় দেখা যায় না)
- Lighthouse

Screenshots: 025-audit.png, 025-hub-375.png
