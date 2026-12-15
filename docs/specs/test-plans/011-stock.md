# Test plan: 011 Stock

Contract v1। Backend: `tests/Feature/StockTest.php` (18)। UI: `tests/Feature/StockUiTest.php` (নতুন, Livewire component)।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | `increase()` lot তৈরি/টপ-আপ, একটি ধনাত্মক movement, stock = lot-এর যোগফল | unit | backend | StockTest |
| 2 | `decrease()` FEFO, মেয়াদহীন lot শেষে, lot প্রতি একটি movement | unit | backend | StockTest |
| 3 | stock কম হলে `InsufficientStock`, কিছু বদলায় না; `allowNegative` movement-এ লেখা থাকে | unit | backend | StockTest |
| 4 | একসাথে দুই decrease oversell করে না (lock) | unit | backend | StockTest (lock-এর অবস্থান; সত্যিকারের concurrency নয়) |
| 5 | transaction ছাড়া writer ডাকলে exception | unit | backend | StockTest |
| 6 | movement update/delete হয় না, লেখার route নেই | unit + API | backend | StockTest |
| 7 | count row system_qty রাখে; adjust = একটি movement, audit, একবারই | unit | backend | StockTest |
| 8 | শুধু `stock.adjust` adjust করতে পারে | API + component | backend+frontend | StockTest + StockUiTest (বোতাম লুকানো ও action 403) |
| 9 | damage নির্বাচিত lot থেকে কমে, lot cost রাখে; loss মূল্য শুধু `product.view_cost`-এ | unit + component | backend+frontend | StockTest + StockUiTest |
| 10 | `lowStock/expiringSoon/expired`; `totals()` ধ্রুবক query | unit | backend | StockTest |
| 11 | `stock:verify` ঠিক ডেটায় পরিষ্কার, নষ্ট lot ধরে | unit | backend | StockTest |
| 12 | purchase void আসল writer দিয়ে, stock আগের অবস্থায় | unit | backend | StockTest |
| 13 | অনুমতি ছাড়া 403, menu নেই | API + component | backend+frontend | StockTest + StockUiTest (nav, product stock কলাম) |
| — | Index, Movements, Counts, Damages, products Index/Show render (lot, movement সহ) | component | frontend | StockUiTest |
| — | count: খালি/ভুল পরিমাণে বাংলা error; "সব পার্থক্য সমন্বয়" dialog ও নিশ্চিতকরণ; adjusted সারিতে বোতাম নেই | component | frontend | StockUiTest |
| — | damage: stock-এর বেশি দিলে বাংলা ও ইংরেজি "যথেষ্ট নয়" বার্তা (কাঁচা key নয়) | component | frontend | StockUiTest |
| — | `stock.errors.*` ও `stock.*` কাঁচা key দেখায় না (bn ও en) | component | frontend | StockUiTest |
| — | products Index একবারই `totals()` ডাকে, পণ্য-প্রতি query নয় | component | frontend | StockUiTest (query সংখ্যা) |

## Not tested
- Responsive/visual ও keyboard (শুধু `manual-test`)।
- সত্যিকারের সমান্তরাল request (SQLite পারে না)।
- Opening stock import (spec 026), বিক্রি ও রিটার্নের caller (তাদের নিজের spec)।
