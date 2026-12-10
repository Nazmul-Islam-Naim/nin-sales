---
id: 002
title: Authentication and login history
date: 2026-12-10
status: frozen
---

# Instruction 002: Authentication and login history

## Original request
Sheet requirement REQ-002 (source: PRD 3.14, data dictionary Auth + LoginLog):
"Login/logout, password change, session timeout, LoginLog (success/fail, IP)"

User: "sob spec ekta ekta kore likho" (write every spec one by one), then "ok" to the card.

## Assumptions & corrections
1. Laravel session guard with Livewire pages. No starter kit, no API tokens.
2. Login with email or phone (at least one is set per user, per the data dictionary), plus password.
3. Failed attempts: after 5 failures for the same identifier and IP, block for 15 minutes. Every attempt, including blocked ones, is written to `LoginLog`.
4. Session timeout: 120 minutes of inactivity by default, changeable later in Settings.
5. Password rule: at least 8 characters. No email reset (shared-hosting mail is unreliable); an Admin resets passwords (REQ-004).
6. Login events go to `LoginLog`. Password change also goes to `AuditLog`, but that table arrives in REQ-005, so for now the empty `AuditService` skeleton from spec 001 is called.
7. No roles or permissions here: any logged-in user sees every page until REQ-003.

## Agreed scope
- Migrations and models for `User` and `LoginLog` (per data dictionary).
- Login page, logout, own password change, own language/density preference.
- Session timeout, redirect of guests, rate limiting and temporary lockout.
- Seeder and artisan command that create the first Super Admin.

## Out of scope
- Roles, permissions, route protection by permission (REQ-003).
- Creating other users, deactivating users, admin password reset (REQ-004).
- Audit log storage and page (REQ-005).
- Email-based password reset, two-factor authentication, social login.
