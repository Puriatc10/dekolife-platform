# Cart, Order, Payment and Shipping Data Model

| | |
|---|---|
| **Purpose** | Physical design contract for the initial multi-supplier checkout, including concurrency controls and immutable commercial evidence. |
| **Audience** | Backend engineers, database reviewers, QA, Finance reviewers. |
| **Status** | Accepted design for implementation planning; no migration or feature code is included in this step. |

**Source:** `docs/canonical-context.md` §3/§5; ADR-0004, ADR-0005, ADR-0008, ADR-0012…0014; contract page 5 / appendix 2 clause 6, page 8 / appendix 5 clauses 15 and 40, page 9 / appendix 5 clause 43, page 10 / appendix 11 clauses 12–15, page 11 / appendix 12 clauses 12–14 and appendix 13 clauses 1–7.

This document refines the earlier broad sketches in `data-dictionary.md` where they conflict on seller identity, whole-unit inventory, callback table names or reservation counters. It is the implementation authority for the tables below; unrelated tables remain governed by the dictionary and `database-conventions.md`.

## 1. Global rules

- Table prefixes are exactly `crt_` (Cart), `prm_` (Promotions), `ord_` (Orders), `pay_` (Payments), `stk_` (Inventory) and `shp_` (Shipping).
- Every money column is signed `BIGINT` containing an **integer number of Toman** and named `*_amount`; order/payment/coupon amounts have `CHECK (… >= 0)`. All arithmetic uses `App\Shared\Money`. Percentage rules use integer basis points (`10000 = 100%`), never float.
- `currency CHAR(3)` is fixed to `IRT` on money-bearing headers. All datetimes are UTC `DATETIME(3)`. Mutable aggregates carry `lock_version INT UNSIGNED NOT NULL DEFAULT 0`.
- Public URL identifiers are `public_id CHAR(26)` with unique `ascii_bin` collation. Internal ids are `BIGINT UNSIGNED` auto-increment.
- Initial quantities are `INT UNSIGNED`, matching the current `StockService` API and `stk_stock_items` columns. Fractional metres/square-metres require a scaled-quantity ADR before implementation; no `DECIMAL`/float is silently mixed into stock or money arithmetic.
- Order, payment, shipment, refund and history rows use `ON DELETE RESTRICT`; they are never hard-deleted. Cart items may cascade only while their cart has no converted order. Snapshots are write-once JSON, never queried as a substitute for money columns.
- `seller_user_id` references `users.id` and copies the current `cat_products.supplier_id`. `seller_role_code` is a snapshot (`supplier` or `store`), not a polymorphic foreign key. One seller user has one sub-order per parent.

## 2. Relationship summary

```mermaid
erDiagram
    CRT_CARTS ||--|{ CRT_CART_ITEMS : contains
    CRT_CARTS |o--o| ORD_ORDERS : converts_to
    ORD_ORDERS ||--|{ ORD_SUB_ORDERS : splits_into
    ORD_SUB_ORDERS ||--|{ ORD_ORDER_ITEMS : contains
    ORD_ORDERS ||--|{ ORD_ORDER_STATUS_HISTORY : audits
    ORD_SUB_ORDERS |o--|{ ORD_ORDER_STATUS_HISTORY : audits
    ORD_ORDERS ||--|{ PAY_PAYMENTS : attempts
    PAY_PAYMENTS ||--|{ PAY_PAYMENT_ALLOCATIONS : allocates
    ORD_SUB_ORDERS ||--|{ PAY_PAYMENT_ALLOCATIONS : receives
    PAY_PAYMENTS ||--|{ PAY_CALLBACKS : evidences
    PAY_PAYMENTS ||--|{ PAY_REFUNDS : reverses
    PRM_COUPONS ||--|{ PRM_COUPON_REDEMPTIONS : tracks
    ORD_ORDERS |o--|| PRM_COUPON_REDEMPTIONS : reserves_once
    ORD_ORDER_ITEMS ||--|{ STK_STOCK_RESERVATIONS : holds
    STK_STOCK_ITEMS ||--|{ STK_STOCK_RESERVATIONS : protects
    ORD_SUB_ORDERS |o--|| SHP_SHIPMENTS : ships_once
    SHP_SHIPMENTS ||--|{ SHP_SHIPMENT_EVENTS : tracks
```

## 3. Cart (`crt_`)

### `crt_carts`

| Field group | Design |
|---|---|
| Identity/owner | `id`, `public_id`, nullable `user_id`, nullable `guest_token_hash`; exactly one owner form is present. `guest_token_hash` stores a hash, never the raw cookie token. |
| Pricing context | `buyer_role_code`, `currency`, nullable `coupon_id`, `coupon_code_snapshot`. |
| Advisory projection | `items_count`, `subtotal_amount`, `discount_amount`, `shipping_amount`, `total_amount`, `quote_hash`, `quoted_at`. These values are for display only and are re-resolved at checkout. |
| Lifecycle | `status` (`active`, `converted`, `merged`, `expired`), `last_activity_at`, `expires_at`, nullable `converted_order_id`, `lock_version`, `created_at`, `updated_at`. |

Constraints/indexes: unique `public_id`; unique nullable `guest_token_hash`; generated `active_user_key = IF(status='active', user_id, NULL)` with a unique index for one active account cart; unique nullable `converted_order_id`; index `(user_id, status, last_activity_at)` and `(status, expires_at)`. Checkout requires `status='active'` and a matching `lock_version`/`quote_hash`.

### `crt_cart_items`

| Field group | Design |
|---|---|
| Line identity | `id`, `cart_id`, `product_id`, nullable `variant_id`, `seller_user_id`; `seller_user_id` is copied from the product and revalidated at quote/checkout. |
| Quantity/display | positive `quantity`, `display_unit_amount`, nullable `price_snapshot_json`, nullable `availability_snapshot_json`; both snapshots are advisory and may be stale. |
| Ordering/timing | `added_at`, `updated_at`. |

A generated `variant_key = COALESCE(variant_id, 0)` participates in `UNIQUE(cart_id, product_id, variant_key)`, so a product-level line cannot be duplicated through MySQL `NULL` semantics. Index `product_id`/`variant_id` for stale-line evaluation. No cart row reserves stock.

## 4. Coupons and concurrent usage (`prm_`)

### `prm_coupons`

| Field group | Design |
|---|---|
| Identity/rule | `id`, unique normalised `code`, `status` (`draft`, `active`, `paused`, `revoked`, `expired`), nullable `fixed_amount`, nullable `discount_basis_points`, nullable `maximum_discount_amount`, `minimum_subtotal_amount`, `currency`. Exactly one of `fixed_amount` and `discount_basis_points` is set; basis points are between 1 and 10000. |
| Eligibility | `eligibility_json`: `role_codes[]`, optional `supplier_user_ids[]`, `category_ids[]`, `product_ids[]`, `first_invoice_only` and `consumer_only`. All present constraints are AND-ed and evaluated in PHP at quote/checkout; this JSON is not used for SQL filtering. |
| Window/limits | `valid_from`, nullable `valid_to`, nullable `total_usage_limit`, nullable `per_user_usage_limit`, `reserved_count`, `used_count`, `created_by_id`, `created_at`, `updated_at`. |

`reserved_count + used_count <= total_usage_limit` when a total limit exists; counters are non-negative. `used_count` counts successful paid redemptions only. Codes are normalised to uppercase before storage and compared with `ascii_bin`, giving one case-insensitive interpretation.

### `prm_coupon_redemptions`

| Field | Design |
|---|---|
| Links | `id`, `coupon_id`, `order_id`, `user_id` |
| Actual value | `discount_amount`, `allocation_snapshot_json` (per-order-item integer Toman allocation and rounding residual) |
| Lifecycle | `status` (`reserved`, `redeemed`, `released`, `expired`, `reversed`), `reserved_at`, `expires_at`, nullable `redeemed_at`, nullable `released_at` |
| Audit | `transition_key` (unique for each state effect), `created_at`, `updated_at` |

`UNIQUE(order_id)` enforces one coupon per parent order. Indexes `(coupon_id, status)` and `(coupon_id, user_id, status)` support counters and per-user validation.

**Concurrency protocol.** Every coupon state change locks the `prm_coupons` row first. While that lock is held, the service rechecks status/window/eligibility, counts this user's `reserved` + `redeemed` rows, verifies both limits, inserts the redemption and updates counters. All writers—including expiry, cancellation, payment and replay—use the same lock, so read-then-write cannot overrun a total or per-user limit.

- Checkout: insert `reserved`, increment `reserved_count`; cart edits do not consume usage.
- Verified capture: `reserved → redeemed`, decrement `reserved_count`, increment `used_count` once.
- Unpaid cancel/expiry: `reserved → released`/`expired`, decrement `reserved_count` once.
- Paid cancellation/return (future F-04/F-06): append the defined reversal transition; never rewrite the order's price snapshot. Whether a redeemed coupon is restored follows AMB-PRM-004.

## 5. Orders and immutable price snapshots (`ord_`)

### `ord_orders`

| Field group | Design |
|---|---|
| Identity/source | `id`, `public_id`, unique `order_number`, unique `cart_id`, `buyer_user_id`, `buyer_role_code`, nullable `created_by_id`, `idempotency_key`, `quote_hash` |
| State | `status`, `payment_status`, `fulfilment_status`, `lock_version`; values and projection rules are ADR-0012 |
| Money | `currency`, `items_subtotal_amount`, `promotion_discount_amount`, `coupon_discount_amount`, `loyalty_discount_amount` (0 until Loyalty), `shipping_total_amount`, `tax_total_amount` (0 until tax policy), `grand_total_amount`, `paid_amount`, `refunded_amount`, `wallet_applied_amount`, `deposit_amount`, `balance_due_amount` |
| Coupon/address | nullable `coupon_id`, nullable `coupon_code_snapshot`, `address_snapshot_json` (PII); the address is copied, never read live for reprints |
| Timing | `placed_at`, `expires_at`, nullable `paid_at`, `completed_at`, `cancelled_at`, `created_at`, `updated_at` |

Unique `(buyer_user_id, idempotency_key)` and `order_number`; indexes `(buyer_user_id, status, placed_at, id)` and `(status, expires_at)`.

`grand_total_amount = items_subtotal_amount - promotion_discount_amount - coupon_discount_amount - loyalty_discount_amount + shipping_total_amount + tax_total_amount`. Paid/refunded totals are projections from Payments and cannot become negative or exceed the applicable captured total.

**Wallet and balance columns are not optional bookkeeping.** `wallet_applied_amount` is the wallet leg of a composite payment (DEC-114), `deposit_amount` / `balance_due_amount` are the deposit shape reserved by `ADR-0012` F-07 and open obligation `OCO-03`. Without them the wallet leg exists only as a ledger posting with no order-side amount, so `paid_amount + wallet_applied_amount <= grand_total_amount` (a check the dictionary already asserts) cannot be enforced, and a partial refund cannot tell the gateway share from the wallet share. `wallet_applied_amount` is written once, in the checkout transaction; it never changes after placement, and a release is a ledger posting, not a column edit.

### `ord_sub_orders`

| Field group | Design |
|---|---|
| Identity/seller | `id`, `public_id`, unique `sub_order_number`, `order_id`, `seller_user_id`, `seller_role_code`, `seller_name_snapshot` |
| State | `status`, `lock_version`; no direct parent-status write |
| Money | `currency`, `goods_subtotal_amount`, `promotion_discount_amount`, `coupon_discount_amount`, `loyalty_discount_amount`, `shipping_amount`, `tax_amount`, `total_amount` |
| Shipping snapshot | `shipping_method_id`, `shipping_quote_json`, nullable `promised_ship_at`; the quote includes rate id/version, address classification, rule inputs and integer amounts |
| Timing | `confirmed_at`, `accept_deadline_at`, `preparing_at`, `ready_at`, `shipped_at`, `delivered_at`, `completed_at`, `cancelled_at`, `created_at`, `updated_at` |

`accept_deadline_at` is **snapshotted when the child is paid** (`paid_at + orders.seller_accept_sla_hours`) and is never recomputed. An admin may change the SLA for future children; an edit must not move the deadline of a child already waiting, because the deadline job would then cancel it retroactively (DEC-105, `ADR-0012` S-05). Index `(status, accept_deadline_at, id)` serves the deadline sweep, exactly as `(status, expires_at)` serves the unpaid sweep.

`UNIQUE(order_id, seller_user_id)` creates exactly one child per seller. `total_amount = goods_subtotal_amount - promotion_discount_amount - coupon_discount_amount - loyalty_discount_amount + shipping_amount + tax_amount`. Indexes serve `(seller_user_id, status, created_at, id)` and `(order_id, id)`.

### `ord_order_items`

| Field group | Design |
|---|---|
| Links | `id`, `order_id`, `sub_order_id`, `product_id`, nullable `variant_id`, `seller_user_id` |
| Catalog snapshot | `product_title_snapshot`, nullable `variant_title_snapshot`, `sku_snapshot`, `unit_label_snapshot`, nullable `attributes_snapshot_json`; all are copied at placement |
| Quantity/source | positive `quantity`, nullable `source_price_id`, `price_role_code`, `is_price_fallback`; source price id is audit metadata only, never a live-price lookup |
| Money snapshot | `currency`, `catalog_unit_amount`, `resolved_unit_amount`, `line_subtotal_amount`, `promotion_discount_amount`, `coupon_discount_amount`, `loyalty_discount_amount`, `line_total_amount`, `tax_amount` |
| Rule evidence | `price_snapshot_json`, `resolved_at`, `created_at`; no mutable price/title/SKU columns are updated later |

`line_subtotal_amount = resolved_unit_amount * quantity` for the initial whole-unit model. `line_total_amount = line_subtotal_amount - promotion_discount_amount - coupon_discount_amount - loyalty_discount_amount + tax_amount`. Coupon/order-level residuals are allocated to whole lines deterministically; the largest line receives the residual so all allocations sum exactly to the parent discount.

`price_snapshot_json` has this closed initial shape (readers tolerate later additive keys):

```json
{
  "resolved_at": "UTC ISO-8601 instant",
  "source": "pri_product_prices",
  "source_price_id": 123,
  "role_code": "store",
  "fallback": false,
  "catalog_unit_amount": 100000,
  "discount_basis_points": 500,
  "resolved_unit_amount": 95000,
  "quote_hash": "server-computed hash",
  "applied_rules": [
    {"sequence": 10, "type": "role_price", "rule_id": 123, "version": 1, "delta_amount": 0},
    {"sequence": 40, "type": "coupon", "rule_id": 45, "version": 1, "delta_amount": -5000}
  ]
}
```

All `*_amount` values in JSON are integers in Toman. `applied_rules` records the actual rule id/version and line allocation; rule ids are explanatory only. Changing/deleting `pri_product_prices`, promotions, coupon rules or catalog titles never triggers an order update. An invoice reads these snapshots, not Pricing/Catalog.

### `ord_order_status_history`

Fields are fixed by ADR-0012: `id`, `order_id`, nullable `sub_order_id`, nullable `from_status`, `to_status`, `actor_type`, nullable `actor_id`, nullable `reason_code`, nullable `reason_text`, `request_id`, unique `transition_key`, `from_lock_version`, `to_lock_version`, nullable `metadata_json`, `occurred_at`. Index `(order_id, occurred_at, id)` and `(sub_order_id, occurred_at, id)`. This table is append-only and stores no address, mobile, token or gateway payload.

## 6. Stock reservations (`stk_`)

### `stk_stock_reservations`

| Field group | Design |
|---|---|
| Links/quantity | `id`, `stock_item_id`, `order_id`, `sub_order_id`, `order_item_id`, positive `quantity` |
| Lifecycle | `status` (`held`, `committed`, `released`, `expired`), `expires_at`, `reserved_at`, nullable `committed_at`, nullable `released_at`, nullable `release_reason_code`, `updated_at` |
| Idempotency | unique `idempotency_key`; `UNIQUE(order_item_id, stock_item_id)` |

Indexes `(status, expires_at, id)` drive expiry; `(order_id, status)` drives capture/release. Counter semantics and locking are exactly ADR-0013: `stk_stock_items.reserved` equals the sum of this row's `held` reservations only.

### `stk_stock_movements` extension

Add nullable `reservation_id` and unsigned `reserved_after`; retain `delta` (on-hand change), `on_hand_after`, `reason_code`, `reference`, actor and timestamp. Add a unique index on non-null `reference`. Reservation/release rows may have `delta=0`; sale/return rows record the on-hand change. This makes both counters auditable without adding a second stock ledger.

## 7. Payments (`pay_`)

### `pay_gateways`

`id`, unique `code` (one configured merchant account), `driver_key`, `label_fa`, `mode`, `is_active`, encrypted `credentials_json`, `fee_basis_points`, `fee_fixed_amount`, `activated_by_id`, `activated_at`, `created_at`, `updated_at`. The single-active rule applies to initiation only; stored drivers remain available for verify/refund. Credentials are never serialised or logged.

### `pay_payments`

| Field group | Design |
|---|---|
| Identity/order | `id`, `public_id`, unique `reference`, `order_id`, `user_id`, `gateway_id`, unique `idempotency_key` |
| Expected money | `amount`, `currency`, `fee_basis_points_snapshot`, `fee_fixed_amount_snapshot` |
| Verified money | `verified_amount`, `captured_amount`, `refunded_amount`, `gateway_fee_amount`, nullable `paid_at` |
| Gateway binding | nullable `authority`, nullable `gateway_reference`, nullable `expires_at`, `driver_key_snapshot`, `mode_snapshot` |
| State | `status` (`initiated`, `pending`, `pending_unknown`, `captured`, `failed`, `cancelled`, `expired`, `mismatch`, `partially_refunded`, `refunded`), `application_status` (`unapplied`, `applied`, `late_capture`), nullable `failure_code`, `lock_version`, `created_at`, `updated_at` |

Unique `(gateway_id, authority)` and `(gateway_id, gateway_reference)` when non-null. Generated `applied_order_key = IF(application_status='applied', order_id, NULL)` is unique. Checks: expected amount > 0; `0 <= captured_amount <= verified_amount`; `0 <= refunded_amount <= captured_amount`; gateway fee >= 0. Index `(order_id, status, id)` and `(status, updated_at)` supports retry/reconciliation.

### `pay_payment_legs`

`id`, `payment_id`, `leg_no` (1-based), `method` (`wallet`, `gateway`), nullable `gateway_id`, `amount`, `currency`, `status` (`pending`, `authorized`, `captured`, `failed`, `released`, `refunded`), nullable `ledger_reference`, nullable `gateway_reference`, unique `idempotency_key`, `created_at`, `updated_at`.

Unique `(payment_id, leg_no)` and `(payment_id, method)`; `leg_no` is ordered by `method` (`wallet` first), which is the runtime consequence of DEC-114's "wallet first". The wallet leg's `ledger_reference` is the deterministic `wallet:{order_id}:apply` posting; its release is a separate posting (`wallet:{order_id}:release`) recorded with the leg moving to `released`. The gateway leg carries `gateway_reference` and is the only leg a `pay_refunds` row may reference.

This table already exists in the implemented Payments schema (`docs/architecture/domain-boundaries.md` §3.10 lists `pay_payment_legs` among the owned tables and calls it "unused in v1"). It belongs in this authority document because the second gateway leg is an **open contract obligation** (`OCO-01` in the decisions directory), not a rejected option: `OCO-01` will add it, so the schema must stay additive. The `(payment_id, method)` unique index is the v1 constraint that enforces "one active gateway per payment"; it is relaxed to `(payment_id, leg_no)` only in the commit that ships the second gateway leg together with its partial-success policy and reversal tests.

### `pay_payment_allocations`

`id`, `payment_id`, `order_id`, `sub_order_id`, `amount`, `created_at`; unique `(payment_id, sub_order_id)` and index `(sub_order_id, payment_id)`. On full payment, allocations sum exactly to `ord_orders.grand_total_amount`, and each sub-order allocation equals its `total_amount`. Deposit/split-payment phases may allocate less, but can never exceed the applicable totals.

### `pay_callbacks`

`id`, `gateway_id`, nullable `payment_id`, nullable `provider_event_id`, `payload_hash`, `signature_valid`, `request_id`, redacted `payload_json`, nullable redacted `verification_payload_json`, `processing_result` (`received`, `applied`, `duplicate`, `quarantined`, `retryable`, `rejected`), `received_at`, nullable `processed_at`.

Unique `(gateway_id, provider_event_id)` when the provider supplies an id; index `(payment_id, payload_hash)` and `(processing_result, received_at)`. Payloads are evidence only and never a source of amount/order truth.

### `pay_refunds`

`id`, `public_id`, `payment_id`, nullable `payment_leg_id`, `order_id`, nullable `sub_order_id`, `amount`, `currency`, `reason_code`, `destination` (`gateway`, `iban`, `wallet`), nullable `bank_account_id`, `status` (`requested`, `processing`, `completed`, `pending_manual`, `failed`, `cancelled`), unique `idempotency_key`, nullable `gateway_refund_reference`, nullable `requested_by_id`, nullable `approved_by_id`, nullable `processed_at`, nullable `failure_code`, `created_at`, `updated_at`.

While the payment row is locked, the sum of `requested`/`processing`/`completed` refunds must not exceed `captured_amount`. Late/mismatched capture refunds use the server-verified amount and deterministic references.

Three constraints this table needs and did not state:

1. **`payment_leg_id` points at the gateway leg only.** A refund row is gateway money; the wallet leg is reversed by ledger posting (`ADR-0013` §6), never by a refund row. Without the column, a composite payment's refund cannot say which leg it reverses, and the amount check above degrades into "some refund against some payment".
2. **One cancellation refund per sub-order.** `idempotency_key` is caller-derived, so two commands that cancel the same child with different keys (an admin retry beside the deadline job, `F-04`/`F-08`) create two refunds for one child. Add `UNIQUE(sub_order_id, reason_code)` for cancellation/return reasons, derived from the child id rather than from the request, and make the refund command replay-safe on it.
3. **`destination='iban'` is bank data.** `bank_account_id` references `fin_bank_accounts`; the IBAN itself is stored encrypted with a masked display and a hashed blind index, visible only to the owner and an authorised Finance actor with an audit row (`DEC-008`). A refund to SHEBA also requires `approved_by_id` — money leaves the platform to an account a user typed in. ADR-0014 §2.3 already demands that callbacks never persist a full IBAN; this is the matching rule for the destination that legitimately needs one.

### `pay_reconciliation_items`

`id`, `gateway_id`, nullable `payment_id`, nullable `gateway_reference`, `exception_type` (`unknown_gateway_payment`, `amount_mismatch`, `order_mismatch`, `duplicate_reference`, `missing_here`, `missing_at_gateway`, `status_mismatch`, `fee_mismatch`), nullable `expected_amount`, nullable `actual_amount`, `currency`, `status` (`open`, `investigating`, `resolved`), redacted `evidence_json`, nullable `resolution_note`, nullable `resolved_by_id`, `created_at`, nullable `resolved_at`.

Unique `(gateway_id, gateway_reference, exception_type)` for a non-null reference. Resolution requires a note/actor and follows manual-money approval policy. Unknown payments never create orders by amount/time similarity.

## 8. Shipping (`shp_`)

### `shp_carriers`

`id`, unique `code`, `name_fa`, `type` (`courier`, `post`, `freight`), `is_active`, `sort_order`, `created_at`, `updated_at`.

### `shp_shipping_methods`

`id`, `carrier_id`, unique `(carrier_id, code)`, `name_fa`, `is_active`, `estimated_min_days`, `estimated_max_days`, `created_at`, `updated_at`. Product restrictions are rule data evaluated at quote time; disabling affects new quotes, not historical shipments.

### `shp_shipping_rates`

`id`, `shipping_method_id`, nullable `seller_user_id` (NULL = platform default), nullable `province_id`, nullable `city_id` (both NULL = nationwide), `rate_type` (`flat`, `weight`, `value`), `minimum_weight_grams`, nullable `maximum_weight_grams`, `minimum_goods_amount`, `base_amount`, `per_kilogram_amount`, nullable `free_above_amount`, `valid_from`, nullable `valid_to`, `priority`, `is_active`, `created_at`, `updated_at`.

Initial implementation uses flat/value rules only until the client supplies product weight data; weight rules must fail closed rather than treating missing weight as zero. City-specific rules precede province then nationwide; seller-specific rules precede platform defaults. Free shipping is stored as a zero buyer charge with the winning rule snapshot, not as a negative line discount.

### `shp_shipments`

| Field group | Design |
|---|---|
| Identity/choice | `id`, `public_id`, unique `sub_order_id` for one initial shipment, `carrier_id`, `shipping_method_id`, `carrier_name_snapshot`, `method_name_snapshot` |
| Destination | `address_snapshot_json` (PII), recipient fields as required by the shipping form; snapshots are never read live |
| Money | `currency`, `buyer_amount`, `cost_amount` (actual supplier/carrier cost, 0 until recorded), nullable `rate_id`, `quote_snapshot_json` |
| Fulfilment | `status` (`pending`, `label_issued`, `dispatched`, `in_transit`, `delivered`, `failed`, `cancelled`), nullable `waybill_number`, nullable `promised_ship_at`, `shipped_at`, `delivered_at`, `lock_version`, `created_at`, `updated_at` |

`UNIQUE(carrier_id, waybill_number)` when a waybill exists. S-08 requires a non-empty waybill and a shipment belonging to the same sub-order. Changing a rate/carrier/method later never changes this shipment or `ord_sub_orders.shipping_amount`.

### `shp_shipment_events`

`id`, `shipment_id`, `status`, `source` (`supplier`, `admin`, `carrier`, `system`), nullable `actor_id`, unique `event_key`, nullable redacted `payload_json`, `occurred_at`, `created_at`. Append-only; index `(shipment_id, occurred_at, id)`. Delivery through this evidence triggers S-09 only after source authorisation — and "authorisation" is an allowlist, not a judgement call: `carrier` events must pass the carrier's configured signature/allowlist check, `buyer`/`admin` confirmations carry the actor id, and a `supplier`-sourced `delivered` event **never** triggers S-09 on its own (it may only suggest delivery for the buyer to confirm). A seller who can declare delivery starts the completion clock and releases their own settlement, which is the whole point of the contract's complaint hold.

## 9. Cross-table invariants and verification

1. `SUM(ord_sub_orders.total_amount) = ord_orders.grand_total_amount` for every parent.
2. For each sub-order, `SUM(ord_order_items.line_total_amount) + shipping_amount = total_amount` (with tax included in the item formula above); parent discount/tax/shipping columns equal the sum of their children.
3. `SUM(ord_order_items.coupon_discount_amount)` per parent equals both `ord_orders.coupon_discount_amount` and the coupon redemption's `discount_amount`.
4. A paid parent has every reservation `committed`; an expired/unpaid-cancelled parent has no `held` reservation. `stk_stock_items.reserved` always equals held quantities.
5. Full-payment allocations equal the parent and sub-order totals; refunds never exceed captured amounts; only one payment may have `application_status='applied'` per parent.
6. Parent status/payment/fulfilment projections match ADR-0012, and every change has exactly one matching history row.
7. Re-running checkout, capture, expiry, cancellation or shipment with the same transition/idempotency key changes none of these totals and creates no duplicate row.
8. After an arbitrary catalog price/title/rule/rate edit, a read of an existing order item, sub-order and parent returns byte-identical commercial snapshots and totals.
9. `paid_amount + wallet_applied_amount <= grand_total_amount`, and a wallet-funded order has exactly one `wallet:{order_id}:apply` posting plus at most one `wallet:{order_id}:release` posting (release only in a terminal unpaid state); no `pay_refunds` row references a wallet leg.
10. `ord_sub_orders.accept_deadline_at` is not null for every child that reached `awaiting_confirmation` and never changes after it is set.
11. At most one non-cancelled refund row exists per `(sub_order_id, reason_code)`; a replayed cancellation returns the original refund instead of creating a second instruction.

These become MySQL feature/schema tests, not merely review statements. The task list assigns each invariant to a money-critical implementation item.

## Adversarial review — 2026-12-11

The model was attacked on the four tables where a race becomes money. Findings fixed here:

| ID | Severity | Attack scenario | Resolution |
|---|---|---|---|
| `RV-05` | Medium | Admin shortens the acceptance SLA; every waiting child inherits the new, shorter deadline and the deadline sweep cancels them all. Worse, there was no column for the deadline at all, so the sweep had to recompute it from a mutable config on every run. | `ord_sub_orders.accept_deadline_at` snapshotted at payment with its own sweep index; invariant 10. |
| `RV-11` | High | A wallet-funded checkout has nowhere to record the wallet amount: `ord_orders` had no `wallet_applied_amount`, and the authority model had no `pay_payment_legs` even though the schema has the table. The wallet leg therefore existed only as a ledger posting, and `paid_amount + wallet_applied_amount <= grand_total_amount` was unenforceable. | Wallet/balance columns on `ord_orders`; `pay_payment_legs` specified with the wallet/gateway split, leg ordering, and the `(payment_id, method)` index that keeps `OCO-01` additive. |
| `RV-12` | Medium | Seller deadline job and an admin both cancel the same child; two refund instructions are created for one sub-order because the idempotency key is caller-derived. | `UNIQUE(sub_order_id, reason_code)` for cancellation/return refunds, derived from the child id; invariant 11. |
| `RV-13` | Medium | A refund to registered SHEBA needs the buyer's IBAN, which no table in this model owns; the natural shortcut is to store it on the refund row in plaintext, where Finance and any admin export can read it. | `bank_account_id → fin_bank_accounts`, encrypted at rest, masked display, blind-index search, audited access, `approved_by_id` required for IBAN destination. |
| `RV-07` | Medium | A `supplier`-sourced "delivered" event in `shp_shipment_events` starts the completion clock and releases settlement. | Source allowlist spelled out on the table; only carrier-verified or buyer/admin confirmation reaches S-09. |
