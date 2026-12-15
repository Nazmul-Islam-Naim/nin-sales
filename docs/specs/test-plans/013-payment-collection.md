# Test plan: 013 Payment collection

Contract v1। Backend: `tests/Feature/PaymentsTest.php` (16)। UI: `tests/Feature/PaymentsUiTest.php` (test-writer)।

| # | criterion | level | layer | test file |
|---|---|---|---|---|
| 1 | gapless `PAY-` নম্বর, due কমে, account বাড়ে | API/service | backend-testing | PaymentsTest |
| 2 | ০/ঋণাত্মক, ভবিষ্যৎ তারিখ, নিষ্ক্রিয় account বাতিল; নিষ্ক্রিয় retailer গ্রহণযোগ্য | API/service | backend-testing | PaymentsTest |
| 3 | due-র বেশি হলে নিশ্চিতকরণ, সেভ, advance (ঋণাত্মক due) | API/service + component | backend-testing, frontend-testing | PaymentsTest, PaymentsUiTest |
| 4 | ৩০ দিনের পুরনো তারিখে সতর্কতা, তবু সেভ | API/service + component | backend-testing, frontend-testing | PaymentsTest, PaymentsUiTest |
| 5 | reverse: অনুমতি ও কারণ, due ও account ফেরে, audit, পুনরাবৃত্তি নয় | API/service + component | backend-testing, frontend-testing | PaymentsTest, PaymentsUiTest |
| 6 | edit/delete route বা action নেই | API/service | backend-testing | PaymentsTest |
| 7 | ইনভয়েসের paid_now → linked payment; void → reverse; পরের collection অক্ষত | service (আসল InvoiceService ও recorder) | backend-testing | PaymentsTest |
| 8 | reversed বাদ: retailer due ও account balance | service | backend-testing | PaymentsTest |
| 9 | গ্যাপহীন নম্বর ও lock-এর অবস্থান | service | backend-testing | PaymentsTest |
| 10 | double-click-এ একটি payment | service + component | backend-testing, frontend-testing | PaymentsTest, PaymentsUiTest |
| 11 | audit ব্যর্থ হলে reverse rollback | service | backend-testing | PaymentsTest |
| 12 | `payment.view/create/reverse` ছাড়া 403, menu ও বোতাম নেই | component | frontend-testing | PaymentsUiTest |
| 13 | G1 ও G2: ফর্ম, "সব বাকি", preview chip, তালিকা, filter, reverse dialog, খালি অবস্থা | component | frontend-testing | PaymentsUiTest |

## Not tested
- আসল সমান্তরাল request (SQLite পারে না)।
- Receipt print (spec 015), আসল browser, visual ও 375px (শুধু `manual-test`)।
- ইনভয়েস ফর্মের "এখন পরিশোধ" UI আসল recorder-এ (শুধু `manual-test`)।
- পুরনো তারিখের audit action (contract-এ নেই)।
