# Test plan: 006 Product master

Contract v1। Backend: `tests/Feature/ProductsTest.php` (15)।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | base + carton unit, UnitConverter | unit | backend | ProductsTest |
| 2 | ঠিক একটা base unit | unit | backend | ProductsTest |
| 3 | SKU অটো; duplicate SKU/barcode-এ সংঘর্ষকারী পণ্যের নাম | unit | backend | ProductsTest + manual |
| 4 | দাম বদলে ঠিক ১টা price_changed, অন্য বদলে নেই | unit | backend | ProductsTest + manual |
| 5 | avg_cost কম অনুমতির user-এর কাছে পৌঁছায় না | API | backend+frontend | ProductsTest (HTML) + curl |
| 6 | wholesale > MRP সতর্কতা ও confirm | component | frontend | manual |
| 7 | লেনদেনযুক্ত পণ্য মোছা যায় না, deactivate চলে | unit | backend | ProductsTest (test double) |
| 8 | ক্যাটেগরি cycle ও in-use delete | unit | backend | ProductsTest + manual |
| 9 | ProductLookup (barcode, SKU, নাম), EXPLAIN | unit | backend | ProductsTest |
| 10 | ছবির যাচাই, resize, পুরনো ফাইল মোছা | unit | backend | ProductsTest |
| 11 | list search/filter/pagination, cost কলাম | component | frontend | manual |
| 12 | অনুমতি ছাড়া 403 | API | backend | ProductsTest + curl |
| — | খালি form-এ প্রতিটা ক্ষেত্রের error | component | frontend | ProductsTest (regression) |
| — | সব পাতা row সহ render | component | backend | ProductsTest |

## Not tested
- Name-prefix খোঁজ index পায় কি না (শুধু MySQL-এ; test SQLite-এ)।
- Livewire-এর ছবি upload ভুল ফাইল (Form-এর `mimes`/`max` বাংলা, ব্রাউজারে চালানো হয়নি)।
- ব্র্যান্ড CRUD ব্রাউজারে (ক্যাটেগরির একই কোড, service-এ test আছে)।
- Sales user ব্রাউজারে (curl ও test-এ প্রমাণিত)।
