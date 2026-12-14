# ADR 0002: Balance হিসাব করা হয়, সংরক্ষণ নয়; edit/delete নেই, void/reverse

**Status:** proposed

## Context
Retailer/Supplier due ও Account balance টাকার হিসাব। ভুল balance মানে ভুল ব্যবসায়িক সিদ্ধান্ত। Invoice/Payment/Purchase edit বা delete নেই (PRD §6.5)।

## Options
1. Balance column সংরক্ষণ ও প্রতি লেনদেনে আপডেট: দ্রুত পড়া, কিন্তু অমিল হলে ধরা কঠিন।
2. লেনদেন থেকে হিসাব (SUM), কোনো balance column নেই: সবসময় সঠিক ও যাচাইযোগ্য। ২–৫ জন ব্যবহারকারী ও ছোট ডেটায় ধীর হবে না, তবে index লাগবে।

## Decision
Option ২। `opening` + Σ active লেনদেন। `status in (active, void/reversed)` দিয়ে বাতিল বাদ।

## Consequences
- সব balance query একটা `BalanceService`-এ, বাকি কোড সেখান থেকে নেবে।
- (`retailer_id`, `status`), (`account_id`, `status`, তারিখ) index আবশ্যক। Dashboard/report-এ ধীর হলে নির্দিষ্ট query-তে cache, সংরক্ষিত balance নয়।
- উল্টানো: পরে materialized balance যোগ করা যায়, হিসাব-করা মানের সাথে মিলিয়ে।

Related: data-dictionary "Ledger", PRD §6।
