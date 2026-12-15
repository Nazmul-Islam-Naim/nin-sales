# Test plan: 014 Retailer return and credit note

Contract v1। Backend: `tests/Feature/CreditNotesTest.php` (22)। UI: `tests/Feature/CreditNotesUiTest.php` (test-writer)।

| # | criterion | level | layer | test file |
|---|---|---|---|---|
| 1 | ১০-এর ৩ ফেরত: বাকি কমে, মূল লট বাড়ে; আনুপাতিক ছাড় ও শেষ ফেরতে অবশিষ্ট | service | backend-testing | CreditNotesTest |
| 2 | বাকি ফেরতযোগ্যের বেশি (আগের note সহ) বাতিল | service + component | backend-testing, frontend-testing | CreditNotesTest, CreditNotesUiTest |
| 3 | damage: stock অপরিবর্তিত, Damage সারি মূল cost-এ | service | backend-testing | CreditNotesTest |
| 4 | বাকির বেশি credit → advance, account অপরিবর্তিত | service | backend-testing | CreditNotesTest |
| 5 | void ইনভয়েসে note নয়; active note থাকলে ইনভয়েস void নয় (আসল InvoiceService) | service | backend-testing | CreditNotesTest |
| 6 | গ্যাপহীন `CN-` নম্বর, lock-এর অবস্থান, ব্যর্থ সেভে নম্বর ফেরে | service | backend-testing | CreditNotesTest |
| 7 | void: due ফেরে, stock ফেরত নেয়, damage বাতিল, audit, পুনরাবৃত্তি নয়, stock না থাকলে বাতিল | service + component | backend-testing, frontend-testing | CreditNotesTest, CreditNotesUiTest |
| 8 | edit/delete route বা action নেই | service | backend-testing | CreditNotesTest |
| 9 | stock, damage বা audit ব্যর্থ হলে পুরো rollback | service | backend-testing | CreditNotesTest |
| 10 | double-click-এ একটি note | service + component | backend-testing, frontend-testing | CreditNotesTest, CreditNotesUiTest |
| 11 | carton বনাম piece রূপান্তর | service | backend-testing | CreditNotesTest |
| 12 | `credit_note.view/create/void` ছাড়া 403, menu ও বোতাম নেই; cost অনুমতি ছাড়া লুকানো | component | frontend-testing | CreditNotesUiTest |
| 13 | F5, তালিকা, F6: ইনভয়েস নম্বর খোঁজা, `?invoice=` prefill, preview, restock/damage সুইচ, filter, void dialog | component | frontend-testing | CreditNotesUiTest |

## Not tested
- আসল সমান্তরাল request (SQLite পারে না)।
- Print (spec 015), আসল browser, visual ও 375px (শুধু `manual-test`)।
- detail পাতায় "বাকি আগে ও পরে" জোড়া (সংরক্ষিত নয়; শুধু বর্তমান বাকি দেখায়)।
- VAT অংশ (spec 024)।
