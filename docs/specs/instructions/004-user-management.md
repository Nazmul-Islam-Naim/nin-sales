---
id: 004
title: User management
date: 2026-12-10
status: frozen
---

# Instruction 004: User management

## Original request
Sheet requirement REQ-004 (source: PRD section 2, data dictionary Auth):
"Create user, assign roles, deactivate, password reset (all logged)"

User: "ok" to the card for REQ-004.

## Assumptions & corrections
1. Users are never deleted, only deactivated (invoices, payments and logs keep their name). No `deleted_at` on `users`.
2. Password reset is done by an Admin who sets or generates a temporary password. No email. A new column `must_change_password` forces the user to change it at next login.
3. Anyone with `user.manage` may manage any user. Only a Super Admin may grant or remove the `is_super_admin` flag.
4. A user cannot deactivate themselves. The last active Super Admin cannot be deactivated or demoted.
5. New users default to Bangla and comfortable density.
6. Role changes apply from the user's next request.
7. Staff details (salary, designation, joining date) belong to REQ-023. `User` and `Staff` stay separate for now; linking them is decided later.

## Agreed scope
- User list with search and filters.
- Create and edit user, assign one or more roles.
- Deactivate and reactivate, with immediate session termination.
- Admin password reset with forced change at next login.
- Super Admin protections.
- Every action written through `AuditService`.

## Out of scope
- Roles and permissions themselves (REQ-003).
- Staff, salary and attendance (REQ-023).
- Email invitations, self-service reset, 2FA.
