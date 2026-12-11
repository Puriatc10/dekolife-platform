# ADR-0012: Enforce independent parent and sub-order state machines

- **Status:** Accepted (agent decision, pending owner review)
- **Date:** 2026-12-08
- **Deciders:** Architecture owner; commerce backend owner; QA owner
- **Related:** REQ-ORD-002, REQ-ORD-004, REQ-ORD-007…011, REQ-ORD-015, REQ-ORD-018…020; AMB-ORD-001…005, AMB-ORD-008, AMB-ORD-010, AMB-ORD-011; ADR-0005, ADR-0013, ADR-0014

## Context

One checkout creates one commercial order and one independently fulfilled sub-order per seller (ADR-0005). Payment is basket-level, while preparation, shipment, delivery, complaints and settlement are seller-level. A single status column on the parent cannot represent those facts without either allowing one seller to change another seller's work or hiding partial progress.

The requirement register gives only a lifecycle sketch (`pending payment → paid → preparing → shipped → delivered`, with cancelled/returned branches). Contract appendix 4 clauses 15–16, appendix 5 clause 15 and appendix 11 clauses 12–15 additionally require complaint/stop controls, incomplete-order handling, cancellation with refund and late-delivery compensation, but do not define their states or actors. Those behaviours belong to later implementation slices; naming them here must not make them available in the initial state-machine allowlist.

The earlier `docs/data/order-state-machine.md` is a useful inventory of those later requirements, but mixes initial and future behaviour and conflicts with the reservation/commit boundaries fixed in ADR-0013. This ADR is therefore the normative lifecycle for the cart/order implementation. ADR-0005 remains authoritative for the parent/sub-order structure, not for its earlier lifecycle sketch.

## Decision

### 1. Separate payment, parent projection and seller fulfilment

`ord_sub_orders.status` is the seller-facing source of truth. `ord_orders.status` is a deterministic projection of its children; no controller, supplier or admin writes it directly. `ord_orders.payment_status` is a separate projection of verified payment/refund facts. A refunded payment does not imply that goods were returned, and a cancelled sub-order does not imply that its refund has completed.

The initial implementation uses these values only:

| Aggregate | Field | Initial values |
|---|---|---|
| Parent | `status` | `awaiting_payment`, `paid`, `processing`, `partially_cancelled`, `partially_shipped`, `shipped`, `partially_delivered`, `delivered`, `completed`, `cancelled`, `expired` |
| Parent | `payment_status` | `unpaid`, `paid`; `refund_pending`, `partially_refunded`, `refunded` are reserved for the paid-cancellation slice; `partially_paid` is reserved for deposits |
| Parent | `fulfilment_status` | `unfulfilled`, `partial`, `fulfilled` |
| Sub-order | `status` | `awaiting_payment`, `awaiting_confirmation`, `confirmed`, `preparing`, `ready_to_ship`, `shipped`, `delivered`, `completed`, `cancelled`, `expired` |

`awaiting_confirmation` means that full payment has been applied and the seller may accept. It avoids overloading `paid`, which is a payment fact, as a seller workflow state.

### 2. Initial parent transitions

| ID | From → to | Actor | Guard and atomic effects |
|---|---|---|---|
| O-01 | — → `awaiting_payment` | buyer | Checkout is idempotent; all prices/shipping/coupon rules resolve server-side; all stock and coupon reservations succeed. Create parent, children, items, history and outbox in one transaction. |
| O-02 | `awaiting_payment` → `paid` | system | A verified payment for the exact parent total is unapplied, the order and every reservation are still live, and capture is applied once. Commit stock, redeem the coupon, move every child to `awaiting_confirmation`, append payment allocation/history/outbox. |
| O-03 | `awaiting_payment` → `cancelled` | buyer, admin | No capture exists or is being applied. Release every held reservation and coupon reservation. Buyer must own the order; admin supplies a reason. |
| O-04 | `awaiting_payment` → `expired` | system | `expires_at <= now`, no capture has been applied, and the expiry command locks the same rows as capture. Release stock/coupon holds and void pending payment intents. |
| O-05 | `paid` or another projected non-terminal value → the value selected by §3 | system | A child transition committed. Recompute the parent under the parent lock and append a projection history row linked to the source child transition. |

There is no buyer, supplier or admin command that directly selects `processing`, `shipped`, `delivered`, `completed` or a `partially_*` parent state. Admin intervention operates on a specific child through an allowed command and is audited; it is never an unrestricted parent-status edit.

### 3. Deterministic parent projection

After every child change, lock the parent and all children ordered by `id`, then apply the first matching rule:

1. All children are `awaiting_payment` → `awaiting_payment`.
2. All children are `expired` → `expired`.
3. Every child is `cancelled` or `expired`, with at least one `cancelled` → `cancelled`.
4. Every child is terminal, with at least one `completed` → `completed`.
5. At least one child is `cancelled` and at least one is non-terminal → `partially_cancelled`.
6. At least one child is `delivered`/`completed` and another non-terminal child has not reached `delivered` → `partially_delivered`.
7. Every non-cancelled child is `delivered`/`completed`, with at least one `delivered` → `delivered`.
8. At least one child is `shipped` and another non-terminal child has not reached `shipped` → `partially_shipped`.
9. Every non-cancelled child is `shipped` → `shipped`.
10. Any child is `confirmed`, `preparing` or `ready_to_ship` → `processing`.
11. Every non-cancelled child is `awaiting_confirmation` → `paid`.
12. **Nothing matched** → do not guess: keep the previous parent value, increment the projection's drift counter and raise `order_projection_uncovered` with the child statuses. The rule set must be total; a combination that reaches rule 12 is a design defect, not a fallback to `processing`.

Rule 12 exists because the list is *almost* total: `{expired, awaiting_payment}` — one child expired while a sibling never paid — matches no rule 1–11 (rule 2 needs all expired, rule 11 rejects the expired child, and no cancellation occurred). That combination should be unreachable while O-04/S-04 expire children only as a parent-wide command, but "should be unreachable" is exactly what the drift check is for, and a silent stale parent would show the buyer a status that contradicts their own child's page.


`fulfilment_status` is `unfulfilled` before any child ships, `partial` once at least one but not all non-cancelled children have shipped/been delivered/completed, and `fulfilled` when every non-cancelled child is delivered or completed. A nightly read-only consistency check reports projection drift; it does not silently rewrite history.

### 4. Initial sub-order transitions

| ID | From → to | Actor | Guards and required evidence |
|---|---|---|---|
| S-01 | — → `awaiting_payment` | system from buyer checkout | Created with the parent; seller is the `cat_products.supplier_id` owner copied at placement. |
| S-02 | `awaiting_payment` → `awaiting_confirmation` | system | Same transaction as O-02; full capture applied and stock committed. |
| S-03 | `awaiting_payment` → `cancelled` | buyer, admin | Parent has no applied capture; all siblings are released independently but the parent cancellation command releases all of them together. |
| S-04 | `awaiting_payment` → `expired` | system | Same transaction as O-04. |
| S-05 | `awaiting_confirmation` → `confirmed` | supplier | Actor owns this sub-order; parent payment is `paid`; no hold exists. Record `confirmed_at`, the promised preparation deadline, and the **snapshotted** acceptance deadline `accept_deadline_at = confirmed_at + config` (or `paid_at + config` while unconfirmed) so an admin edit cannot move the deadline of a sub-order already waiting. |
| S-06 | `confirmed` → `preparing` | supplier | Actor owns this sub-order; record `preparing_at`. |
| S-07 | `confirmed`/`preparing` → `ready_to_ship` | supplier | Actor owns this sub-order; no stop/complaint hold exists. |
| S-08 | `ready_to_ship` → `shipped` | supplier, admin | Shipment belongs to this sub-order; carrier, method and unique waybill are present; `shipped_at` is stored. Admin needs a reason. |
| S-09 | `shipped` → `delivered` | buyer, admin, system | Buyer owns the parent, admin gives a reason, or system consumes **trusted** delivery evidence. Trusted means exactly: a `carrier`-sourced event verified by the carrier's configured signature/allowlist, or a buyer/admin confirmation. A `supplier`-sourced waybill or event is never sufficient by itself — it opens the completion clock on the seller's own word. Store `delivered_at`; never infer delivery from shipment alone. |
| S-10 | `delivered` → `completed` | buyer, admin, system | No open return/complaint/hold; system waits for the configured completion window, buyer may confirm explicitly, admin gives a reason. Store `completed_at`. |

Supplier means the authenticated user whose id equals the sub-order's snapshotted `seller_user_id`, with the supplier/store capability required by policy. `system` includes scheduler and verified application-service commands. A gateway callback is never an actor authorised to perform S-05…S-10: Payments emits a fact and the Orders service performs O-02/S-02 as `system`.

Initial forbidden transitions include `awaiting_confirmation → shipped`, `confirmed → shipped` without `ready_to_ship`, `shipped → cancelled`, any direct transition to `delivered` without `shipped`, and any transition out of `cancelled`, `expired` or `completed`. Every forbidden pair returns `409 order_transition_not_allowed`; a stale `lock_version` returns `409 state_conflict`; a foreign seller receives `403` (or `404` where the existing supplier-scope convention hides existence).

### 5. Future transitions are reserved, not enabled

The following rows are design extension points only. They must not be added to the initial transition map, routes, policies, jobs or UI. Their requirement IDs remain traceable and their tests are scheduled in the implementation task list rather than implemented by this design step.

| Future ID | From → to / effect | Actor | Contract hook and reserved behaviour |
|---|---|---|---|
| F-01 | `shipped`/`delivered` → same status with complaint hold | buyer | REQ-ORD-010; appendix 4 clause 15 and appendix 5 clause 32. Open a scoped hold inside the configured window — measured from **`shipped_at`** (7 days, configurable), never from delivery or from payment; block completion and seller payout, not sibling sub-orders. Admin resolution releases the hold or starts F-06 (delivered) or F-08 (shipped). |
| F-02 | `awaiting_confirmation`/`confirmed`/`preparing`/`ready_to_ship` → `stop_requested` | buyer | REQ-ORD-011; appendix 4 clause 16. The stop window is **open from payment until the `shipped` event and has no payment-relative timer** (DEC-106); any config that would reintroduce one contradicts the contract. Supplier rejection restores the recorded prior state; supplier acceptance enters F-04. |
| F-03 | `awaiting_confirmation`/`confirmed`/`preparing` → `incomplete_reported` → prior state | supplier, then buyer | REQ-ORD-007; appendix 11 clauses 12–13. Reason/missing fields required; response deadline and prior state recorded; misuse scoring is a separate Compensation decision, never an automatic order-status side effect. |
| F-04 | Paid **pre-dispatch** states/`stop_requested` → `refund_pending` → `cancelled` | buyer, supplier, admin, **system** | REQ-ORD-008/009; appendix 5 clause 15 and appendix 11 clause 14. Create an exact refund instruction and restock once; shipment is forbidden. **Actor guards:** a buyer may only initiate from `awaiting_confirmation` (direct cancel, DEC-106) or from `stop_requested` with the supplier's recorded approval; buyer initiation from `confirmed`/`preparing`/`ready_to_ship` without an approved F-02 is `403 stop_approval_required`. `system` initiates only for the acceptance deadline and the incomplete-reply deadline, with a distinct `reason_code`. Payment/refund completion moves the child to `cancelled`; failure leaves `refund_pending` visible to Finance. |
| F-05 | `shipped`/`delivered` → same status with delay assessed | system, admin override | REQ-ORD-019 and appendix 11 clause 15. Compare actual evidence with the snapshotted promise; append one `ShipmentDelayed` fact and an idempotent penalty command. Delay is not a new fulfilment state. |
| F-06 | `delivered` → `return_in_progress` → `returned` → `refunded` | buyer, supplier, admin, system | REQ-RTN-001 and appendix 12 clause 14. Item quantities, inspection, restocking and refund are separate from the initial state map. |
| F-07 | Parent `unpaid` → `partially_paid` → `paid` | buyer, system | REQ-ORD-015; appendix 12 clause 13. Deposit eligibility, balance due date and cash/on-site confirmation are blocked on AMB-ORD-010; shipment cannot be released while a balance is outstanding. |
| F-08 | `shipped` → `stop_requested` → `refund_pending` → `cancelled` | buyer (complaint), supplier (confirmation), admin | **The gap F-04 and F-06 leave open.** Appendix 4 clause 15 lets the buyer complaint and stop preparation for one week after dispatch, and clause 16 ends that stop in cancellation with the money returned «با تأیید تولیدکننده یا عرضهکننده». Without this row a shipped sub-order has no legal path to `cancelled`: F-04 is pre-dispatch and F-06 requires delivery, so a valid post-dispatch complaint inside its window could freeze payout for ever or be resolved only by editing history. Guards: only inside the F-01 window, only with buyer complaint evidence or a supplier/admin decision, cancellation requires supplier confirmation, carrier recall is recorded when a waybill exists, restock happens only if the goods are back, and the refund is a normal `refund_pending` instruction. Shipment after `stop_requested` is forbidden. |

Adding a future state requires a migration for the enum CHECK, a new ADR or an explicit amendment to this one, exhaustive positive/negative transition tests, and a projector update in the same commit. Holds, payment status and delay facts should be used instead of a new state whenever the underlying fulfilment position has not changed.

### 6. Transition transaction and audit trail

Every command follows one sequence:

1. Authorise the actor and resolve ownership.
2. Start a database transaction and acquire locks in the **single documented ladder**: `pay_payments` row → `ord_orders` → `ord_sub_orders` ascending by `id` → `prm_coupons` → `stk_stock_items` ascending by `id` → `stk_stock_reservations` ascending by `id`. A transaction takes only the levels it touches, never out of order, and sorts rows within a level. The ladder is shared with ADR-0013 §2 and ADR-0014 §4; there is no second ordering.
   - **Any command that reads or writes a payment or refund total takes the payment lock first, before the parent.** This matters here and not only in Payments: `refund_pending` and every paid cancellation create a refund instruction whose sum is validated against `captured_amount`, so F-04/F-08 are payment-locking commands.
   - Taking the parent first and *then* calling a Payments service — the literal reading of "perform owned payment calls through their module services" in step 4 — inverts against capture (payment → parent) and is a deadlock, not a style question: a duplicate callback holds the payment row and waits for the parent while the cancellation holds the parent and waits for the payment row. MySQL kills one of them with `40001`, and a retried cancellation after a refund instruction was half-created is exactly the class of bug the ladder exists to prevent.
3. Re-read `status` and `lock_version`; verify actor, state, payment and hold guards. No network or filesystem call occurs inside the transaction.
4. Update the aggregate and increment `lock_version`; perform owned stock/coupon/payment application calls through their module services **without acquiring any lock that the ladder places above the rows already held**.
5. Insert exactly one `ord_order_status_history` row per changed aggregate and its outbox event(s), then recompute the parent and append its projection row. Commit before dispatching jobs.

`ord_order_status_history` is append-only and contains `order_id`, nullable `sub_order_id`, `from_status` (NULL on creation), `to_status`, `actor_type` (`buyer`, `supplier`, `admin`, `system`), nullable `actor_id`, `reason_code`, optional `reason_text`, `request_id`, `transition_key`, `from_lock_version`, `to_lock_version`, PII-free `metadata_json` and `occurred_at` (UTC). `transition_key` is unique for an idempotent business command, such as `payment:{payment_id}:apply` or `suborder:{id}:ship`; a replay returns the recorded result without a second history row. Projection rows use `actor_type=system`, `reason_code=suborder_projection` and metadata naming the source history row. Sensitive admin actions additionally use `adm_audit_logs`.

No status row is ever updated or deleted. A correction is a new legal transition with a reason, not an edit of the audit trail.

## Adversarial review — 2026-12-11

The state machine was attacked along its money edges: buyer-versus-seller actors, post-payment rights, the seller's deadline, and the projection's totality. Findings fixed in this ADR:

| ID | Severity | Attack scenario | Resolution |
|---|---|---|---|
| `RV-01` | **Critical** | Buyer complains on day 2 after dispatch inside the contractual week. The hold lands on a `shipped` child, the supplier disagrees, the admin upholds the complaint and the money must return — but `shipped → cancelled` is on the forbidden list, F-04 is pre-dispatch only and F-06 starts at `delivered`. The only representable outcomes are "hold for ever" or an edited history row, both of which fail appendix 4 clauses 15–16. | New F-08: `shipped → stop_requested → refund_pending → cancelled`, windowed by F-01, supplier confirmation required, recall and restock recorded. |
| `RV-02` | High | A buyer calls the paid-cancellation command on a `preparing` child the day after the seller accepted and started work. The actor column lists `buyer`, so nothing asks for the approval DEC-106 requires after acceptance. | F-04 actor guards: direct only from `awaiting_confirmation`; otherwise a recorded approved F-02, else `403 stop_approval_required`. |
| `RV-03` | High | Seller acceptance deadline fires on a paid order while a retried gateway callback is in flight. The cancellation holds the parent and calls Payments, which wants the payment row; the callback holds the payment row and wants the parent. | One ladder (§6) with `pay_payments` first; refund-creating transitions are payment-locking commands. |
| `RV-05` | Medium | Admin shortens the acceptance SLA from 48 h to 24 h while 300 sub-orders are waiting; every one of them becomes instantly overdue and is cancelled with refunds. | `accept_deadline_at` snapshotted per child (S-05); `system` named as an F-04 actor for the deadline breach with its own `reason_code`. |
| `RV-07` | Medium | Seller enters a plausible waybill, marks the parcel "delivered" from the supplier panel, and the completion clock starts on their own word — settlement releases seven days later whether or not anything arrived. | S-09 trust allowlist: carrier-verified or buyer/admin confirmation only; a `supplier`-sourced event is never sufficient. |
| `RV-17` | Low | A child expires while a sibling is still `awaiting_payment`; no projection rule matches, so the buyer's order page keeps a status that contradicts the child page. | Rule 12: uncovered combinations raise `order_projection_uncovered` instead of guessing. |

Deliberately **not** changed: the parent `partially_cancelled` value can still mask a sibling in preparation. That is a UI/read-model concern, is stated in Consequences, and is answered by exposing `fulfilment_status` alongside `status`.

## Consequences

**Positive**

- Sellers have independent lifecycles; one seller cannot advance or expose a sibling's work.
- Buyers still see one deterministic parent status and one payment/refund status.
- Every actual change, including automatic parent projection, is attributable and replay-safe.
- Future complaint, incomplete, refund, delay and deposit workflows have explicit seams without being prematurely enabled.
- Exhaustive actor/from/to tests can be generated from a closed transition map.

**Negative**

- Two projections plus child state add implementation and testing cost.
- Parent `partially_cancelled` can hide shipment progress unless the UI also reads `fulfilment_status`; both fields are therefore required in order resources.
- `refund_pending` requires an operational queue and cannot be treated as a cosmetic status.
- Adding a future state touches the enum, projector and negative test matrix together.

**Neutral**

- The parent is a coordination/projection record, not an aggregate root that performs seller actions.
- Delivery evidence and completion windows are policy configuration, not gateway concerns.

## Alternatives considered

| Alternative | Why it lost |
|---|---|
| One flat parent status only | Cannot represent independent seller fulfilment or partial refund/cancellation safely. |
| Independent orders with no parent | Loses single checkout, single payment and a single buyer tracking number. |
| Free-form admin status editing | Destroys actor rules, invariants and useful audit evidence. |
| Model every complaint, delay and hold as a status | Explodes the state graph and loses the underlying fulfilment position; orthogonal facts are clearer. |
| Implement all future branches in the initial slice | Expands untested money/refund scope before the core reservation and callback invariants exist. |

## References

- Contract page 7 / appendix 4 clauses 14–16; page 8 / appendix 5 clauses 15, 23, 32, 40; page 10 / appendix 11 clauses 12–15, 18; page 11 / appendix 12 clauses 9, 13–14.
- `docs/canonical-context.md` §3 and §5; `docs/requirements/functional-requirements.md` REQ-ORD-001…020.
- ADR-0004 (integer Toman/ledger), ADR-0005 (parent/sub-order structure), ADR-0008 (gateway boundary), ADR-0013 (reservation boundaries), ADR-0014 (capture application).
- `docs/data/order-state-machine.md` (superseded lifecycle notes, retained only as a future-requirement inventory).
