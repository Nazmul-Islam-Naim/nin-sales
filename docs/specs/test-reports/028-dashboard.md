# Test report: 028 Dashboard

Spec: [028-dashboard.md](../specs/028-dashboard.md) · Date: 2027-01-01 · App: http://127.0.0.1:8791 (1366px ও 375px), আলাদা সাময়িক MySQL database (DemoSeeder), admin, manager, accountant, sales ও delivery user · automated: `tests/Feature/DashboardTest.php` ১৫টা

| # | case | steps | expected | result |
|---|---|---|---|---|
| 1 | admin | `/` | ১৬টি অংশ, লাভসহ | pass |
| 2 | manager | `/` | লাভ নেই | pass |
| 3 | accountant | `/` | টাকার অংশ ও বাকির তালিকা | pass |
| 4 | sales | `/` | আদায়, পাওনা, কম স্টক, মেয়াদ; লাভ, দেনা, ব্যালেন্স নেই | pass |
| 5 | delivery | `/` | শুধু নিজের ডেলিভারি, দাম নেই | pass |
| 6 | সময় বদল | এই মাস | কার্ড বদলায়, তালিকা বদলায় না | pass |
| 7 | চার্ট | hover ও "টেবিলে দেখুন" | একই অঙ্ক | pass |
| 8 | 375px | `/` | অনুভূমিক scroll নেই | pass |

## সময় (MySQL, ৫০,০০০ ইনভয়েস, ৩০০ দোকান)
সবচেয়ে ধীর অংশ "সবচেয়ে পুরোনো বাকি" ০.৫ সেকেন্ড (শুরুতে ৪ সেকেন্ড ছিল, ঠিক করা হয়েছে), "পাওনা" ও "লিমিট পার" প্রায় ০.২ সেকেন্ড, বাকি সব ৬০ ms-এর কম।

## সিদ্ধান্ত
- চার্ট সব সময় শেষ ৩০ দিন দেখায়, "এই সপ্তাহ" বাছলে শেষ ৭ দিন। নইলে মাসের ১ তারিখে একটাই bar থাকত।
- সেরা তালিকা "আজ" বাছলেও এই মাসের।
- Sales role-এ `report.sales` নেই, তাই বিক্রির কার্ড ও চার্ট দেখে না। রোল পাতায় দিলে নিজে থেকেই আসবে।
- `dashboard.view` ছাড়া `/` প্রথম অনুমোদিত পাতায় নিয়ে যায়। মেনুর আগের test-গুলো তাই `/account` পাতায় পরীক্ষা করে।

## পরীক্ষা হয়নি
dark mode চোখে দেখা; ব্যর্থ ব্যাকআপের সতর্কতা browser-এ।

## Automated suite
সব spec মিলিয়ে ৬০৭টা test, সবগুলো পাস (2027-01-01)।

---

# দৃশ্যমান browser-এ পুনঃপরীক্ষা: 2027-01-02, বিকেল

- **Spec:** [028](../specs/028-dashboard.md)
- **App URL:** http://127.0.0.1:8010, database `nin_sales_demo`
- **User:** demo (Super Admin), manager, accountant, sales, driver2, nosalary, counter, nodash, nopower
- **Browser:** আলাদা Playwright script, দৃশ্যমান Chrome
- **ফল:** ১৭টার ১৭টা pass। কোড বদলাতে হয়নি

| # | case | result | note |
|---|---|---|---|
| 1a-c | কার্ড ও তালিকা, আলাদা হিসাবের সাথে | pass | ৩টা case |
| 2a, 2b | Manager লাভ দেখে না; Sales লাভ, দেনা, ব্যালেন্স দেখে না | pass | |
| 3 | বেতন লুকানো থাকলে লাভও লুকানো | pass | |
| 4 | চালক শুধু নিজের ডেলিভারি দেখে, দাম নেই | pass | |
| 5a, 5b | এই মাস, এই সপ্তাহ (শনিবার থেকে) | pass | ডেমোর মাসের সব বিক্রি আজকের, তাই অঙ্ক একই |
| 7 | ১ মিনিটের cache, "নতুন করে আনুন" | pass | |
| 8a, 8b | চার্টের টেবিল ৩০ দিন; সেরা তালিকায় কস্ট নেই | pass | |
| 10a, 10b | ২৪টা link খোলে; বাটন অনুমতি অনুযায়ী | pass | |
| 11 | `dashboard.view` ছাড়া প্রথম অনুমোদিত পাতা; কিছুই না থাকলে বার্তা | pass | |
| 13a, M | English; dark ও 375px | pass | |

## জেনে রাখুন

- Accountant-এর `product.view_cost` নেই, তাই লাভের কার্ড দেখে না।

## পরীক্ষা হয়নি

- একটা অংশ ব্যর্থ হলে (6), খালি database (9) আর ব্যর্থ backup-এর সতর্কতা শুধু automated test দেখে।
