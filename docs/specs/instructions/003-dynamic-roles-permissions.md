---
id: 003
title: Dynamic roles and permissions
date: 2026-12-10
status: frozen
---

# Instruction 003: Dynamic roles and permissions

## Original request
Sheet requirement REQ-003 (source: PRD section 2, data dictionary Auth):
"Admin creates roles, module.action permissions, Super Admin locked, default roles seeded"

User: "ok" to the card for REQ-003.

## Assumptions & corrections
1. No `spatie/laravel-permission`. Four own tables (`roles`, `permissions`, `role_permission`, `user_role`) as in the data dictionary, with a small `Gate::before` and `can()` layer.
2. The permission list is fixed by code (seeder). Admin cannot create permissions, only grant or revoke them per role.
3. A user may hold several roles; effective permissions are the union.
4. Default roles can be renamed but not deleted (`is_system`). Super Admin is a flag on the user, not a role.
5. Deleting a custom role is a soft delete and is blocked while any user holds it.
6. Permission changes apply from the user's next request (no stale cache).
7. Role and permission changes call `AuditService`; until REQ-005 that is the empty skeleton from spec 001.
8. Assigning roles to users belongs to REQ-004. This requirement only creates roles and sets their permissions.

## Agreed scope
- Migrations and models for roles, permissions, role_permission, user_role.
- Permission seeder with every key used in `docs/screens.md`, with Bangla and English labels grouped by module.
- Five default roles seeded: Admin, Manager, Sales, Accountant, Delivery, with default permissions per the PRD table.
- Role list and role edit screens with a module-by-module permission grid.
- Enforcement: route middleware, Livewire `can()` checks, hidden menu items and buttons.
- Super Admin passes every check.

## Out of scope
- Assigning roles to users and user management (REQ-004).
- Audit log storage (REQ-005).
- Per-record or per-field permissions, teams, temporary access.
