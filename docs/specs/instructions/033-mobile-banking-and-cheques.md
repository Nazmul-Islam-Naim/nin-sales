---
id: 033
title: Mobile banking and cheques
date: 2027-01-02
status: frozen
---

# Instruction 033: Mobile banking and cheques

## Original request
"ha, commit kore push koro, bKash o cheque banao" (first half of REQ-033 "bKash, Cheque and bank reconciliation", PRD §8)

## Assumptions & corrections
- bKash/Nagad is its own account type and a transaction number can be written. The money arrives in the owner's own wallet; the software only keeps the accounts.
- A shop's cheque only enters the cheque register. The due goes down when the bank clears it, and stays as it was if it bounces.
- A cheque given to a supplier follows the same rule.
- The menu shows how many cheques have reached their date.
- The work is split: this spec is bKash and cheques, bank reconciliation is the next one.

## Agreed scope
Mobile account type, transaction number on retailer and supplier payments, cheque register with clear, bounce, cancel and deposit again.

## Out of scope
Direct bKash/Nagad API (needs a merchant contract), bank statement matching, cheque printing.
