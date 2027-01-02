# Test report: 026 Excel import

Spec: [026-excel-import.md](../specs/026-excel-import.md) · Date: 2027-01-01 · App: http://127.0.0.1:8791 (1366px ও 375px), আলাদা সাময়িক MySQL database (DemoSeeder), `manager@example.com`, `accountant@example.com` ও `sales@example.com` · automated: `tests/Feature/ExcelImportTest.php` ২২টা, পুরো suite ৫৯৩টা

| # | case | steps | expected | result |
|---|---|---|---|---|
| 1 | টেমপ্লেট | সরবরাহকারী বেছে download | `suppliers.xlsx` নামে | pass |
| 2 | ফাইল ছাড়া যাচাই | বাটনে চাপ | "আগে ফাইল বেছে নিন" | pass |
| 3 | যাচাই | ৩ সারি, ২টিতে ভুল | ১ সঠিক, ২ বাদ, কারণ লেখায়, ভুল সারি আগে | pass |
| 4 | সেভ | double click | একবারই সেভ, ইতিহাসে এক সারি | pass |
| 5 | একই ফাইল আবার | আবার আপলোড | আগের নাম বাদ পড়ে | pass |
| 6 | ভুলের তালিকা | ইতিহাস থেকে download | `.xlsx` নামে | pass |
| 7 | অনুমতি | accountant | ইতিহাস 200, ইমপোর্ট ও টেমপ্লেট 403 | pass |
| 8 | অনুমতি | sales | সব 403 | pass |
| 9 | 375px | তিনটি পাতা | অনুভূমিক scroll নেই | pass |

## সময় (MySQL, এই কম্পিউটারে)
৫,০০০ পণ্য: যাচাই ০.৬ সেকেন্ড, সেভ ৫৮ সেকেন্ড, memory ৬২ MB। ৫,০০০ শুরুর স্টক: সেভ ৫৮ সেকেন্ড। ৫০০ সারিতে প্রায় ৬ সেকেন্ড। hosting-এ request-এর সময়সীমা ৬০ সেকেন্ডের কম হলে ফাইল ভাগ করে দিতে হবে।

## সিদ্ধান্ত
- নতুন spreadsheet package যোগ করা হয়নি; PHP-র zip ও XML extension দিয়ে পড়া ও লেখা হয়।
- `import.run`-এর সাথে ওই তথ্যের নিজের অনুমতিও লাগে (যেমন পণ্যে `product.update`)।
- যে পণ্যের স্টক আগেই নড়েছে, তার শুরুর স্টক বাদ যায় (spec-এর ঝুঁকি ৬)।
- অন্য কেউ যাচাই করা ফাইল সেভ করতে পারে না।

## পরীক্ষা হয়নি
আসল Microsoft Excel-এ সেভ করা ফাইল (test-এ একই গঠন হাতে বানানো); আসল hosting-এর upload সীমা; dark mode।

## deploy
এই কম্পিউটারে `upload_max_filesize` ২ MB। ৫ MB ফাইল নিতে `upload_max_filesize` ও `post_max_size` অন্তত ৬ MB করতে হবে।

---

# দৃশ্যমান browser-এ পুনঃপরীক্ষা: 2027-01-02, বিকেল

- **Spec:** [026](../specs/026-excel-import.md)
- **App URL:** http://127.0.0.1:8010, database `nin_sales_demo`
- **User:** demo (Super Admin), accountant, counter, importer (শুধু import.run ও রিটেইলার)
- **Browser:** আলাদা Playwright script, দৃশ্যমান Chrome
- **ফল:** ২৬টার ২৬টা pass, upload-এর বার্তা ঠিক করার পর

| # | case | result | note |
|---|---|---|---|
| 1 | ৬টা টেমপ্লেট, সব কলাম আছে | pass | |
| 2 | ফাইল ছাড়া যাচাই | pass | |
| 3a-d | ১০ সারি, ১টা ভুল: preview-তে কিছু সেভ হয় না, ভুলের তালিকায় সারি ৮, double click-এ একবার সেভ, carton ও barcode ঠিক | pass | ৪টা case |
| 4a-d | আগে থাকা বা ফাইলে দুবার থাকা SKU, barcode, phone, সরবরাহকারী; কাছাকাছি নামে সতর্কতা | pass | ৪টা case |
| 5 | একই ফাইল আবার | pass | সব বাদ, সেভ বাটন বন্ধ |
| 6, 6b | শুরুর স্টক: ০, ঋণাত্মক, মেয়াদ ছাড়া, আগে দেওয়া আটকায়; formula-র শুধু মান পড়ে; পার হওয়া মেয়াদে সতর্কতা | pass | ২টা case |
| 7a, 7b | শুরুর বাকি, দোকান ও সরবরাহকারী | pass | |
| 10 | দুই tab-এ একই ফাইল | pass | দ্বিতীয়বার ০ সারি |
| 11, 11b | ভুল ফাইল (txt, নষ্ট xlsx, ANSI, ভুল header, খালি, ৫,০০১ সারি) ও সীমার চেয়ে বড় ফাইল | pass | 11b ঠিক করার পর |
| 12 | ইতিহাস ও filter | pass | |
| 13a, 13b | অনুমতি, ফাইলের public URL নেই, ক্রেডিট লিমিটের আলাদা অনুমতি | pass | |
| 14, C, M | চিহ্ন ও লেখা; বাদ দিন; dark ও 375px | pass | |

## যা ঠিক করা হয়েছে

- সার্ভারের সীমার (এখানে ২ MB) চেয়ে বড় ফাইলে কারণ বলা হতো না, আর বাটন চাপলে ভুল করে "আগে ফাইল বেছে নিন" আসত। এখন কারণ বলে, ঘর খালি হয়, আর পাতায় সার্ভারের আসল সীমা লেখা থাকে। ছবি ও রসিদের upload-এও একই বার্তা।
- "0-এর বেশি" ও "1-এর বেশি" এখন বাংলা সংখ্যায়।

## পরীক্ষা হয়নি

- আসল Microsoft Excel-এ সেভ করা ফাইল। VAT চালু রেখে অজানা VAT category আর মাঝপথে ব্যর্থ সেভ (9) শুধু automated test দেখে।
