---
id: 001
title: Project foundation
date: 2026-12-10
status: frozen
---

# Instruction 001: Project foundation

## Original request
Sheet requirement REQ-001 (source: PRD section 7, design-system):
"Laravel + Livewire + Tailwind + Alpine setup, design tokens, base layout (sidebar, topbar), bn/en language files, shared-hosting deploy, backup cron"

User: "spec likha suru koro" (start writing the spec), then "ok" to the card.

## Assumptions & corrections
1. Laravel 13, latest stable PHP (at least the minimum Laravel 13 requires), MySQL. User decision: "laravel 13 php latest". No starter kit (Breeze/Jetstream): authentication is REQ-002.
2. Livewire 3, Tailwind, Alpine. No Filament.
3. Fonts (Fira Sans, Noto Sans Bengali) are self-hosted, no CDN dependency.
4. npm build runs on the developer machine. Only the built `public/build` is deployed (shared hosting has no Node).
5. No queue worker. Cron runs `schedule:run` every minute.
6. Backup: daily DB dump plus a zip of the uploads folder, last 7 days kept. Off-site copy (e.g. Google Drive) is out of scope here.
7. Foundation and layout only. No login and no business screens.

## Agreed scope
- Laravel project structure, organised by feature.
- Tailwind design tokens from `docs/design-system.md` (colours, fonts, spacing, light/dark, comfort/compact density).
- App layout: white sidebar, topbar, global search box, language switch, `/` and `Esc` shortcuts.
- Base Blade components (button, input, select, card, table, badge, modal, toast, empty state).
- `lang/bn` and `lang/en` structure, per-user language and number format preference (stored later with the user record).
- `.env` structure, shared-hosting deploy notes (document root, cron), daily backup command.
- A health page and an empty `AuditService` skeleton (full behaviour is REQ-005).

## Out of scope
- Login, users, roles, permissions (REQ-002 to REQ-004).
- Any business module screen or table.
- Off-site backup, queue workers, CI/CD.
