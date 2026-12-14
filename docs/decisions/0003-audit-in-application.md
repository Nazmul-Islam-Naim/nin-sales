# ADR 0003: Audit log application-এ, একই transaction-এ, স্থায়ী

**Status:** proposed

## Context
"কে, কেন, কোন IP" শুধু application জানে; shared hosting-এ DB trigger অনুমতি নাও পেতে পারে (PRD §7)। Log কখনো মোছা যায় না।

## Options
1. DB trigger: application-এর বাইরের বদলও ধরে, কিন্তু user/কারণ/IP নেই, hosting-এ অনিশ্চিত।
2. `AuditService` সংবেদনশীল কাজের একই DB transaction-এ লেখে: কারণ ও user পাওয়া যায়। কিন্তু সরাসরি SQL বদল ধরে না।

## Decision
Option ২। Log না লেখা গেলে মূল কাজও rollback। AuditLog model-এ update/delete পদ্ধতি নেই।

## Consequences
- প্রতিটা Domain action `DB::transaction` ভিতরে `AuditService::record()` ডাকবে (spec 005 নিয়ম)।
- Table বাড়বে, purge নেই; index (`entity_type`,`entity_id`), `action`, `created_at`, `user_id`; hosting storage নজরে রাখা।
- DB user-কে সম্ভব হলে AuditLog-এ শুধু INSERT/SELECT অনুমতি দেওয়া (hosting অনুমতি দিলে)।

Related: spec 001, 005।
