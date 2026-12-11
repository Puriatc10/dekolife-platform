# Commerce Domain Events and Reward Hook Points

| | |
|---|---|
| **Purpose** | Name the business facts emitted by cart/checkout/orders/payments/shipping and define safe, idempotent hook points for the later Loyalty and Compensation phases. |
| **Audience** | Backend engineers, Loyalty/Compensation owners, QA, notification and reporting consumers. |
| **Status** | Accepted event contract for implementation planning; future events are marked and are not enabled by this step. |

**Source:** `docs/canonical-context.md` §3/§5; ADR-0004, ADR-0006, ADR-0012…0014; contract page 6–7 / appendix 4 clauses 1–10 and 14–16, page 8 / appendix 5 clauses 15 and 23, page 10 / appendix 11 clauses 12–15, page 11 / appendix 12 clauses 4 and 8–10, appendix 13 clauses 1–7.

## 1. Envelope and delivery rules

Every domain event has:

| Field | Rule |
|---|---|
| `event_id` | UUID generated once for this emitted fact. |
| `event_name` / `schema_version` | Name below plus integer version, initially 1. Breaking payload changes require a new version and consumer migration. |
| `event_key` | Deterministic idempotency key such as `order:{id}:paid` or `suborder:{id}:shipped`. Unique with `event_name` and `schema_version`. |
| Aggregate refs | `order_id`, nullable `sub_order_id`, nullable `payment_id`; no polymorphic seller payload. |
| Occurrence/trace | `occurred_at` UTC, `actor_type`, nullable `actor_id`, `request_id`, `correlation_id`, `source_transition_key`. |
| `payload` | Versioned business data listed below. All `*_amount` values are integer Toman; quantities are integers; no address, mobile, full name, bank data, gateway authority, access token or unredacted provider body. |

Producers insert the event into `shr_outbox_messages` in the **same transaction** as the state/counter/history change. Relay happens after commit and delivery is at least once. Consumers lock their own target, re-read current aggregate state, and record a deterministic consumption reference before applying effects. A duplicate event is a no-op; it is not an error and must not produce a duplicate notification, ledger posting, point entry or commission entry.

One event has no order-state change to share a transaction with: `PaymentCaptureVerified` proves money that may never be applied to an order. Its outbox row is written in the transaction that finalises the `pay_callbacks` receipt (`ADR-0014` §2.5), which is the state change it belongs to. A consumer must not treat that event as "the order is paid" — `OrderPaid` is that fact.

Outbox order is a hint, not a distributed ordering guarantee. Consumers use `occurred_at`, `lock_version` and state guards rather than applying stale events blindly. Loyalty replay reads immutable order/invoice snapshots and versioned rule sets, not current catalog prices.

## 2. Initial event catalogue

| Event | Emitted when | Minimum payload | Intended consumers / Loyalty meaning |
|---|---|---|---|
| `CartConverted` | Checkout commits the parent and marks the cart converted | `cart_id`, `order_id`, `buyer_user_id`, `converted_at`, `quote_hash` | Cart read models, analytics. No points. |
| `OrderPlaced` | O-01 and every stock/coupon hold commit | `order_id`, `buyer_user_id`, `buyer_role_code`, `grand_total_amount`, `wallet_applied_amount` (0 when no wallet leg), `gateway_amount_due`, `expires_at`, `sub_orders[{sub_order_id,seller_user_id,total_amount}]` | Payments initiation, Notifications, Reporting. Loyalty may reserve an explicitly selected existing reward, but **accrues nothing**. |
| `PaymentCaptureVerified` | Server verify proves money, even if not yet applicable. The outbox row is written in the transaction that finalises the `pay_callbacks` receipt | `payment_id`, `order_id`, `gateway_id`, `gateway_reference`, `verified_amount`, `paid_at` | Payments/Finance reconciliation. Never a direct Loyalty trigger. Not a promise that an order was paid: `verified_amount` is the gateway leg only. |
| `OrderPaid` | Exact full capture is applied, stock committed, coupon redeemed, O-02/S-02 committed | `order_id`, `payment_id`, `paid_amount`, `paid_at`, `sub_orders[{sub_order_id,seller_user_id,total_amount}]` | Invoices, Finance, Notifications, Reporting. Starts the paid-invoice path; no listener may award twice with `InvoiceIssued`. |
| `InvoiceIssued` | Invoices immutably issues a sale invoice from order snapshots | `invoice_id`, `order_id`, `sub_order_id`, `payment_id`, `issued_at`, `total_amount`, `lines[{order_item_id,product_id,variant_id,seller_user_id,quantity,line_total_amount,applied_rules}]` | **Primary proposed point-accrual hook** under AMB-LOY-009/DEC-006 (paid invoice), Compensation, Notifications. Consumer reference `loy:invoice:{invoice_id}:accrue`. |
| `OrderExpired` | O-04 releases all unpaid holds | `order_id`, `expired_at`, `released_reservation_ids`, `released_coupon_redemption_id`, `released_wallet_amount`, `wallet_release_reference` | Payments void, Inventory reconciliation, Notifications, Loyalty releases any reserved reward. No point reversal because nothing was earned. The wallet fields are `0`/`null` when no wallet leg exists. |
| `SubOrderConfirmed` | S-05 seller accepts | `order_id`, `sub_order_id`, `seller_user_id`, `confirmed_at`, `promised_ship_at` | Shipping/Notifications. No points. |
| `SubOrderPreparationStarted` | S-06 | `order_id`, `sub_order_id`, `preparing_at` | Notifications/Reporting. No points. |
| `SubOrderReadyToShip` | S-07 | `order_id`, `sub_order_id`, `ready_at` | Shipping/Notifications. No points. |
| `SubOrderShipped` | S-08 and shipment evidence commit | `order_id`, `sub_order_id`, `shipment_id`, `shipped_at`, `carrier_id`, `waybill_number`, `promised_ship_at` | Notifications, public tracking, delay evaluator. No points; shipment alone is not paid-invoice evidence. |
| `SubOrderDelivered` | S-09 accepted delivery evidence commits | `order_id`, `sub_order_id`, `shipment_id`, `delivered_at`, `evidence_source` | Review-window starter, completion scheduler, delay assessment. If the client changes accrual to delivery, this is the alternative hook. |
| `SubOrderCompleted` | S-10 | `order_id`, `sub_order_id`, `completed_at` | Settlement eligibility, Loyalty vesting/spendability, Reporting. Consumer reference `loy:suborder:{id}:vest`. |
| `OrderCompleted` | Parent projection reaches `completed` | `order_id`, `completed_at`, `completed_sub_order_ids` | Buyer notification, reward/tier evaluation, activity snapshots. Must not duplicate per-sub-order vesting. |
| `SubOrderCancelled` | One child is cancelled by an enabled path | `order_id`, `sub_order_id`, `cancelled_at`, `actor_type`, `reason_code`, `cancelled_allocation_amount`, nullable `refund_id`, `refund_status` (`requested`, `processing`, `completed`, `not_required`) | Parent projection, Inventory, Payments, Notifications. Loyalty reverses only this sub-order's applicable accrual/redemption with a scoped reference. `refund_status` lets a consumer distinguish "cancelled and refunded" from "cancelled, refund pending" without querying Payments; without it a listener has to guess whether the money has moved. |
| `OrderCancelled` | Parent reaches `cancelled` | `order_id`, `cancelled_at`, `actor_type`, `reason_code`, `cancelled_sub_order_ids`, `released_wallet_amount`, `wallet_release_reference` | Payments/refund coordination, Notifications, Loyalty. If paid, reversal waits for the defined refund/return policy and never uses a parent-wide duplicate of child reversals. The wallet-leg release is stated here because a composite payment's wallet debit is a parent-level fact that no child event can carry. |
| `PaymentMismatchDetected` | Verified amount/order/currency/merchant differs | `payment_id`, `order_id`, `expected_amount`, `verified_amount`, `exception_id` | Finance alert/refund. **Hard no-points boundary.** |
| `PaymentLateCaptured` | Money verifies after expiry or another applied payment exists | `payment_id`, `order_id`, `verified_amount`, `gateway_reference`, `exception_id` | Finance refund/support. **Hard no-points boundary.** |
| `RefundRequested` | A late/mismatched capture or enabled cancellation creates an instruction | `refund_id`, `payment_id`, `order_id`, nullable `sub_order_id`, `amount`, `reason_code` | Finance/Notifications. Does not itself reverse points. |
| `RefundCompleted` | Provider/bank/wallet confirms the refund | `refund_id`, `payment_id`, `order_id`, nullable `sub_order_id`, `amount`, `processed_at` | Finance, Notifications, Loyalty clawback only if not already applied by cancellation/return; deterministic references prevent double reversal. |
| `RefundFailed` | Refund cannot proceed automatically | `refund_id`, `payment_id`, `amount`, `failure_code` | Finance queue/alert. No Loyalty effect. |
| `CouponRedeemed` | Paid capture converts a reserved coupon | `coupon_id`, `redemption_id`, `order_id`, `user_id`, `discount_amount`, `redeemed_at` | Promotions limits/reporting, Loyalty rule audit. It is not a separate point trigger. |
| `CouponReleased` | Unpaid cancellation/expiry releases a hold | `coupon_id`, `redemption_id`, `order_id`, `released_at`, `reason_code` | Promotions limits. No points. |

## 3. Future events reserved for later slices

These names and payload seams are reserved only. Producers/listeners/routes for them are not part of the initial implementation allowlist.

| Future event | Source / payload seam | Reward or finance hook |
|---|---|---|
| `ComplaintHoldOpened` / `ComplaintHoldReleased` | F-01; `order_id`, `sub_order_id`, `hold_id`, `reason_code`, `opened_at`/`released_at` | Blocks/releases settlement eligibility. No direct points change. |
| `SubOrderStopRequested` / `SubOrderStopResolved` | F-02; request id, prior state, window deadline, resolution | Starts paid-cancellation workflow only after supplier decision. No accrual. |
| `SubOrderIncompleteReported` / `SubOrderIncompleteResolved` | F-03; report id, required missing-field codes, response deadline | Compensation may assess misuse only through a separate reviewed decision; no automatic negative points from repeated event delivery. |
| `ShipmentDelayed` | F-05; `shipment_id`, `sub_order_id`, `promised_ship_at`, assessed timestamp, `delay_days`, `rule_version`, `penalty_amount` | Idempotent buyer-wallet penalty command `delay:{shipment_id}` and seller-payable adjustment; not a generic Loyalty point award. |
| `ReturnApproved` / `ReturnReceived` | F-06; return id, sub-order/item ids, quantities, inspection/restock decision | Starts scoped point/commission reversal and restock; refund completion remains a separate fact. |
| `OrderDepositPaid` / `OrderBalanceSettled` | F-07; payment id, paid amount, outstanding amount, method, evidence | Deposit accrual is blocked on AMB-ORD-010. Shipment/settlement listeners must check outstanding balance. |
| `SupplierPayableReleased` | Settlement eligibility after completion/hold/balance guards | Finance settlement; can trigger marketer/merchant statements, not customer purchase points twice. |

## 4. Loyalty/reward consumption contract

The later Loyalty phase must implement these rules explicitly:

1. **Accrue once.** Proposed default remains the existing DEC-006 reading: accrue from the paid, immutable invoice (`InvoiceIssued`) with reference `loy:invoice:{invoice_id}:accrue`. `OrderPaid` may trigger invoice issuance but must not also create the same points.
2. **Use snapshots.** Point inputs are line product/category/supplier ids, integer settled line amounts and the rule set effective at `issued_at`. Never reprice from current Catalog/Pricing rows.
3. **Vest separately.** If spendability waits for completion, `SubOrderCompleted` performs the vest with a different reference. `OrderCompleted` evaluates tiers/rewards but does not duplicate line accrual or per-child vesting.
4. **Reverse by cause and scope.** Cancellation, return and refund listeners calculate from the original accrual ids and exact sub-order/item shares. A replay of `OrderCancelled`, `SubOrderCancelled`, `ReturnReceived` and `RefundCompleted` cannot claw back twice.
5. **Reserve existing rewards safely.** `OrderPlaced` may reserve a selected bon/reward alongside the coupon hold; `OrderExpired`/unpaid cancellation releases it; paid redemption is once-only. Coupon and reward usage are not conflated.
6. **No reward on money anomalies.** `PaymentCaptureVerified`, `PaymentMismatchDetected`, `PaymentLateCaptured`, browser returns and statement imports never award points.
7. **Delay money is not points.** `ShipmentDelayed` credits the buyer wallet through Finance using integer Toman and a unique reference; it must not mint loyalty points or obscure the seller-payable reversal.
8. **Replayable.** A replay command can consume the same immutable invoice/event set and produce identical entries; event redelivery and manual replay share the same uniqueness keys.

## 5. Required event tests

- State rollback leaves no outbox row; commit produces exactly one row with the expected key and schema version.
- Two deliveries of every event produce one consumer effect, one notification and at most one ledger/point/commission reference.
- `OrderPaid` + `InvoiceIssued` cannot double-accrue; paid multi-supplier orders accrue the exact sum of their invoice lines.
- Late/mismatched/unknown payment events create zero Loyalty and seller-payable effects.
- Partial child cancellation/return reverses only that child's amount; sibling accrual remains unchanged.
- Out-of-order completion/refund events are guarded by current state and do not produce a second reversal.
- Payload schema tests reject floats for `*_amount`, missing ids/timestamps and PII/secret keys.
- A composite payment publishes `wallet_applied_amount > 0` on `OrderPlaced`; the expiry or full cancellation carries `wallet_release_reference` exactly once, and `PaymentLateCaptured` carries no wallet release (the ledger, not the refund, returns that money).
- `SubOrderCancelled.refund_status` matches the refund instruction at emission time and a replayed cancellation re-uses the same `refund_id`.
- `PaymentCaptureVerified` and its receipt commit or roll back together; a crash before receipt finalisation leaves something reconciliation can retry, not a lost money fact.
- Replay from stored events/snapshots equals the original Loyalty result under the same rule-set version.

## 6. Adversarial review — 2026-12-11

| ID | Severity | Finding | Resolution |
|---|---|---|---|
| `RV-14` | Medium | The catalogue had no way to say what happened to the wallet leg of a composite payment. A Loyalty or Finance consumer reading `OrderPlaced`/`OrderExpired` could not tell whether the buyer's wallet was debited and released, and a notification listener had no field to show "your wallet share was returned". | `wallet_applied_amount` + `gateway_amount_due` on `OrderPlaced`; `released_wallet_amount` + `wallet_release_reference` on `OrderExpired`/`OrderCancelled`; `verified_amount` labelled as the gateway leg only. No new event family — the wallet ledger posting stays a Finance fact. |
| `RV-15` | Low | `PaymentCaptureVerified` was defined as "emitted even if not applicable" while §1 requires the outbox row to share the state change's transaction; the event had no transactional home. | §1 paragraph + the catalogue row name the receipt-finalisation transaction. |
| `RV-16` | Low | `SubOrderCancelled` carried no refund reference, so a consumer could not distinguish a refunded cancellation from a pending one without calling Payments, and had no key to dedupe its own reversal. | `refund_id` + `refund_status` in the payload, with a required test. |
