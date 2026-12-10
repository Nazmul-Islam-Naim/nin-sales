---
id: 004
title: User management
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/004-user-management.md
---

# Spec 004: User management

## Summary
Admin screens to create users, assign roles, deactivate or reactivate accounts and reset passwords. Users are never deleted. Super Admin accounts are protected. Every action is logged.

## Problem & Goal
With 2 to 5 staff the owner must add people, give them the right roles, and cut access immediately when someone leaves, without a developer and without email. Goal: a small, safe user admin that cannot lock the business out and leaves a trail of who changed what.

## Scope
In: user list, create/edit, role assignment, deactivate/reactivate, admin password reset, forced password change, Super Admin protections, audit calls.
Out: role definitions (REQ-003), staff and salary (REQ-023), email flows, 2FA.

## Analysis
- **Existing work:** spec 002 has the `User` model, login, `/account` password change and `LoginLog`. Spec 003 has roles, permissions and the `user.manage` key. Spec 001 has components and `AuditService` skeleton.
- **Data change:** `users` gets one new column, `must_change_password` (boolean, default false). Dictionary v5 records it together with `density` (spec 002) and `LoginLog.event`.
- **Risks:**
  1. Locking out the business by deactivating or demoting the last Super Admin. Mitigation: server-side guard in the service layer, not only in the UI.
  2. A temporary password shown on screen can be seen by a bystander. Mitigation: shown once, never stored in plain text, never logged, copy button, user forced to change it.
  3. Deactivated user keeps an open session. Mitigation: on deactivation delete all rows of that user from the `sessions` table (database session driver) and invalidate remember tokens.
  4. Privilege escalation through `user.manage`. Mitigation: only a Super Admin can set `is_super_admin`; a manager-level user with `user.manage` cannot assign a role containing `role.manage` or `user.manage` unless they hold it themselves.

## Design

### Data
- `users.must_change_password` boolean default false.
- Session driver must be `database` so sessions can be revoked per user (set in spec 001 `.env.example`; this spec depends on it).

### Screens (group K in `docs/screens.md`, permission `user.manage`)
1. **User list:** name, email, phone, roles (chips), status badge (active / inactive, icon plus text), last login, search by name/email/phone, filter by role and status, "add user" button, row actions (edit, reset password, deactivate/reactivate).
2. **User form (create and edit):** name, email, phone (at least one required, unique), language, roles (multi-select checkboxes), active toggle. Super Admin flag appears only to a Super Admin. On create, the form asks for an initial password or offers "generate", then shows it once.
3. **Reset password dialog:** confirm, set or generate a temporary password, show once with copy button, set `must_change_password = true`, revoke all of the user's sessions.
4. **Deactivate dialog:** requires a short reason, confirms consequences ("this person will be signed out now").

### Rules (service layer `UserService`)
- `create`: validate, normalise phone, hash password, attach roles, `must_change_password = true`, log `user.created`.
- `update`: change name/contact/language/roles, log `user.updated` with before and after; role changes logged as added and removed role names.
- `deactivate(user, reason)`: forbidden if the target is the actor, or the last active Super Admin; sets `is_active = false`, deletes the user's sessions, clears `remember_token`, logs `user.deactivated` with reason.
- `reactivate(user)`: sets `is_active = true`, logs `user.reactivated`.
- `resetPassword(user)`: forbidden for self (use `/account`); sets new hash, `must_change_password = true`, revokes sessions, logs `user.password_reset` (never the password), and writes a `LoginLog` row with `event = password_reset`.
- `setSuperAdmin(user, flag)`: only by a Super Admin; cannot remove the flag from the last active Super Admin.
- All write methods run in a DB transaction together with the `AuditService` call (same-transaction rule from the PRD).

### Forced password change
Middleware `EnsurePasswordChanged`: if `must_change_password` is true, every request except `/account/password`, `/logout` and assets redirects to the change-password screen with an explanation. After a successful change the flag is cleared and a `password_changed` event is logged (spec 002).

### UI notes
Per `docs/design-system.md`: table in comfort/compact density, status badges with icon and text, confirmation dialogs for deactivate and reset, inline field errors, toast on success, empty state with an "add user" action, Bangla and English labels.

## Acceptance & Test criteria
1. An Admin with `user.manage` creates a user with a role and an initial password; the user can log in and is forced to change the password first.
2. Creating a user with neither email nor phone, or a duplicate email or phone, is rejected with inline errors.
3. Editing roles changes the user's menu and access on their next request.
4. Deactivating a user ends their open sessions immediately; their next request goes to `/login`, and login shows the generic message and logs `inactive`.
5. Reactivating restores login.
6. A user cannot deactivate or reset their own account here; the last active Super Admin cannot be deactivated or have the flag removed (tests assert the service refuses, not only the UI).
7. A non-Super-Admin cannot set or remove `is_super_admin`, even by forging the request.
8. A user with `user.manage` but without `role.manage` cannot assign a role that contains `role.manage` or `user.manage`.
9. Resetting a password shows the temporary password once, stores only the hash, and the password never appears in any log, audit entry or page source after the dialog closes.
10. Every action in items 1 to 9 produces exactly one `AuditService` record in the same transaction (asserted by a test that forces a failure and checks the change rolled back).
11. A user without `user.manage` gets 403 on every user URL and sees no menu entry.
12. Feature tests cover items 1 to 11.

## Deploy notes
`SESSION_DRIVER=database` and the `sessions` table migration must be in place. No other setting.

## Open questions
- RESOLVED in spec 022: Staff and User are separate records, linked only by the optional `staff.user_id`.
- Should deactivation also be possible on a schedule (for example a leaving date)? Assumed not.
