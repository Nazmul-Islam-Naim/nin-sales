---
id: 032
title: SMS and WhatsApp due reminders
status: built
date: 2027-01-02
instruction: docs/specs/instructions/032-due-reminders.md
---

# Spec 032: SMS and WhatsApp due reminders

## Summary
Staff remind shops of their due by WhatsApp (opened with the text ready) or by SMS through a company of the owner's choice.

## Problem & Goal
Dues are known but each shop is called by hand. Goal: a reminder in a few clicks, with a record of who was reminded and when.

## Scope
In: due list, single and bulk reminder, template, history, SMS settings with a test, permission, tests.
Out: scheduled sending, WhatsApp Business API, delivery reports.

## Analysis
- **Existing work:** dues from `RetailerBalance` (007), settings (025), phones stored as 01XXXXXXXXX.
- **Risks:**
  1. The same SMS twice. Mitigation: a row is written under the retailer's lock before the message leaves; a second SMS within a minute is always refused, and one on the same day needs the warning shown first.
  2. No answer from the company. Mitigation: the state is "unknown", never retried by itself.
  3. The API key leaking. Mitigation: stored encrypted, never sent back to the browser, removed from stored answers, absent from the audit log.
  4. The gateway address used to reach inside the network. Mitigation: https only, no private addresses, no redirects, the checked address is the one used.
  5. Wrong amounts. Mitigation: the due is worked out on the server when the dialog opens and again when a bulk message is sent.

## Design

### Data
- `due_reminders`: `retailer_id`, `channel` (whatsapp, sms), `phone`, `message`, `due_amount`, `parts`, `status` (opened, sending, sent, failed, unknown), `response`, `sent_by`. "Sending" older than two minutes reads as unknown.
- Settings: `reminder_template`, `sms_enabled`, `sms_url`, `sms_method`, `sms_phone_field`, `sms_text_field`, `sms_phone_prefix`, `sms_params` (secret, encrypted), `sms_success`.

### Permission
`reminder.send`. The migration gives it to the existing Manager role.

### Pages
| Route | Content |
|---|---|
| `/reminders` | shops with a due, largest first; search, area, minimum due; last reminder; WhatsApp, SMS, bulk SMS |
| `/reminders/history` | every reminder with text, state and sender |
| `/settings/reminders` | template with preview, SMS company details, test SMS (`settings.manage`) |

### Rules
- Placeholders: `{shop}`, `{due}`, `{company}`, `{phone}`, `{date}`. Digits follow the language of the text.
- Bulk leaves out shops already reminded today and wrong numbers, and sends one at a time.
- Only a shop that owes can be reminded.

## Acceptance & Test criteria
1. The list shows only shops that owe, largest first; search, area and minimum work.
2. The message is filled from the template with today's due.
3. WhatsApp opens the right number and text and is recorded once.
4. SMS sends the configured fields and is recorded as sent, failed or unknown.
5. Without SMS setup the SMS buttons are absent and a forged call is refused.
6. A second reminder the same day warns first; two at once send one.
7. Bulk skips shops reminded today and wrong numbers, and shows the result.
8. The key is encrypted and never in a page, the audit log or a stored answer.
9. http, private addresses and redirects are refused.
10. Only `reminder.send` opens the pages; only `settings.manage` the settings.
11. Bangla and English, phone width and dark mode work.

## Deploy notes
Migration, `PermissionSeeder`, `RoleSeeder` for Admin. The server needs outgoing https. Changing `APP_KEY` makes the saved key unreadable; enter it again.

## Open questions
Which SMS company; its field names come from its API page.
