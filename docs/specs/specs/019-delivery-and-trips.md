---
id: 019
title: Delivery and trips
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/019-delivery-and-trips.md
---

# Spec 019: Delivery and trips

## Summary
Track how each invoice reaches the retailer: own vehicle, courier or pickup. Group several deliveries into one trip for a vehicle and driver, record every status change, and let a driver see only their own trip without prices.

## Problem & Goal
Orders leave the warehouse in vans or by courier. The owner must know what is on which vehicle, what was delivered, and where each parcel is. Goal: a simple delivery record per invoice, trip sheets for loading, a clear history of changes, and a safe restricted view for drivers.

## Scope
In: tables, models, services, screens H1 to H4, status log, courier expense link, trip print P4, amendment of the invoice void rule, tests.
Out: GPS, maps, driver app, SMS, proof of delivery.

## Analysis
- **Existing work:** specs 001 to 018. Invoice (012), expense with `delivery_id` (017), users and roles (003, 004), print profiles (015), audit (005). Permissions: `delivery.view`, `delivery.update`, `trip.create`, `trip.view` already planned; `delivery.reopen` and `delivery.cancel` are added to the seeder here.
- **Data:** `Delivery`, `DeliveryTrip`, `DeliveryStatusLog` as in `docs/specs/data-dictionary.md` group 7, with these dictionary v5 changes: `deliveries.status` also allows `cancelled`; `deliveries.cancel_reason` (varchar 255, nullable) is added.
- **Risks:**
  1. A driver seeing prices or other retailers' data. Mitigation: a dedicated `DeliveryViewModel` without price, due or cost fields for the Delivery role, and a query scope limiting to the driver's own trips; tests inspect HTML and component state.
  2. Invoices voided while goods are on a van. Mitigation: invoice void refuses unless the delivery is cancelled, and refuses outright once delivered (decision).
  3. Status jumping or race conditions between two users. Mitigation: transitions validated by a state machine and the row locked during the change.
  4. Double expense for the courier fee. Mitigation: spec 017's unique `delivery_id` on expenses plus a service check.
  5. Trips completed with undelivered parcels. Mitigation: completion rule below.

## Design

### Data
- `delivery_trips` and `deliveries` per dictionary; `deliveries.invoice_id` unique; index on `trip_id` and `status`.
- `delivery_status_logs` insert-only (same guard as `AuditLog`).
- Trip number `TRIP-000001` from the shared counters.

### State machine (`DeliveryStateMachine`)
Allowed moves: `pending -> packed -> on_the_way -> delivered`; one step back at a time except from `delivered`, which needs `delivery.reopen`; `pending`, `packed` or `on_the_way` can move to `cancelled` with `delivery.cancel` and a reason. Pickup deliveries may go `packed -> delivered` directly. `cancelled` is final. Every move writes a `DeliveryStatusLog` row (from, to, user, time) and, for `delivered`, sets `delivered_at`; reopening clears it and also writes `AuditService::record('delivery.reopened', ...)`; cancellation writes `delivery.cancelled` with the reason.

### Services
- `DeliveryService::create(invoice, method, ...)`: refused for void invoices and when a delivery already exists; method Own needs a trip (or leaves it unassigned until added to a trip); Courier takes name, tracking and fee; Pickup needs nothing more. Status starts at `pending`.
- `DeliveryService::changeStatus(delivery, toStatus, ?reason)`: enforces the state machine and permissions, locks the row, logs.
- `DeliveryService::addExpenseForCourierFee(delivery)`: requires `expense.create`; creates one `courier` category expense through `ExpenseService::create()` with `delivery_id`; refused when one already exists or the fee is zero.
- `TripService::create(date, driverUser|driverName, vehicleName, vehicleNo)`, `addDeliveries(trip, deliveryIds)` (only own-method, non-cancelled, unassigned deliveries), `removeDelivery`, `start(trip)` (sets planned deliveries on it to `on_the_way` after confirming each is at least packed), `complete(trip)` (every delivery must be `delivered` or `cancelled`).

### Amendment of spec 012
`InvoiceService::void` also refuses when the invoice has a delivery that is not `cancelled`, with the message "cancel the delivery first" (and "use a Credit Note" when it is delivered). Add criterion 11b to spec 012.

### Visibility rules
Users with `delivery.view` see all deliveries. The Delivery role is scoped: only deliveries whose trip has `driver_user_id = current user`. Courier and pickup deliveries (no trip) are hidden from that role. The Delivery role gets the restricted view model (retailer name, address, phone, item names and quantities, status, note) and can change status of their own deliveries up to `delivered`.

### Screens
- **H1 Delivery list** (`delivery.view`): invoice number, retailer, address, area, method, trip, status badge (icon plus text), date; filters: status, method, trip, date range; Delivery role sees only its own, with no money columns.
- **H2 Delivery detail** (`delivery.update` for changes): invoice summary (no prices for the Delivery role), method fields, courier name, tracking and fee, status buttons matching allowed moves, status history list, "Add courier fee as expense" (for users with `expense.create`), "Cancel delivery" with reason.
- **H3 Trip list and create** (`trip.create`): date, driver (user picker or free-text name), vehicle, status; create form with a picker listing unassigned own-method deliveries (invoice, retailer, area) to add several at once.
- **H4 Trip detail** (`trip.view`): vehicle and driver, deliveries in order with retailer, address and items summary, buttons "Start trip" and "Complete trip" with their conditions, "Print trip sheet" (P4).
- **Invoice detail (spec 012 F4):** shows delivery status and a "Create delivery" button for `delivery.update` users.
- **P4 Trip sheet** (A4): trip header, one block per delivery (retailer, address, phone, items and quantities, signature line), no prices.

### Localisation and format
Statuses with icon and text in Bangla or English; dates and times per preference; large touch-friendly buttons for driver pages.

## Acceptance & Test criteria
1. A delivery can be created for an active invoice once; a second delivery or one on a voided invoice is refused.
2. Status moves follow the state machine; invalid jumps are refused; each valid move writes a `DeliveryStatusLog` row with user and time, and `delivered` sets `delivered_at`.
3. Moving back from `delivered` needs `delivery.reopen`, clears `delivered_at` and writes `delivery.reopened`.
4. Cancelling needs `delivery.cancel` and a reason, is final, and writes `delivery.cancelled`.
5. A trip can hold several own-method deliveries; courier and pickup deliveries cannot join a trip.
6. Starting a trip requires every delivery on it to be at least `packed` and sets them to `on_the_way`; completing requires all to be `delivered` or `cancelled`.
7. A Delivery-role user sees only deliveries of trips where they are the driver, and the HTML and component state contain no prices, due or cost.
8. A Delivery-role user cannot open another driver's delivery by changing the URL (403).
9. Invoice void is refused when its delivery is not cancelled and refused for good when delivered; after cancelling the delivery the void works (spec 012 criterion 11b).
10. "Add courier fee as expense" creates exactly one `courier` expense linked by `delivery_id`; a second attempt and a zero fee are refused.
11. Status logs cannot be edited or deleted (model guard, no routes).
12. The trip sheet prints without prices.
13. Users without the matching permission get 403 and see no menu entry or button.
14. Feature tests cover items 1 to 13.

## Deploy notes
Run migrations and re-run the permission seeder (adds `delivery.reopen`, `delivery.cancel`). No extra settings.

## Open questions
- Should a delivered parcel capture a signature or photo later? Not in Phase 1.
- Should customers receive a message at each status change? Phase 2 (SMS and WhatsApp).
