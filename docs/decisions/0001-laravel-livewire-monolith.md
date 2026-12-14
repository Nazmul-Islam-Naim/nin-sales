# ADR 0001: Laravel + Livewire monolith (shared hosting)

**Status:** proposed

## Context
Shared hosting, কোনো long-running Node/Python server নেই, queue worker নেই, শুধু cron। Web only, staff ২–৫ জন, একটাই branch (PRD §7)।

## Options
1. Laravel + Livewire + Tailwind + Alpine, একটাই app: shared hosting-এ চলে, আলাদা API/SPA লাগে না। কিন্তু Mobile app করতে হলে পরে API যোগ করতে হবে।
2. Laravel API + React SPA: client আলাদা, mobile-এর জন্য তৈরি। কিন্তু দুটো build, দুটো deploy, ২–৫ জন user-এর জন্য অতিরিক্ত জটিলতা।
3. Filament admin panel: দ্রুত। কিন্তু নিজস্ব design system (PRD §7) মানে না।

## Decision
Option ১। কারণ shared hosting ও ছোট দল; mobile app scope-এর বাইরে।

## Consequences
- Business logic `app/Domain/<Module>` service/action-এ থাকবে, Livewire শুধু পাতলা UI। তাহলে পরে API যোগ করা সহজ।
- Queue নেই: ভারী কাজ (Excel import, report export) request-এর ভিতরে chunk করে বা `schedule:run` cron দিয়ে।
- উল্টানো: service স্তর আলাদা বলে API controller যোগ করে SPA/mobile বানানো যাবে।

Related: docs/design/architecture.md, spec 001।
