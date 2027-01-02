---
id: 032
title: SMS and WhatsApp due reminders
date: 2027-01-02
status: frozen
---

# Instruction 032: SMS and WhatsApp due reminders

## Original request
Sheet requirement REQ-032 (source: PRD §8, Phase 2): "Due reminders to retailers"

User, to the card for REQ-032: "ok"

## Assumptions & corrections
1. WhatsApp: a button opens WhatsApp with the message written; the staff member sends it. No cost.
2. SMS: sent by the software through an SMS company the owner signs up with; off until it is set up. WhatsApp works without it.
3. Nothing is sent automatically. Staff pick the shops, see the message and send.
4. A second reminder to the same shop on the same day gives a warning.
5. No message goes to a real number during testing.

## Agreed scope
- Reminder page, message template, history, SMS settings, new permission, tests.

## Out of scope
- Scheduled sending, WhatsApp Business API, delivery reports from the SMS company, other kinds of messages.
