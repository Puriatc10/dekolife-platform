# Phase 3 Decision Triage — the 31 Commerce Questions

|||
|---|---|
| **Purpose** | Split the 31 questions of [`../ambiguities/cart-orders-client-questions.md`](../ambiguities/cart-orders-client-questions.md) into those that must be answered before money-critical code is written and those that can be built on the proposed default now. |
| **Audience** | Developer (deciding), Backend and QA (sequencing), Orchestrator (what may start). |
| **Status** | Triage complete — **15 blocking**, **16 can wait**. All 15 blocking answers were collected on 2026-12-10 in three batches of five and recorded as `DEC-101…DEC-115`; the 16 defaults are recorded as `DEC-116`. Every record carries `decided by: developer, delegated by client`. |
| **Authority** | The split is the developer's, not the client's. A question in group A that is still unanswered keeps its feature disabled — it is never "temporarily" built on a guess. |

## 1. The rule used for the split

A question is **blocking** when at least one of these is true:

1. It changes a **schema or a counter** that cannot be backfilled cheaply (reservation rows, coupon counters, integer vs scaled quantity, one-vs-two capture legs).
2. It decides **how much money moves, to whom, or in what units** — payment, settlement, refund, fee, penalty base.
3. It decides **whether money can move at all** for a state the system can reach (cancel-after-payment, deposit, late capture).
4. Two implementers reading the contract would produce **different numbers on the same receipt**.

Everything else is **can wait**: the proposed default is either obviously safe (fail closed, never auto-match) or the feature is built behind a flag that stays off until the answer exists, so an answer later costs configuration, not a migration.

## 2. Group A — blocking (15)

Must be answered before the money-critical track (tasks C01–C13, checkpoints CP1–CP3) is implemented.

| # | Question | Area | Why it blocks |
|---|---|---|---|
| A1 | `CQ-COM-001` hold TTL and payment-link hold | stock reservation | The hold deadline is a column and a scheduler contract in C04/C07; a later change re-dates every open reservation. |
| A2 | `CQ-COM-002` price/stock change at checkout | checkout | Decides whether a checkout may place **part** of a cart — that is a money and stock invariant in C07, not a UI preference. |
| A3 | `CQ-COM-003` stock correction below held units | stock reservation | The `on_hand >= reserved` guard is a database-level rule in C04; relaxing it later invalidates every availability computation. |
| A4 | `CQ-COM-004` fractional quantities | schema | Whole units vs scaled integers changes every quantity column, the line-total rounding and the refund arithmetic in C01/C02. |
| A5 | `CQ-COM-005` supplier acceptance and its deadline | order workflow | Adds a state and an auto-cancel path with a refund consequence in C06/C07; retrofitting it re-opens the state matrix. |
| A6 | `CQ-COM-009` paid-cancellation window and refund destination | cancellation | Defines who may stop money after capture, in what window, to which destination — the core of C14. |
| A7 | `CQ-COM-010` partial fulfilment and the remainder | cancellation | Decides whether an order can be split into partial money outcomes; affects allocations and refunds in C14. |
| A8 | `CQ-COM-018` stacking order and total-discount cap | pricing | Eight reductions, no defined precedence: the single highest-frequency money bug class in C02. |
| A9 | `CQ-COM-019` coupon funding and cross-seller allocation | coupons | Funding ownership and pro-rata allocation are stored per line in C05; a later change rewrites settlement and refunds. |
| A10 | `CQ-COM-020` coupon consumption and restoration | coupons | Decides the moment `used_count` increments — the counter every limit check reads in C05. |
| A11 | `CQ-COM-023` gateway fee allocation | payment | Decides whether supplier payable or buyer total is reduced; it is a snapshot column and a settlement input in C09/C11. |
| A12 | `CQ-COM-024` late verified capture: refund or restore | payment | The callback branch that decides what happens to arrived money in C09/C10; restoring can oversell released stock. |
| A13 | `CQ-COM-026` deposits | payment | Deposit means two captures and a settlement guard; if it is wanted in v1 the payment schema must carry it from the first migration (C18). |
| A14 | `CQ-COM-027` wallet + gateway, two gateways | payment | Decides whether one payment has one or two legs and how the ledger references them in C08. |
| A15 | `CQ-COM-031` supplementary invoice cap and buyer acceptance | invoicing | Decides whether a supplier can create unilateral buyer debt — schema, cap and payment path in C19. |

## 3. Group B — can wait (16)

Built now on the proposed default, recorded as a decision, and revisited when the named task starts. None of these defaults can move money incorrectly on its own: each either fails closed, is admin-configured, or sits behind a disabled flag.

| # | Question | Default accepted now | When the answer is really needed |
|---|---|---|---|
| B1 | `CQ-COM-006` complaint window anchor | 7 days from shipment, configurable; admin goodwill ticket after | C15 (complaint workflows) |
| B2 | `CQ-COM-007` what a hold freezes | Hold blocks preparation/shipment/payout of the affected sub-order only | C15 |
| B3 | `CQ-COM-008` "incomplete" definition and 72 h buyer window | Structured missing fields mandatory, 72 h configurable, then cancel/refund | C15 |
| B4 | `CQ-COM-011` late-delivery rate, cap and base | **Feature disabled** until a rate is supplied; base = discounted goods excluding shipping/tax | C16 (penalty) |
| B5 | `CQ-COM-012` returnable items and return shipping | Admin eligibility per category, 7 days from confirmed delivery, fault decides payer | C17 (returns) |
| B6 | `CQ-COM-013` delivery evidence for auto-completion | Manual waybill + buyer/admin confirmation; auto-complete 7 days after delivery event | C12 (completion) |
| B7 | `CQ-COM-014` shipping rate inputs | Admin-maintained flat/value rules; weight rules fail closed until weight data exists | when weight data arrives |
| B8 | `CQ-COM-015` multi-seller shipping choice | Per sub-order quote and choice, buyer pays the sum | C03 (shipping quote) |
| B9 | `CQ-COM-016` free-shipping precedence and funding | City > province > nationwide, seller > platform; rule creator funds it | C03 |
| B10 | `CQ-COM-017` shipping on cancellation | Refund pre-dispatch in full; after dispatch only evidenced cost with admin approval | C14 |
| B11 | `CQ-COM-021` points accrual timing | Accrue on paid invoice, vest on completion, claw back on cancel/return | C20 (loyalty) |
| B12 | `CQ-COM-022` first-invoice discount vs reward | Same pipeline position as `CQ-COM-018`; 4× rule applies, half stays available | C20 |
| B13 | `CQ-COM-025` manual assignment of unknown or mismatched money | Never auto-match by amount/time; quarantine for Finance, exact reference only | C11 (reconciliation) |
| B14 | `CQ-COM-028` intermediary orders: buyer of record | Consumer is buyer of record; intermediary is an audited proxy actor | when رابط orders go live |
| B15 | `CQ-COM-029` which twelve gateways and credentials | Registry scaffolding only; one driver, never presented as live | before any real gateway goes live |
| B16 | `CQ-COM-030` tax-inclusive pricing and VAT line | `tax_total_amount = 0`, displayed prices final, no invented VAT | when Finance supplies a fiscal rule |

## 4. What "can wait" does not mean

- It does not mean *decided by the client*. Every group-B default above is recorded as `decided by: developer, delegated by client` exactly like a group-A answer.
- It does not mean *implemented*. A group-B default only licenses the code path when its task is scheduled; group-B items marked **disabled** must stay disabled regardless of scheduling.
- It does not mean *reversible for free*. B7, B9 and B12 interact with money. If the answer changes after orders exist, historical orders keep their snapshots and only new orders take the new rule (`AMB-PRI-003`).

## 5. Sequence after the split

Completed on 2026-12-10:

1. The 15 group-A questions were asked in three batches of five and every answer is recorded as `DEC-101…DEC-115`.
2. The `AMB-*` row of every answered question was moved to `Resolved`, with the record id and date, and mapped in `ambiguity-register.md` §3.
3. Group B defaults are recorded together in `DEC-116`, each naming the moment its real answer is needed.
4. Money-critical tasks whose question is answered may start; `AMB-ORD-004` (late-delivery rate) and `AMB-PAY-002` (gateway credentials) stay `Escalated` and their features stay disabled.

## 6. Answer index

| Batch | Questions | Records | Outcome |
|---|---|---|---|
| 1 — stock and checkout | `CQ-COM-001`…`005` | `DEC-101`…`DEC-105` | all five accepted as recommended |
| 2 — cancellation, pricing, coupons | `CQ-COM-009`, `010`, `018`, `019`, `020` | `DEC-106`…`DEC-110` | all five accepted as recommended |
| 3 — payment, deposits, invoicing | `CQ-COM-023`, `024`, `026`, `027`, `031` | `DEC-111`…`DEC-115` | all five accepted as recommended |
| — group B | the remaining sixteen | `DEC-116` | defaults accepted; B4 and B15 stay disabled |

