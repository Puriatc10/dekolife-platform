# ADR-0013: Reserve stock atomically at checkout and commit it on verified payment

- **Status:** Accepted (agent decision, pending owner review)
- **Date:** 2026-12-08
- **Deciders:** Architecture owner; Inventory/Orders backend owners; QA owner
- **Related:** REQ-STK-001…004, REQ-CRT-003/005/007, REQ-PAY-011/015, REQ-ORD-008/009; AMB-STK-001, AMB-STK-003, AMB-PAY-005; ADR-0005, ADR-0012, ADR-0014

## Context

The implemented Inventory module stores unsigned `on_hand` and `reserved` counters per product/variant/warehouse in `stk_stock_items`; availability is `on_hand - reserved`. `StockService` locks a single stock row for adjustments and appends `stk_stock_movements`, but there is no reservation entity or multi-row checkout command yet. The supplier stock form can currently lower `on_hand` without considering a future reserved count, so the reservation service and the adjustment guard must be designed together.

Adding to a cart must not hold scarce stock for an abandoned basket. Payment must not oversell the last unit when two buyers check out concurrently. A multi-supplier checkout must not leave supplier A reserved when supplier B has insufficient stock. Finally, an unpaid reservation must expire without racing a verified gateway capture into both `paid` and `expired` states.

The existing documents use both 20 and 30 minutes for the hold TTL. The value is therefore configuration (`AMB-STK-001`), not a constant hidden in jobs; the proposed default remains 20 minutes from DEC-017 until the client resolves the conflicting 30-minute requirement sketch.

## Decision

### 1. Reservation boundary

- Cart add/update and read-only checkout quotes perform soft availability checks only; they create no hold.
- Clicking **place order** starts one all-or-nothing checkout transaction. It re-resolves price, eligibility, shipping and stock, creates the parent/sub-orders/items and all `stk_stock_reservations`, and marks the cart converted. Only after commit may Payments call the gateway.
- Every reservation for one parent has the same `expires_at` as `ord_orders.expires_at`. A payment retry against the same live order creates a new payment attempt, never a second stock reservation.
- Inventory remains the only writer of `stk_stock_items`, `stk_stock_reservations` and `stk_stock_movements`. Orders calls the Inventory application service inside the shared database transaction; Orders never writes `stk_*` tables itself.
- No gateway, shipping carrier, notification or other network call occurs inside the transaction.

A reservation row is per order item and stock row (`held`, then `committed`, `released` or `expired`). Splitting one line across warehouses creates several reservation rows but never several order items. The unique key is `(order_item_id, stock_item_id)`; a second checkout command for the same order item is a no-op.

### 2. Lock strategy for multi-supplier carts

Before checkout, the quote resolves each line to concrete stock rows. A product-level line uses its `(product_id, NULL variant_id, warehouse_id)` row; a variant line uses the variant row. Missing stock rows are unavailable and are not created during checkout.

The checkout command:

1. Locks the cart row and verifies its `lock_version` and idempotency key.
2. Locks the selected coupon row, if any, using the Promotions service.
3. Aggregates requested quantities by `stock_item_id` (including duplicate cart lines), sorts the ids numerically, and executes `SELECT … WHERE id IN (…) ORDER BY id FOR UPDATE`.
4. Re-reads every requested row, verifies the product/variant is still sellable and checks `on_hand - reserved >= requested_quantity` for each row.
5. Locks/writes order records and reservation records through their owning services, increments each stock row's `reserved`, appends reservation movement evidence, and commits the whole cart.

Payment capture and unpaid cancellation/expiry use the shared order **payment row → parent order → coupon → stock rows ascending → existing reservation rows ascending**. They re-read reservation state after every lock. Stock adjustments lock only their stock row and never take an order/reservation lock, so they cannot invert this hierarchy.

A SQLSTATE `40001` deadlock or lock-timeout rolls back the entire command and retries at most three times with jitter at the application-command boundary. The same idempotency key is reused. Retry is not a substitute for the lock order, and no supplier group is committed before another supplier group.

### 3. Counter and movement semantics

`stk_stock_items.reserved` counts **held units only**. `available = on_hand - reserved` at every stage. `stk_stock_movements` gains a nullable `reservation_id` and a `reserved_after` value so both counters are auditable; `delta` remains the change to `on_hand`.

| Operation | `on_hand` delta | `reserved` delta | Reservation transition | Movement reason |
|---|---:|---:|---|---|
| Reserve at checkout | 0 | `+quantity` | — → `held` | `reservation` |
| Expire unpaid | 0 | `-quantity` | `held` → `expired` | `release` |
| Cancel unpaid | 0 | `-quantity` | `held` → `released` | `release` |
| Commit on verified full payment | `-quantity` | `-quantity` | `held` → `committed` | `sale` |
| Future paid cancellation/restock | `+quantity` | 0 | `committed` → `released` | `return` |

For example, stock 10 with a held quantity 2 has available 8. After payment it has on-hand 8, reserved 0 and available 8: the hold became a sale without changing availability a second time. Shipment does not decrement stock again. A paid-cancellation restock belongs to F-04 in ADR-0012 and is not enabled by this design step.

Reservation/release movements may have `delta = 0`; all other movement reasons keep the existing non-zero-delta rule. Each movement carries a deterministic unique `reference` (`reservation:{id}:hold`, `reservation:{id}:commit`, `reservation:{id}:release`) and `on_hand_after`/`reserved_after`. Replaying a terminal reservation operation returns the original result without changing counters or inserting another movement.

### 4. Stock or product changes between cart and checkout

The cart stores display prices and availability only as advisory snapshots. At place-order time the server builds a new quote and compares its deterministic `quote_hash` with the hash the buyer acknowledged.

- **Price, discount, coupon, shipping or seller change:** return `409 checkout_changed`; create no order and no hold. Show old/new values and require explicit acknowledgement of the new quote. A price increase is never silently accepted.
- **Insufficient stock on any row:** roll back every supplier group and return `409 stock_changed` with each affected cart line, requested quantity and currently available quantity. Do not clamp quantities, drop lines, create backorders or partially place the order automatically. The cart remains active for buyer correction.
- **Product archived, variant disabled or seller unavailable:** treat the line as unavailable and use the same all-or-nothing refusal.
- **Stock reduced but still sufficient, or increased:** proceed with the newly acknowledged quote.
- **Stock changes after reservation but before payment:** the held units are protected by `reserved`; other buyers cannot consume them. Supplier/admin correction that would set `on_hand < reserved` is refused with `409 stock_below_reserved`. An explicit operational cancellation/rebalancing flow is required instead of editing around the guard.

This behaviour implements REQ-CRT-007 and REQ-STK-004 without guessing a partial-fulfilment policy. Partial fulfilment after supplier acceptance remains a separate business workflow (REQ-ORD-020).

### 5. Commit on payment

The payment callback handler first verifies the gateway outside the database transaction (ADR-0014). The capture-application command then:

1. Locks payment, parent, coupon, stock and reservations in §2 order.
2. Requires payment to be unapplied, exact expected amount/order reference, parent `awaiting_payment`, every reservation `held`, and every `expires_at > now` at application time.
3. Applies each stock row's `on_hand -= quantity` and `reserved -= quantity`, writes one `sale` movement per reservation and changes all reservations to `committed` in one transaction.
4. Redeems the coupon, moves the parent/sub-orders through O-02/S-02, records payment allocations and outbox events, and commits.

If any guard fails, no stock, coupon, order or ledger effect is applied. A verified payment that arrives after expiry is real money but not a successful order: record it as a late capture and enter the refund/reconciliation path in ADR-0014. Never resurrect the order or re-reserve stock automatically.

### 6. Release on unpaid cancellation and expiry

Unpaid buyer/admin cancellation and scheduler expiry invoke the same `ReleaseUnpaidOrder` application command. It locks in capture order, verifies that capture has not been applied, releases every held reservation and coupon hold, moves parent/children to `cancelled` or `expired`, and writes history/outbox atomically. Terminal replays are no-ops.

`orders:expire-unpaid` runs every minute with `withoutOverlapping()`. It selects candidate order ids using `(status='awaiting_payment', expires_at)` and processes bounded id chunks. Each order is independently locked and expired through the same command; there is no bulk counter update and no independent second releaser racing it. A failed order is logged/retried without preventing other orders from expiring.

The scheduler is a backstop, not the correctness condition: capture checks `expires_at` under lock even if the scheduler is down, and expiry checks for an applied capture under the same locks. Thus the race has exactly two legal outcomes:

- capture commits first → expiry sees `paid` and does nothing;
- expiry commits first → capture sees `expired`, records late capture and starts refund/reconciliation.

### 7. Invariants enforced in service and schema tests

1. `on_hand >= 0`, `reserved >= 0`, and `on_hand >= reserved` for every stock row.
2. `reserved` equals the sum of quantities on that stock row's `held` reservations.
3. Available stock is never persisted and never goes below zero.
4. Every `held` reservation belongs to exactly one `awaiting_payment` parent and has a finite expiry.
5. A parent is `paid` only when every one of its reservations is `committed`; an unpaid terminal parent has no `held` reservations.
6. One reservation reaches each of `committed` and `released`/`expired` at most once; commit and release are mutually exclusive.
7. For every order item, reserved/committed quantities across stock rows equal the item quantity.
8. Each movement's `on_hand_after` and `reserved_after` match the locked counters it produced; deterministic references prevent duplicates.

## Consequences

**Positive**

- Concurrent buyers cannot oversell, including multi-line and multi-supplier carts.
- Checkout failure leaves no partial order, stock hold or coupon hold.
- Payment converts a hold into a sale exactly once and expiry/capture has a deterministic winner.
- Both stock counters and every transition are reconstructable from movement/reservation records.
- Supplier corrections cannot silently invalidate units already promised to a buyer.

**Negative**

- Checkout serialises on shared stock and coupon rows; hot SKUs/coupons can reduce throughput. Short transactions and no external calls are mandatory.
- Global lock ordering is cross-module discipline and needs contract tests, not just code review.
- A 20-minute hold can still strand stock during gateway outages; monitoring expiry backlog is required.
- Late verified captures require refunds and support work rather than automatic order recovery.

**Neutral**

- Warehouse allocation is resolved before locking; the lock order, not supplier order, determines deadlock behaviour.
- Whole-unit quantities match the current Inventory API. Fractional selling units require a separate scaled-quantity decision before implementation, not an implicit float conversion.

## Alternatives considered

| Alternative | Why it lost |
|---|---|
| Reserve on add-to-cart | Abandoned carts would consume availability for no commercial benefit. |
| Check availability without row locks | Two buyers can both read the last unit and both pay. |
| Reserve/commit each supplier independently | A later supplier failure strands earlier holds and produces partial checkouts. |
| Optimistic counter updates only | Retries and version checks help, but multi-row all-or-nothing reservation plus explicit locks is clearer and matches the existing writer. |
| Keep `reserved` after payment until shipment | Either double-counts the sale if `on_hand` also falls, or delays the accounting sale contrary to REQ-STK-003; the two-counter commit above preserves availability. |
| Expire reservations independently of orders | Can leave a live order without stock or double-release during capture. One orchestrating command is required. |
| Restore stock and accept any late payment | Can oversell inventory released to another buyer; late capture goes to refund/reconciliation instead. |

## References

- Contract page 5 / appendix 2 clauses 3 and 6; page 8 / appendix 5 clause 15; page 10 / appendix 11 clauses 1, 14–15.
- `docs/requirements/functional-requirements.md` REQ-STK-001…004, REQ-CRT-003/005/007, REQ-PAY-011/015.
- `app/Modules/Inventory/Application/StockService.php`, `app/Modules/Inventory/Domain/Models/StockItem.php`, and `app/Modules/Inventory/database/migrations/2026_12_06_000350_create_stk_inventory.php` (current counters and single-row lock boundary).
- ADR-0006 (database queue), ADR-0012 (O-02/O-03/O-04 and paid-cancellation future state), ADR-0014 (verified capture and late-payment handling); `docs/architecture/background-jobs.md` §2–§4.
