---
id: 001
title: Project foundation
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/001-project-foundation.md
---

# Spec 001: Project foundation

## Summary
Create the Laravel + Livewire + Tailwind + Alpine skeleton that every later requirement builds on: folder structure, design tokens, base layout and components, bn/en language files, deploy notes for shared hosting and a daily backup job. No business features.

## Problem & Goal
Without one agreed foundation each feature would invent its own layout, colours and structure. Goal: after this spec, a developer can run the app locally, see an empty authenticated-looking shell in the final design (light, blue, white sidebar), switch language, and deploy the same build to shared hosting.

## Scope
In: project setup, structure, tokens, layout, base components, i18n, env, deploy notes, backup command, health page, `AuditService` skeleton.
Out: auth and roles (REQ-002 to 004), all data tables and screens, audit log storage (REQ-005), off-site backup, queues, CI/CD.

## Analysis
- **Existing work:** nothing. The only reference is `docs/design/design-final-candidate.html` and `docs/design-system.md`.
- **Constraints from PRD section 7:** shared hosting, no queue worker, no DB triggers, cron available, latest stable PHP (at least what Laravel 13 requires), `intl`, `mbstring`, `zip`, `gd`, `fileinfo`, `pdo_mysql`.
- **Risks:**
  1. Hosting document root cannot point to `public/`. Mitigation: deploy notes include the `public_html` + sibling `app/` layout with an adjusted `index.php`.
  2. Hosting PHP below the version Laravel 13 requires. Mitigation: verify before REQ-001 is deployed (open item in PRD).
  3. Bengali fonts increase page weight. Mitigation: subset to Bengali and Latin, `font-display: swap`.
  4. Tailwind v3 vs v4 config differences. Mitigation: tokens are defined once as CSS variables, Tailwind only maps to them.

## Design

### Stack and layout of the code
- Laravel 13, latest stable PHP, MySQL, Livewire (version compatible with Laravel 13), Alpine (bundled with Livewire), Tailwind.
- Feature-based structure under `app/`:
  - `app/Domain/<Module>/` for models, services, actions (modules are added by later requirements).
  - `app/Livewire/<Module>/` for screens.
  - `app/Support/` for cross-cutting helpers (`AuditService` skeleton, `Money`, `Numeric` formatters).
  - `resources/views/components/` for base Blade components, `resources/views/layouts/app.blade.php` for the shell.
  - `lang/bn/` and `lang/en/` for strings, grouped by file (`common.php`, `nav.php`, `validation.php`).
- No starter kit. `routes/web.php` has only the health route and a placeholder dashboard route.

### Design tokens
- Source of truth: `docs/design-system.md`. Implement as CSS variables in `resources/css/tokens.css`, mapped in Tailwind config.
- Light tokens: primary `#2f5bd6`, accent amber, white sidebar, cool grey-white background, thin borders, near-zero shadows, 8px radius, 4px spacing base.
- Dark mode via `data-mode="dark"`; density via `data-density="comfort|compact"` on `<html>` (toggle stored in `localStorage` for now, per-user preference later).
- Fonts: Fira Sans (Latin, numerals), Noto Sans Bengali, self-hosted in `public/fonts/`, tabular numerals for money columns.

### Layout
- `layouts/app.blade.php`: white sidebar (grouped nav, active item light-blue with amber edge, collapsible), topbar (global search placeholder, language switch bn/en, density and dark toggles, user menu placeholder), content area with consistent max width and page header slot.
- Nav items are read from one config array (`config/navigation.php`) with a `permission` key per item. Filtering by permission is added in REQ-003; for now all items render.
- Shortcuts: `/` focuses search, `Esc` closes modal or dropdown. `F2`/`F9` are registered by the screens that need them.

### Base components (Blade, Tailwind)
`button` (primary, secondary, danger, ghost, loading state), `input`, `select`, `textarea`, `field` (label + error + helper), `card`, `table` (comfort/compact), `badge` (status with icon and text), `modal`, `toast`, `empty-state`, `skeleton`, `page-header`. Visible labels, inline error under field, focus ring, no emoji.

### Localisation
- Default locale from `.env` (`APP_LOCALE=bn`, fallback `en`). Locale switch endpoint sets a cookie now; stored on the user after REQ-002.
- Helper `Numeric::format($n, $style)` formats numbers and dates in Bengali or English digits per preference. Money always shows `৳` and right-aligned tabular digits.

### Environment and deploy
- `.env.example` documents every variable (app, db, mail placeholder, locale, backup path).
- Deploy notes in `docs/deploy.md`: PHP version and extension check, upload built `public/build`, document-root options, `storage` permissions, `php artisan config:cache`, one cron line `* * * * * php /path/artisan schedule:run`.

### Backup job
- Artisan command `backup:run`: MySQL dump (via `mysqldump` if available, else a PHP fallback export) plus zip of `storage/app/uploads`, written to `storage/backups/`, keeps the last 7 days, logs the result.
- Scheduled daily in `routes/console.php`. A `backup:run` failure is written to the log and raises a flag read by the dashboard later (REQ-026).

### Health page
`GET /health`: app up, DB reachable, storage writable, last backup time. No secrets.

### AuditService skeleton
`App\Support\AuditService::record(string $action, ?Model $subject, array $before, array $after, ?string $reason)`: signature and docblock only, no table yet. Real storage and the same-transaction rule arrive in REQ-005.

## Acceptance & Test criteria
1. `composer install`, `npm run build`, `php artisan serve` start with no errors on a clean checkout.
2. Visiting `/` shows the app shell matching `design-final-candidate.html` (light theme, white sidebar, blue primary, amber active edge).
3. Language switch changes labels between Bangla and English and survives a page reload; digits follow the chosen style.
4. Dark mode and density toggles work and persist in the browser.
5. Every base component renders in a `/dev/components` page (local env only) with all its states.
6. `/health` returns OK with DB and storage checks.
7. `php artisan backup:run` creates a dump and a zip and prunes copies older than 7 days.
8. Deploy notes let a person with the hosting panel and no Node install put the app online; verified by a dry run on the target hosting.
9. Keyboard: `/` focuses search, `Esc` closes an open modal, focus ring visible on all interactive elements.
10. Lighthouse accessibility score of the shell is at least 90; text contrast meets WCAG AA.

## Deploy notes
Hosting must offer the latest stable PHP (at least Laravel 13's minimum), `intl`, `mbstring`, `zip`, `gd`, `fileinfo`, `pdo_mysql`, cron, and ideally a document root pointing at `public/`. Build assets locally, upload `public/build`. Never commit `.env` or credentials.

## Open questions
- Confirm hosting PHP version and whether the document root can point to `public/`.
- Is `mysqldump` available on the hosting shell (otherwise the PHP fallback export is used)?
