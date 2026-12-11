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

Payment capture and unpaid cancellation/expiry follow the one lock ladder shared with ADR-0012 §6 and ADR-0014 §4: **`pay_payments` → `ord_orders` → `ord_sub_orders` ascending → `prm_coupons` → `stk_stock_items` ascending → `stk_stock_reservations` ascending**. They re-read reservation state after every lock.

The sub-order step belongs in the ladder explicitly, not implicitly. Capture moves every child `awaiting_payment → awaiting_confirmation` (§5 step 4), so it locks child rows; a paid cancellation locks its child too. If capture took the parent, then the coupon and stock rows, and only then the child, a cancellation holding that child and waiting for a stock row would close a cycle against a capture holding the stock row and waiting for the child. Paid cancellation and restock (F-04/F-08) also lock their stock and reservation rows **ascending by `id`**, never in cart or request order.

Stock adjustments lock only their stock row and never take an order/reservation lock, so they cannot invert this hierarchy.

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

1. Locks payment, parent, sub-orders ascending, coupon, stock rows and reservations in the §2 ladder.
2. Requires payment to be unapplied, exact expected amount/order reference, parent `awaiting_payment`, every reservation `held`, and every `expires_at > now` at application time.
3. **Requires the coupon redemption to still be `reserved` and applies the discount it recorded — it does not re-run eligibility.** The quote the buyer acknowledged is a price contract: if the coupon's `valid_to` passes, or the coupon is paused, or the cart no longer satisfies a threshold between checkout and capture, the captured payment must still receive the discount it was quoted. Re-validating eligibility here silently charges more than the acknowledged `quote_hash` permitted, which is exactly the failure DEC-102 forbids at checkout. Conversely, a redemption that is no longer `reserved` (released by an expiry or cancellation) is a hard guard failure: capture must not proceed on the `late_capture`/refund path silently, and must not redeem a second time — it raises `coupon_reservation_lost` and applies no order effect.
4. Applies each stock row's `on_hand -= quantity` and `reserved -= quantity`, writes one `sale` movement per reservation and changes all reservations to `committed` in one transaction.
5. Redeems the coupon, moves the parent/sub-orders through O-02/S-02, records payment allocations and outbox events, and commits.

If any guard fails, no stock, coupon, order or ledger effect is applied. A verified payment that arrives after expiry is real money but not a successful order: record it as a late capture and enter the refund/reconciliation path in ADR-0014. Never resurrect the order or re-reserve stock automatically.

### 6. Release on unpaid cancellation and expiry

Unpaid buyer/admin cancellation and scheduler expiry invoke the same `ReleaseUnpaidOrder` application command. It locks in capture order, verifies that capture has not been applied, releases every held reservation and coupon hold, **releases the wallet leg if the checkout applied one**, moves parent/children to `cancelled` or `expired`, and writes history/outbox atomically. Terminal replays are no-ops.

The wallet leg is a money movement, not a stock movement, and it is the easiest one to leave behind. DEC-114 lets a checkout pay part of the total from the wallet and the remainder through one gateway, so an order can be debited before the buyer ever reaches the bank. Three rules keep that debit from becoming orphaned:

1. The debit is a ledger posting with a deterministic reference `wallet:{order_id}:apply`, and it is written inside the same transaction that creates the order; there is no window in which the order exists without its wallet leg and none in which the wallet is debited without an order.
2. `ReleaseUnpaidOrder` posts the compensating entry with reference `wallet:{order_id}:release` in the same transaction that expires or cancels the order and releases stock. It is guarded by the ledger's unique `reference`, so a scheduler pass and a buyer cancellation cannot both release it.
3. A `late_capture` refund (ADR-0014 §7) refunds **only the verified gateway amount**. The wallet leg is released by rule 2, never by the refund path — otherwise an expired order returns the buyer's wallet money twice: once through `wallet:{order_id}:release` and once through the refund of the gateway leg if the two are conflated.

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
9. A wallet-funded checkout has exactly one `wallet:{order_id}:apply` posting and at most one `wallet:{order_id}:release` posting; an expired/cancelled order with a wallet leg has both, and a captured one has only the debit.

## Adversarial review — 2026-12-11

The design was attacked as an attacker would attack it: last unit at checkout, capture against expiry, coupon last use, duplicate and replayed callbacks, and the multi-supplier lock order. Findings fixed in this ADR:

| ID | Severity | Attack | Resolution |
|---|---|---|---|
| `RV-03` | High | Deadlock between capture and a refund-creating cancellation, because the two ADRs specified different ladders and capture's ladder omitted sub-orders. | One ladder, stated once in ADR-0012 §6 and repeated here with the sub-order step explicit; paid cancellation/restock lock stock and reservation rows ascending. |
| `RV-04` | High | Wallet debited, gateway leg abandoned, order expires: nothing in this ADR released the wallet, so the money stays debited for ever — or, if the refund path is used instead, comes back twice. | §6 wallet-leg rules with deterministic `apply`/`release` references and the "refund only the verified gateway amount" boundary. |
| `RV-08` | Medium | Capture locks parent → coupon → stock → reservations while a cancellation locks parent → child → stock; the child row is the missing rung that closes the cycle. | Sub-order locked explicitly, ascending, in the ladder and in §5 step 1; restock ordering stated. |
| `RV-09` | Medium | A coupon whose window closes (or whose threshold stops matching) between checkout and capture is re-validated by the natural implementation, so the buyer is charged more than the `quote_hash` they acknowledged; the mirror case — the reservation was already released — redeems a second time. | §5 step 3: apply the recorded allocation, never re-run eligibility; a lost reservation is a hard guard failure, not a silent `late_capture`. |
| `RV-22` | Low | No test proved either direction of `RV-09`. | Cross-check added to the backlog in `../delivery/cart-orders-task-list.md` (`C05`, `C09`). |

Rejected as not-a-finding, after checking: the last-unit race (the sorted `FOR UPDATE` re-read plus the `on_hand - reserved >= qty` check closes it), coupon over-run at checkout (`prm_coupons.reserved_count` is incremented under the coupon lock, so a second buyer cannot reserve the last use), and double expiry (one command, terminal replays are no-ops).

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
