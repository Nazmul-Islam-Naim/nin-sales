# Test report 029: Public catalog website

- **Spec:** [029](../specs/029-public-catalog-website.md)
- **তারিখ:** 2027-01-02
- **App:** http://127.0.0.1:8010, demo database (`nin_sales_demo`), দৃশ্যমান Chrome

| # | case | expected | result | note |
|---|---|---|---|---|
| 1 | ওয়েবসাইট বন্ধ, ক্রেতা `/shop` খোলে | 404, login পাতা আগের মতো | pass | |
| 2a | `counter` user | settings 403, বন্ধ site 404 | pass | |
| 2b | মালিক চালু করেন | চালু হয়, audit log-এ থাকে | pass | |
| 3 | বন্ধ অবস্থায় মালিক দেখেন | সতর্ক banner, পাঠানোর বোতাম নেই | pass | |
| 4a, 4b | তালিকা ও pagination | ২৪টা, পরের পাতায় ১১টা | pass | মোট ৩৫ |
| 4c | পণ্য লুকানো | তালিকায় নেই, পাতা 404 | pass | |
| 5 | Category, তার ভেতরে search, ইংরেজি search | ঠিক পণ্য আসে | pass | |
| 6 | HTML-এ পাইকারি বা কেনা দাম | নেই | pass | ৪টা পণ্যের পাতা |
| 6b | পণ্যের ছবি | আসে | pass | আগে `storage:link` ছিল না |
| 7a, 7b | যোগ, বদল, সরানো | বাংলা অঙ্ক ও ভগ্নাংশ চলে, `abc` আটকায় | pass | |
| 8 | অনুরোধ পাঠানো | line ও MRP জমা, stock ও invoice একই | pass | |
| 9 | নাম ফাঁকা, phone ভুল | বার্তা আসে, লেখা থেকে যায় | pass | |
| 10a | ভুল যোগফল | জমা হয় না, নতুন অঙ্ক | pass | |
| 10b | লুকানো ঘর পূরণ | "পেয়েছি" দেখায়, জমা হয় না | pass | |
| 11 | Double click, back বোতাম | একটাই অনুরোধ | pass | |
| 12a | English | লেখা বদলায় | pass | |
| 12b, 12c | 375px, 768px, dark mode | কিছু কাটে না | pass | 320px-এ header তিন সারি |

## ঠিক করা হয়েছে
- Phone-এ header-এ প্রতিষ্ঠানের নাম এক অক্ষর করে ভেঙে যেত। এখন নাম আলাদা সারিতে।

## শুধু automated test-এ
- ঘণ্টায় সীমা: প্রতি phone-এ ৫টা, প্রতি IP-তে ১০টা। যোগ করার পর লুকানো পণ্য বাদ পড়া। Sub-category।

Automated: `tests/Feature/ShopTest.php` ১৪টা, পুরো suite ৬৭৭/৬৭৭।
