# Test report: 009 Cash and bank accounts

Spec: [009-cash-bank-accounts.md](../specs/009-cash-bank-accounts.md) · Contract v2 · Date: 2026-12-15 · App: http://localhost:8767 (1440px ও 375px) · `php artisan test`: 178 pass

## Browser
| # | case | steps | expected | result | note |
|---|---|---|---|---|---|
| 1 | Cash seed | `/accounts` | একটি "Cash" account (ক্যাশ), ব্যালান্স ৳ ০, মোট সারি | pass | |
| 2 | খালি form | `/accounts/create` → সংরক্ষণ | নামে বাংলা error, ধরন "ব্যাংক" লক | pass | `009-form-errors.png` |
| 3 | bank তৈরি + Ctrl+S | ABC Bank, নম্বর ১২৩৪৫৬৭৮৯০, শুরুর ব্যালান্স 10000 | তালিকায় ৳ ১০,০০০, মোট ৳ ১০,০০০ | pass | |
| 4 | from == to | transfer form, একই account | আটকায়, **বাংলা** error | pass (fix-এর পরে) | বাগ 1 নিচে |
| 5 | preview ও সতর্কতা | Cash→ABC Bank 500 | দুই account-এর বর্তমান ও পরের ব্যালান্স, হলুদ chip "এতে Cash ঋণাত্মক হবে। তবুও সংরক্ষণ করা যাবে।" | pass | |
| 6 | ঋণাত্মক-origin transfer সংরক্ষণ | সংরক্ষণ | `TRF-000001` তৈরি, সতর্কতা toast | pass | |
| 7 | তালিকা ও মোট | `/accounts` | Cash −৳ ৫০০ ("ঋণাত্মক" লেখা), ABC ৳ ১০,৫০০, মোট ৳ ১০,০০০ অপরিবর্তিত | pass | `009-list.png` |
| 8 | void: কারণ ছাড়া | বাতিল → বাতিল করুন | আটকায়, "বাতিলের কারণ লিখতে হবে।" | pass (fix-এর পরে) | বাগ 2 নিচে |
| 9 | void: কারণ সহ | কারণ লিখে বাতিল | সারিতে "বাতিল" ব্যাজ ও কারণ, কোনো বোতাম নেই | pass | |
| 10 | void-এর পরে ব্যালান্স | `/accounts/2` | ABC ৳ ১০,০০০, ইতিহাসে এন্ট্রি নেই, শুরু = শেষ | pass | `009-detail.png` |
| 11 | Cash-এর সুরক্ষা | `/accounts/1` ও edit | "ডিফল্ট" ব্যাজ, নিষ্ক্রিয়/মোছা বোতাম নেই, type লক | pass | |
| 12 | 375px | তালিকা ও transfer পাতা | অনুভূমিক overflow নেই | pass | `009-list-375.png`, `009-transfers-375.png` |
| 13 | console | সব পাতা | error নেই | pass | |

## বাগ ও fix
1. **ইংরেজি validation বার্তা:** একই account বাছলে বার্তা আসছিল ইংরেজিতে ("The যে অ্যাকাউন্টে field and … must be different.")। কারণ `lang/{bn,en}/validation.php`-এ `different` ও `gt` নিয়মের বার্তা ছিল না। দুই ভাষায় যোগ করা হয়েছে।
2. **void-এর ভুল বার্তা:** কারণ না দিলে "শুরুর ব্যালান্স বা তারিখ বদলাতে কারণ লিখতে হবে।" আসছিল (opening balance-এর বার্তা)। নতুন key `accounts.errors.void_reason_required` যোগ করে `Transfers.php` ও `TransferService::void` ঠিক করা হয়েছে। service-এ attribute হিসেবে সরাসরি ইংরেজি "reason" শব্দ যাচ্ছিল, সেটাও বাংলা attribute নাম ব্যবহার করে। `AccountsUiTest`-এর একটি assertion ভুল বার্তাটাকেই "সঠিক" ধরেছিল, সেটা ঠিক করা হয়েছে। ঠিক করার পরে ১৭৮টি test পাস।

## Browser-এ পরীক্ষা হয়নি
- Opening balance বদলে reason চাওয়া (activity থাকলে): `AccountsUiTest` ও `AccountsTest`-এ প্রমাণিত।
- Activity থাকা account মোছা, নিষ্ক্রিয় করার পর picker থেকে বাদ: `AccountsTest`-এ fake source দিয়ে প্রমাণিত।
- `account.view/manage/transfer` ছাড়া user-এর menu ও 403: test-এ প্রমাণিত।
- Transfer তালিকার filter (account, তারিখ, status)।

## পর্যবেক্ষণ (বাগ নয়)
- Validation error ঠিক করে নতুন মান বাছলেও পুরনো error সংরক্ষণ চাপা পর্যন্ত থেকে যায় (spec 008-এও একই)।
- Create-এর পরে tab-এর title "নতুন …" থেকে যায় (spec 007, 008-এও একই)।
- আমার প্রথম ক্লিক ফর্মের আপডেট শেষ হওয়ার আগেই গিয়েছিল। সেটা পরীক্ষার তাড়াহুড়ো ছিল, app-এর বাগ নয়।

## পরিষ্কার করা
পরীক্ষার bank account ও transfer মুছে ফেলা হয়েছে এবং `counters`-এর `transfer`, `retailer`, `supplier` শূন্যে ফিরিয়ে দেওয়া হয়েছে। Seed-এর Cash account আছে। অস্থায়ী user audit log-এ বাঁধা (insert-only), তাই মোছা যায়নি; তাকে নিষ্ক্রিয় করা হয়েছে। Dev server বন্ধ।
