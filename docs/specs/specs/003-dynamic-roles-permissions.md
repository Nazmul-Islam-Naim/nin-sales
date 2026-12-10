---
id: 003
title: Dynamic roles and permissions
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/003-dynamic-roles-permissions.md
---

# Spec 003: Dynamic roles and permissions

## Summary
Admin-managed roles built from a fixed catalogue of `module.action` permissions. Five default roles are seeded. Every screen, route and button checks permissions; the Super Admin flag bypasses all checks and cannot be restricted.

## Problem & Goal
The business has 2 to 5 staff with very different duties (sales must not see cost, delivery must not see prices). The owner wants to decide, per role and per action, who can do what, without a developer. Goal: a small, fast, auditable permission layer that every later module can use with one line.

## Scope
In: tables, seeder, default roles, role screens, enforcement helpers and middleware, menu filtering.
Out: assigning roles to users (REQ-004), audit storage (REQ-005), per-record permissions.

## Analysis
- **Existing work:** spec 001 has `config/navigation.php` with a `permission` key per item and an `AuditService` skeleton. Spec 002 provides `User` with `is_super_admin`.
- **Data:** `Role`, `Permission`, `RolePermission`, `UserRole` exactly as in `docs/specs/data-dictionary.md` group 1. No schema change.
- **Risks:**
  1. The seeded permission list drifts from what screens actually check. Mitigation: a test scans `docs/screens.md` keys against the seeder and a second test scans code for `can('...')` strings that are not seeded.
  2. Admin locks themselves out by editing the Admin role. Mitigation: the Admin default role is not editable and the Super Admin flag is independent of roles.
  3. Permission lookups on every request cost queries. Mitigation: load the user's permission keys once per request into memory (one query); no cross-request cache so changes apply at once.
  4. Hiding a button without protecting the action. Mitigation: every Livewire action and route re-checks the permission server-side.

## Design

### Data
Tables per dictionary:
- `permissions(id, key unique, module, label_bn, label_en)`; seeded, never edited in the UI.
- `roles(id, name unique, is_system, deleted_at)`.
- `role_permission(role_id, permission_id)` composite primary key.
- `user_role(user_id, role_id)` composite primary key.

### Permission catalogue
Seeded from the keys in `docs/screens.md`, grouped by module (account, audit, credit_note, damage, dashboard, delivery, expense, import, income, invoice, owner, payment, pos, product, purchase, report, retailer, role, salary, settings, stock, supplier, supplier_return, trip, user, and any added by later specs). Each key has `label_bn`, `label_en`, and a module. Later requirements append their keys to the seeder (seeder is idempotent: `upsert` by key).

### Default roles
Seeded once, `is_system = true`, permissions per the PRD:
- **Admin:** every permission. Not editable in the grid (shown locked). Typically held by the owner in addition to the Super Admin flag.
- **Manager:** everything except `user.manage`, `role.manage`, `settings.*`, `salary.*`, `owner.manage`, and `report.profit` (spec 027; the owner decided Manager does not see profit). Because of this rule Manager also receives later keys such as `import.run`, `import.view`, `delivery.cancel`, `delivery.reopen`, `credit_note.void`, `supplier_return.void`, `account.cash_count` and `audit.view`; remove any of them in `role_defaults.php` if the owner prefers.
- **Sales:** `retailer.view`, `retailer.update`, `product.view`, `stock.view`, `invoice.view`, `invoice.create`, `invoice.print`, `invoice.change_price`, `pos.use`, `credit_note.view`, `payment.view`, `dashboard.view`. No `product.view_cost`, no `report.profit`.
- **Accountant:** `payment.*`, `expense.*`, `income.manage`, `account.*`, `owner.manage`, `salary.*`, `supplier.view`, `purchase.view`, `report.*`, `retailer.view`, `invoice.view`, `dashboard.view`, `import.view`.
- **Delivery:** `delivery.view`, `delivery.update`, `trip.view`, `dashboard.view` (scoped to own trips in REQ-019; the dashboard shows only its own trip list, spec 028).
The exact matrix is a data file (`database/seeders/role_defaults.php`) so it can be reviewed and tuned without code changes.

### Enforcement
- `App\Support\Permissions` loads the effective permission key set for the authenticated user once per request (union over all active roles; empty for a user with no role).
- `Gate::before(fn ($user) => $user->is_super_admin ? true : null)`; each permission key is checked via `Gate::allows($key)` / `@can($key)` / `$this->authorize($key)`. Gates are registered by iterating the permission list.
- Middleware `can:<key>` on routes; every Livewire component calls `$this->authorize()` in `mount()` and in each state-changing action.
- Navigation: `config/navigation.php` items are filtered by `permission`; groups with no visible items are hidden. Buttons use `@can`.
- Unauthorised access returns a 403 page in the app layout with a plain message in the user's language (not a stack trace) and a link back to the dashboard.

### Role screens (K6 in `docs/screens.md`, permission `role.manage`)
- **Role list:** name, number of permissions, number of users, system badge; add role, rename, delete (blocked with a clear message if users hold it or it is a default role).
- **Role edit:** name field plus a grid, one section per module, one checkbox per action with its Bangla/English label; "select all in module" and "clear module" shortcuts; a search box; save writes the whole set in one transaction and calls `AuditService::record('role.permissions_changed', $role, $before, $after)` with added and removed keys.
- Sensitive permissions (`*.view_cost`, `invoice.change_price`, `stock.adjust`, `retailer.credit_limit`, `*.void`, `payment.reverse`, `salary.*`, `account.*`, `owner.manage`, `user.manage`, `role.manage`) are marked with a small shield icon and text label.
- Admin role is displayed read-only with an explanation.

### Edge cases
- A user with no role and no super-admin flag can log in but sees only the account page.
- Removing a permission from a role takes effect on the user's very next request.
- Deleting a role frees nothing else; the soft-deleted role keeps history intact.
- Renaming a default role is allowed and logged.

## Acceptance & Test criteria
1. Seeding creates all permission keys from `docs/screens.md` and five default roles; running the seeder twice creates no duplicates.
2. A test fails if a key used in `docs/screens.md` or in a `can(...)` call is missing from the seeder.
3. Super Admin passes every check, including permissions created later, and cannot be edited, deleted or restricted through any screen.
4. A Sales user cannot open Cost, Profit or User screens (403 on direct URL) and does not see those menu items or buttons.
5. A Delivery user sees only delivery pages in the menu.
6. Granting `product.view_cost` to a role makes cost columns appear for its users on their next request, without logging out.
7. A user with two roles gets the union of both roles' permissions.
8. A default role cannot be deleted; a custom role in use cannot be deleted; an unused custom role can, and is soft-deleted.
9. The Admin role grid is read-only.
10. Saving a role writes added and removed keys to `AuditService` in the same transaction as the change.
11. All Livewire actions that change data reject a user without the permission even when the request is forged.
12. Feature tests cover items 1 to 11.

## Deploy notes
Run `php artisan db:seed --class=PermissionSeeder` (and `RoleSeeder`) after each release; both are idempotent. No cache to clear.

## Open questions
- Should Manager be allowed `settings.printer`? Assumed yes for printer profile only, edit in the data file if not.
- Does any role need own-records-only access beyond Delivery (e.g. Sales sees only own invoices)? Assumed no for now.
