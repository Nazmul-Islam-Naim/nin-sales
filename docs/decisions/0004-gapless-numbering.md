# ADR 0004: ফাঁকহীন নম্বর `number_counters` সারি lock করে

**Status:** proposed

## Context
Invoice (INV-000123, VAT registered হলে fiscal year অনুযায়ী) ফাঁক বা ডুপ্লিকেট থাকতে পারবে না। MySQL AUTO_INCREMENT ব্যর্থ transaction-এও নম্বর খরচ করে।

## Options
1. AUTO_INCREMENT id থেকে নম্বর: সহজ, কিন্তু ফাঁক পড়ে।
2. `number_counters` সারি `SELECT ... FOR UPDATE` করে বাড়ানো, মূল transaction-এর ভিতরে: ফাঁকহীন, কিন্তু একসাথে লেখা সিরিয়াল হয়।

## Decision
Option ২। ২–৫ জন ব্যবহারকারীর জন্য serialization সমস্যা নয়।

## Consequences
- একটাই `NumberService::next(name, fiscalYear?)`, অন্য কোথাও নম্বর বানানো নিষেধ।
- Transaction ছোট রাখা (counter সবচেয়ে শেষে নেওয়া), নইলে lock দীর্ঘ হবে।
- Unique: (`name`,`fiscal_year`)। `fiscal_year` ফাঁকা স্ট্রিং, NULL নয়।

Related: spec 012, 024, data-dictionary NumberCounter।
