---
id: 005
title: Audit log
date: 2026-12-10
status: frozen
---

# Instruction 005: Audit log

## Original request
Sheet requirement REQ-005 (source: PRD 3.14, data dictionary AuditLog and LoginLog):
"AuditService in same transaction, permanent insert-only AuditLog, filterable log page (audit.view)"

User: "ok" to the card for REQ-005. Earlier decisions: history is kept permanently; the log is application-managed (not DB triggers) because shared hosting does not allow them and the app knows who and why.

## Assumptions & corrections
1. `AuditService::record($action, $subject, $before, $after, $reason)` keeps the signature set in spec 001.
2. User, IP and time are taken by the service from the auth session and the request; callers do not pass them.
3. `old_values` and `new_values` store only the changed fields, not the whole row.
4. Sensitive fields (password, tokens, remember token) never reach the log; an exclusion list is enforced and tested.
5. The log page is read-only, 100 rows per page, newest first. No export in this phase.
6. Only users with `audit.view` can see it; the Super Admin always can.
7. DB-level UPDATE/DELETE blocking is not assumed possible on shared hosting, so protection is at application level.
8. `LoginLog` stays a separate table and is never merged into `AuditLog`.
9. The log is permanent: no purge, no archive.
10. Indexes: (`entity_type`,`entity_id`), `action`, `created_at`, `user_id`.

## Agreed scope
- `audit_logs` table and an insert-only model.
- Real `AuditService` that runs inside the caller's transaction.
- A single list of action names (constants) shared by all modules.
- Activity Log page (K9) and Login History page (K10), both read-only and filterable.
- Tests proving there is no edit or delete path and that a log failure rolls back the business change.

## Out of scope
- Export and report-viewed events (phase 2 of logging).
- Alerts or notifications on suspicious activity.
- Logging inside other modules: each module spec adds its own `record()` calls.
