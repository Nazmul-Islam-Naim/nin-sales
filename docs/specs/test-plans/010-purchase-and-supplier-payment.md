# Test plan: 010 Purchase and supplier payment

Contract v1। Backend: `tests/Feature/PurchasesTest.php` (21)। UI: `tests/Feature/PurchasesUiTest.php` (নতুন, Livewire component)।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | purchase তৈরি, stock বাড়ে (fake writer), supplier due বাড়ে | unit | backend | PurchasesTest |
| 2 | average cost 10@100 + 10@120 = 110; stock ০/ঋণাত্মকে নতুন cost; carton থেকে base cost | unit | backend | PurchasesTest |
| 3 | cost বদলালে `product.cost_changed` (old/new), না বদলালে নেই | unit | backend | PurchasesTest |
| 4 | paid>0 হলে ঠিক একটি linked payment; paid>total reject; default Cash | unit | backend | PurchasesTest |
| 5 | expiry শুধু track_expiry পণ্যে আবশ্যক | unit | backend | PurchasesTest |
| 6 | edit/delete নেই; void-এ permission ও reason; stock, cost, payment ফেরত; `purchase.voided` | unit | backend | PurchasesTest (route স্ক্যান সহ) |
| 7, 7b | stock কম পড়লে নামসহ void reject; active supplier return থাকলে reject | unit | backend | PurchasesTest |
| 8 | payment-এ due ও account কমে, reverse-এ ফেরে, overpayment warning | unit + component | backend+frontend | PurchasesTest + PurchasesUiTest (chip) |
| 9 | inactive supplier/পণ্য/account server-side reject | unit | backend | PurchasesTest |
| 10 | যেকোনো ব্যর্থতায় পুরো rollback | unit | backend | PurchasesTest |
| 11 | একই token-এ একটি purchase | unit + component | backend+frontend | PurchasesTest + PurchasesUiTest (save দুবার) |
| 12 | অনুমতি ছাড়া 403, menu নেই; cost কলাম লুকানো | API + component | backend+frontend | PurchasesTest + PurchasesUiTest (nav, show-তে cost) |
| 13 | ledger ও cash-book `entries()` | unit | backend | PurchasesTest |
| — | Index, Form, Show, SupplierPayments Index/Form render | component | frontend | PurchasesUiTest |
| — | Void ও Reverse dialog: কারণ ছাড়া বাংলা error; কারণ দিলে সফল | component | frontend | PurchasesUiTest |
| — | `purchases.errors.*` কাঁচা key দেখায় না (bn ও en) | component | frontend | PurchasesUiTest |
| — | `?supplier=` দিয়ে payment form-এ supplier আগে থেকে বাছা | component | frontend | PurchasesUiTest |

## Not tested
- Keyboard grid (Enter, F2), responsive ও visual (শুধু `manual-test`)।
- আসল stock পরিমাণ বদলানো (spec 011; এখানে fake writer)।
- Supplier return-এর আসল check (spec 018; এখানে fake)।
