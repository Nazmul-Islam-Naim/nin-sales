---
id: 019
title: Delivery and trips
date: 2026-12-10
status: frozen
---

# Instruction 019: Delivery and trips

## Original request
Sheet requirement REQ-019 (source: PRD 3.10, data dictionary group 7, screens H1 to H4):
"Delivery and trips: per invoice delivery (own vehicle, courier, pickup), trips with several invoices, status history, a delivery user sees only their own trips"

User: "ok" to the card for REQ-019, including the recommended rule that a delivery must be cancelled before its invoice can be voided.

## Assumptions & corrections
1. One delivery per invoice. A voided invoice cannot get a delivery. An invoice with a non-cancelled delivery cannot be voided: the delivery must be cancelled first, and an invoice whose delivery is already delivered cannot be voided at all (use a Credit Note). Spec 012 is amended.
2. Status order: Pending, Packed, On the way, Delivered. One step back is allowed to fix a mistake and is logged. Moving back from Delivered needs Manager or Admin (`delivery.reopen`). A delivery can also be cancelled (new status `cancelled`) while it is not delivered.
3. Methods: Own (trip with driver and vehicle), Courier (name, tracking number, fee), Pickup (customer collects; goes straight from Packed to Delivered).
4. Trip status: Planned, On the way, Completed. Starting a trip sets its deliveries to On the way. A trip can be completed only when every delivery on it is Delivered or Cancelled.
5. The driver is either a user with the Delivery role (`driver_user_id`) or just a name for a driver without a login. A Delivery-role user sees only deliveries whose trip has them as driver. Courier and pickup deliveries have no trip, so a Delivery-role user never sees them.
6. Courier fee is information only. "Add as expense" creates one `courier` expense through spec 017's `delivery_id` link, once only.
7. A Delivery-role user sees no prices and no retailer due, only retailer name, address, phone, items and quantities.
8. Delivered time and the acting user are stored, and every status change is logged in `DeliveryStatusLog`.
9. An invoice does not need a delivery.
10. No separate driver app in Phase 1: the same web pages work on a phone for drivers.
11. No GPS or map.

## Agreed scope
- Migrations and models for `deliveries`, `delivery_trips`, `delivery_status_logs`.
- Delivery list (H1) and detail (H2), trip list and create (H3), trip detail (H4).
- "Create delivery" button on the invoice, "add as expense" for courier fee.
- Print template P4 (trip sheet, A4).
- Amendment of spec 012 void rules and of the permission seeder.
- Audit: delivery cancelled and reopened.

## Out of scope
- GPS, maps, route optimisation, driver mobile app, SMS to customers, proof-of-delivery photos or signatures.
