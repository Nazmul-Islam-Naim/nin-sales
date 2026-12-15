version: 1

# Contract 015 — Print and printer profiles

Spec: `docs/specs/specs/015-print-and-printer-profiles.md`. One Laravel + Livewire app. The company details form and logo upload already exist (spec 025: `Settings\Company`, `CompanyService`); do not rebuild them, read company data through `SettingService` (`company_name`, `company_address`, `company_phone`, `logo_path`). Money is a string with 2 dp (bcmath). The contract is the PHP surface and routes below.

## Data

- Table `printer_profiles` per dictionary: `id`, `name` varchar(60) unique, `paper` enum(mm58,mm80,a4,custom) default mm80, `width_mm` smallint null (required when custom, 40–300), `font_size_pt` decimal(4,1) default 10 (6–16), `margin_mm` decimal(4,1) default 2 (0–20), `show_logo` bool default true, `footer_text` varchar(255) null, `copies` tinyint default 1 (1–5), `visible_fields` json null, `is_default` bool default false, timestamps. The migration also inserts one default profile `Counter 80mm` (mm80, is_default true) so a fresh install can print.
- `visible_fields`: array of keys from `['mrp','vat_lines','previous_due','notes']` (a key present = shown). VAT lines are never rendered in this spec (tax mode work is spec 024); keep the key so spec 024 can use it.
- `print_count` already exists on `invoices`, `payments`, `credit_notes`.
- Model `App\Models\PrinterProfile` (fillable, casts: `visible_fields` array, bools, decimals as string). Morph alias not needed.

## Backend (`App\Domain\Printing`)

- `PrinterProfileService`: `all(): Collection` (default first, then name), `find(int $id)`, `default(): PrinterProfile` (never null), `create(array $d, User $by)`, `update(PrinterProfile $p, array $d, User $by)`, `delete(PrinterProfile $p, User $by)`, `makeDefault(PrinterProfile $p, User $by)`. All require `settings.printer` (`all()`/`default()`/`find()` need no permission: any printing user reads them). Validation (`ValidationException`, bn keys `printing.errors.*`): name required ≤60 and unique, paper in enum, `width_mm` required for custom and 40–300, font 6–16, margin 0–20, copies 1–5, footer ≤255, visible_fields subset of the allowed keys. Rules in one transaction: exactly one default always (creating the first profile or setting default unsets the others; `update` with `is_default=false` on the only default is refused `last_default`); `delete` refuses the last profile (`last_profile`) and the default profile unless another one is made default first (`delete_default`). Audit via `AuditService` using new actions `AuditAction::PRINTER_PROFILE_SAVED` (`printer_profile.saved`) and `PRINTER_PROFILE_DELETED` (`printer_profile.deleted`).
- `PrintDocumentView` (readonly value object, the only thing templates read; **never** contains cost, profit, `cost_at_sale`, lot cost, internal flags or bank numbers). Public props:
  `kind` ('invoice'|'receipt'|'credit_note'|'test'), `number` string, `date` string (Y-m-d), `company` array{name,address,phone,logo_url:?string}, `party` array{name,phone} (retailer), `lines` list of array{name, qty (string like "10 Piece"), mrp:?string, price, total}, `totals` ordered list of array{key,amount} where key ∈ subtotal, discount, total, paid, due_invoice, previous_due, total_due, credit_total, due_after, amount, `account` ?string (name only), `note` ?string, `footer` ?string, `copy_no` int, `is_reprint` bool.
  The profile's `visible_fields` is applied inside the builder: no `mrp` unless visible, no `previous_due`/`total_due` totals unless `previous_due` visible (receipts and credit notes still always show `due_after`), no `note` unless `notes` visible.
- `PrintService`
  - `invoiceView(Invoice $i, PrinterProfile $p, User $by, int $copyNo = 1): PrintDocumentView` (requires `invoice.view`), `receiptView(Payment $p, ...)` (`payment.view`), `creditNoteView(CreditNote $n, ...)` (`credit_note.view`), `testView(PrinterProfile $p): PrintDocumentView` (a fixed sample with 6 lines, long Bangla names, so the profile preview is realistic).
  - `recordPrint(Invoice|Payment|CreditNote $doc, User $by): array{copy_no:int,is_reprint:bool}` — one transaction: lock the row, increment `print_count`, write `AuditAction::INVOICE_PRINTED` (`invoice.printed`, existing constant; the audit `entity_type` tells which document) with `['copy_no'=>n,'is_reprint'=>n>1]`. Test prints never call it.
  - Void documents may be printed but the view sets a `note` "VOID"/"বাতিল" line; payment receipts for reversed payments likewise.
- Controller `App\Http\Controllers\PrintController` (plain Blade pages, not Livewire): `invoice(Invoice $invoice, Request)`, `receipt(string $payment)` (by `PAY-…` number), `creditNote(string $credit_note)` (by `CN-…` number), `test(Request)`. `?profile=<id>` optional (default profile otherwise; unknown id → 404). Each real print calls `recordPrint` first, builds the view with the returned `copy_no`, and renders `print.invoice` / `print.receipt` / `print.credit_note`; `test` renders `print.test` with `testView` and does **not** record anything. Each passes `$doc` (PrintDocumentView) and `$profile` (PrinterProfile) to the view. Permission: route middleware `can:invoice.print` (the single print permission) and the service re-checks the per-document view permission (403 otherwise). The test route needs `settings.printer`.

## Routes (`routes/web.php`; the backend adds these lines)

| name | method + path | middleware | target |
|---|---|---|---|
| `invoices.print` | GET `/invoices/{invoice}/print` | `can:invoice.print` | PrintController@invoice (`{invoice}` = id, as the existing show button passes) |
| `payments.receipt` | GET `/payments/{payment}/receipt` | `can:invoice.print` | PrintController@receipt |
| `credit-notes.print` | GET `/credit-notes/{credit_note}/print` | `can:invoice.print` | PrintController@creditNote |
| `settings.printer.test` | GET `/settings/printer/test` | `can:settings.printer` | PrintController@test |
| `settings.printer` | GET `/settings/printer` | `can:settings.printer` | `App\Livewire\Settings\Printer` (UI) |

Fixed paths go before parameterised ones. Existing buttons already link to `invoices.print` (by id) and `payments.receipt` (by number); the credit note detail page gets a new button (UI).

## UI (`app/Livewire/Settings/Printer.php`, views, lang)

- **K4 Printer profile page** `settings.printer`: profile list with default badge, create/edit form (name, paper, custom width, font size, margin, logo switch, footer, copies, field switches mrp / previous due / notes, default switch), delete with confirmation, a live preview panel that renders the sample at the chosen width (inline, using the same template partial as the test print), a **Test print** button opening `settings.printer.test?profile=<id>` in a new tab, and short guidance text for browser print options (margins "None" or "Default", scale 100%, headers and footers off). All through `PrinterProfileService`; `ValidationException` messages shown under fields; `PrinterRuleException`-style keys not needed (use ValidationException for every rule).
- **Print templates** (plain Blade, own layout `resources/views/print/layout.blade.php`, no app chrome): `print/invoice`, `print/receipt`, `print/credit_note`, `print/test`, sharing partials. Layout emits `@page { size: <width>mm auto | A4; margin: <margin>mm }`, the profile font size, `@media print` hiding any toolbar, `break-inside: avoid` on rows, repeating table header on A4. A small on-screen bar (hidden when printing) with "Print" and a profile picker. Fonts: load `public/fonts/noto-sans-bengali-*.woff2` and `fira-sans-*.woff2` via `@font-face`, call `window.print()` only after `document.fonts.ready` (and never for the preview/test unless the user presses Print). Thermal 58/80 mm = single narrow column; A4 = full table. Show "REPRINT" band when `is_reprint`. Money `৳`, digits per user preference (`App\Support\Money`, `Numeric`), numbers right aligned, tabular figures. bn/en per the app locale. `show_logo` true and `company.logo_url` present shows the logo.
- **Print buttons** (small shared partial, e.g. `resources/views/components/print-button.blade.php`, props: route name, route parameter): a link "Print" plus a profile picker (default preselected; uses `PrinterProfileService::all()`), shown only if the user has `invoice.print`. Add it to the invoice detail page (replace the existing plain link), the payment saved panel and payment list rows (route `payments.receipt` by `PAY-…`), and the credit note detail page. Keep existing `Route::has` guards harmless.
- Settings Hub (`app/Livewire/Settings/Hub.php`): the `printer` card href becomes `/settings/printer`; add a status line (default profile name).
- Nav: no new nav item (reached from Settings).
- Lang: `lang/{bn,en}/printing.php` with identical key sets (title, fields, papers, warnings, buttons, guidance, print labels: invoice, receipt, credit note, subtotal, discount, total, paid, due, previous due, total due, credit, due after, amount, account, reprint, void, thanks) and every `printing.errors.*` key the backend throws. UI files carry `contract: 015-print-and-printer-profiles v1`.

## Errors

`ValidationException` (bn) for form rules; 403 from middleware and service checks; 404 for unknown profile or document.

## Acceptance mapping

Backend tests: items 1 (the rendered print page CSS contains the `@page` width/size, font size and margin for mm80, mm58, custom and a4), 2, 3, 4, 5 (scan rendered HTML for cost keys and the cost number of a sold item), 6 (hidden fields absent), 8 (route 403 without `invoice.print` and without the document view permission), 10 (403 without `settings.printer`). UI tests: 9 is already covered by spec 025 (no logo work here), 10 (menu), profile page behaviour. Item 7 (fonts load before print) and real printer checks are manual.

## Changelog

- v1: initial
