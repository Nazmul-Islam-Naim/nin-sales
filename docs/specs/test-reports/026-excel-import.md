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
