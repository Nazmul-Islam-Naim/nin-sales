---
id: 031
title: Credit approval or hard block
date: 2027-01-02
status: frozen
---

# Instruction 031: Credit approval or hard block

## Original request
Sheet requirement REQ-031 (source: PRD §8, Phase 2):
"Manager approval or block when credit limit exceeded"

User, to the card for REQ-031: "ha, commit kore push koro, bakir simar onumodon banao"

## Assumptions & corrections
1. Three rules in settings: warning only (as today, the default), approval needed, full block.
2. With "approval needed", staff send a request and a manager says yes or no.
3. An approval is for one sale, one retailer and up to the asked amount, and ends the same day.
4. Whoever may approve can save directly.
5. POS and orders follow the same rule. A sale paid in full is never stopped.

## Agreed scope
- Setting, permission, request and decision, use in order form and POS, list of approvals, tests.

## Out of scope
- Messages by SMS or email, a limit per staff member, keeping the unfinished order for the staff after they close the page.
