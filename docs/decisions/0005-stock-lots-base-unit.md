# ADR 0005: Stock lot ও base unit, FEFO, current stock = Σ lot

**Status:** proposed

## Context
Stock সবসময় base unit-এ; কেনাবেচা যেকোনো unit-এ। Expiry ঐচ্ছিক, batch number নেই; expiry থাকলে FEFO।

## Options
1. `products.current_stock` column: সহজ, কিন্তু lot/expiry ও FEFO ধরা যায় না।
2. `stock_lots` (product + expiry + cost) ও insert-only `stock_movements`: FEFO, expiry alert, lot-wise cost সম্ভব। বেশি join।

## Decision
Option ২। Current stock = Σ `stock_lots.quantity`। প্রতি পরিবর্তনে একটা `stock_movements` সারি।

## Consequences
- বিক্রিতে lot row `FOR UPDATE` lock করে কমানো; একাধিক lot লাগলে InvoiceItem সারি ভাগ।
- সব stock বদল একটা `StockService`-এ। Σ movement = Σ lot, এই invariant test-এ যাচাই।
- Index: (`product_id`, `expiry_date`) FEFO ও expiry alert-এর জন্য।

Related: data-dictionary §৪, spec 011।
