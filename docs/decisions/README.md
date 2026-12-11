# Decision Records — Business Rules

|||
|---|---|
| **Purpose** | One authoritative place for business-rule decisions that change money, stock, coupons, cancellation or legal exposure, with who decided, when, and what the code must do. |
| **Audience** | Backend, QA and Reviewer before implementing a money-critical task; the Orchestrator when a rule and an ambiguity disagree. |
| **Status** | Living directory. Records here supersede the "proposed default" column of `docs/ambiguities/cart-orders-client-questions.md` for every question they name. |
| **Precedence** | A record here outranks an `AGENT_DECISION` in `agent-decisions.md` for the same topic, and outranks a *Proposed default* in the client question sheet. It never outranks an answer the client gives in writing. |

## Who decides

The business rules are decided by the **developer/owner of this engagement**, not by the client. Every record therefore carries the line:

```
decided by: developer, delegated by client
```

Keep it verbatim, including in any export handed to the client. It documents that the decision is taken inside the delivery team under delegated authority, so a later disagreement is a scope conversation, not an accusation that we invented a rule.

## File naming and layout

```
docs/decisions/README.md                    this file
docs/decisions/phase3-triage.md             the 31-question split into blocking / can wait
docs/decisions/open-contract-obligations.md clauses we are not executing yet, not waived by us
docs/decisions/DEC-1NN-<slug>.md            one file per decided question
```

`DEC-1NN` is a new series, deliberately disjoint from `agent-decisions.md` (`DEC-001…DEC-047`) so that a record here is never confused with an agent baseline. Numbers are never reused and never renumbered.

One deliberate exception to one-file-per-question: `DEC-116` holds the sixteen questions triaged as *can wait*, because each of those decisions is a default accepted in one sitting and a single table is easier to audit than sixteen near-identical files.

## Index — Phase 3 (2026-12-10)

| Record | Question | Rule in one line |
|---|---|---|
| [`DEC-101`](DEC-101-stock-hold-ttl.md) | `CQ-COM-001` | 20-minute hold for gateway checkout, 24 hours for an issued payment link. |
| [`DEC-102`](DEC-102-quote-change-at-checkout.md) | `CQ-COM-002` | A changed quote is acknowledged or the whole checkout is rejected; never a partial order. |
| [`DEC-103`](DEC-103-stock-correction-above-holds.md) | `CQ-COM-003` | Physical stock may not be set below the reserved quantity. |
| [`DEC-104`](DEC-104-whole-unit-quantities.md) | `CQ-COM-004` | Whole units in v1; scaled integers later; never floats. |
| [`DEC-105`](DEC-105-supplier-acceptance-sla.md) | `CQ-COM-005` | Seller acceptance is mandatory; the deadline cancels that child only. |
| [`DEC-106`](DEC-106-paid-cancellation-window.md) | `CQ-COM-009` | Direct cancel before acceptance, stop until dispatch, complaint and held payout up to one week after dispatch. |
| [`DEC-107`](DEC-107-partial-fulfilment.md) | `CQ-COM-010` | No automatic partials; a partial offer needs explicit buyer acceptance. |
| [`DEC-108`](DEC-108-discount-stacking-order.md) | `CQ-COM-018` | One fixed eight-step pipeline, capped at the goods subtotal. |
| [`DEC-109`](DEC-109-coupon-funding-allocation.md) | `CQ-COM-019` | Seller coupons are seller-funded, admin coupons platform-funded, pro-rata allocation. |
| [`DEC-110`](DEC-110-coupon-consumption-restoration.md) | `CQ-COM-020` | Usage counts on verified payment; full pre-shipment cancellation restores a valid coupon. |
| [`DEC-111`](DEC-111-gateway-fee-allocation.md) | `CQ-COM-023` | The platform absorbs the gateway fee; no buyer surcharge, no seller deduction. |
| [`DEC-112`](DEC-112-late-capture-refund.md) | `CQ-COM-024` | Late verified capture is refunded; the order is never restored. |
| [`DEC-113`](DEC-113-deposits-disabled.md) | `CQ-COM-026` | Full payment in v1; the deposit clause is open obligation `OCO-03`. |
| [`DEC-114`](DEC-114-wallet-then-gateway.md) | `CQ-COM-027` | Wallet first, then one gateway; the two-gateway transaction is open obligation `OCO-01`. |
| [`DEC-115`](DEC-115-supplementary-invoice.md) | `CQ-COM-031` | Supplementary charges need a separate, buyer-accepted, capped invoice. |
| [`DEC-116`](DEC-116-group-b-defaults.md) | sixteen `CQ-COM-*` | The accepted defaults, each with the moment its real answer is needed; B4 and B15 also carry `OCO-04` / `OCO-02`. |

## Contract-conformance audit — `DEC-101…DEC-116` against appendices ۴, ۵, ۱۱, ۱۲, ۱۳ (2026-12-11)

Every record was re-read against the clause it cites, clause by clause. Verdicts:

| Record | Clauses checked | Verdict |
|---|---|---|
| `DEC-101` | `۲/۶` checkout, `۱۱/۱`, no clause on hold length | Conforms (a hold length is an internal choice). Side fix: `REQ-PAY-015` still carried the old 30-minute default and now points at `DEC-101`'s 20 minutes. |
| `DEC-102` | `۲/۶`, `۵/۱۵` | Conforms — no clause permits a partial order. |
| `DEC-103` | `۷/۴`, `۱۱/۱` | Conforms. |
| `DEC-104` | `۲/۳`, `۱۱/۹` (dimensions only) | Conforms — the contract states no sale-unit precision. |
| `DEC-105` | `۴/۱۶`, `۱۱/۱۲–۱۳` | Stricter than the contract (it mandates acceptance, the contract only implies it) and used child states `ADR-0012` does not define. Fixed: `awaiting_confirmation` → `confirmed`/`preparing`, snapshotted deadline, `system` named as the breach actor. |
| `DEC-106` | `۴/۱۵–۱۶`, `۵/۳۲` | **Conflict — fixed.** A 24-hour-from-payment stop window replaced the contractual one-week-after-dispatch complaint window and dropped the held payout. |
| `DEC-107` | `۱۱/۱۲`, `۱۳` silence | Conforms. |
| `DEC-108` | `۴/۴`, `۴/۱۰–۱۲`, `۱۲/۴`, `۱۲/۱۰` | Conforms. The contract's 4× rule for reward deduction is `DEC-116` B12, not this pipeline. |
| `DEC-109` | `۴/۱۰`, `۴/۲۰`, `۵/۲۰` | Conforms — the contract never says who funds a coupon. |
| `DEC-110` | `۵/۴۳` | Conforms. |
| `DEC-111` | `ماده ۱۶` | Conforms, and `ماده ۱۶` corroborates it: the platform's profit base is net of «کارمزد درگاه», i.e. the platform bears the fee. |
| `DEC-112` | `۱۳/۶` | Conforms. |
| `DEC-113` | `۱۲/۱۳` | **Conflict — fixed.** The clause is mandatory («پرداخت بیعانه و تسویه باقیمانده…»); "deposits stay disabled" is a delivery order, not an answer. Now `OCO-03`. |
| `DEC-114` | `۱/۵`, `۱۳/۷` | **Conflict — fixed.** Two gateways in one transaction is mandated, not optional. Now `OCO-01`. |
| `DEC-115` | `۱۱/۱۷` | Stricter (buyer acceptance + cap) but defensible: the clause sends the supplementary invoice to the buyer and never says it is automatically payable. One dependency — the enabling cap must be seeded before the path ships, or the clause reads unexecuted. |
| `DEC-116` | B1–B16 | B4 (`۴/۱۴`, `۱۱/۱۵`, `۱۲/۸`) and B15 (`۱/۵`, `۱۳/۷`) are contract requirements parked behind a missing client input → `OCO-04`, `OCO-02`. The other fourteen cover places where the contract is silent or leaves a number to be chosen. |

The rule the audit applies: a record decides **how** a clause is implemented, never **whether** the clause exists. Where a record did the second thing, the obligation moved to [`open-contract-obligations.md`](open-contract-obligations.md) with a delivery point instead of staying closed.

## Required content of a record

Each record states, in this order: the question and its `CQ-COM-*` id; the decision; the date; `decided by: developer, delegated by client`; the basis (which contract pointer, ambiguity id and evidence it rests on); what the code must do (the enforceable rule, stated so QA can turn it into a test); the alternatives that were rejected and why; the blast radius if it is wrong; and the exact reversal path.

A decision that describes a behaviour without saying how QA can falsify it is not finished.

## Status vocabulary

| Status | Meaning |
|---|---|
| `Decided` | Rule fixed, may be implemented now. |
| `Decided — feature disabled` | Rule fixed, but the code path stays off until a named precondition exists (credentials, rate, cap). |
| `Open — contract obligation` | **Not a decision.** The clause is mandatory in the contract and we are not executing it yet; the code path stays off and the obligation is tracked in [`open-contract-obligations.md`](open-contract-obligations.md) with a delivery point. It leaves this status only by shipping or by a written addendum/waiver (`ماده ۸`). |
| `Open` | Not decided; the linked ambiguity keeps its `Escalated`/`Open` status and the code path stays disabled. |
| `Superseded by DEC-1NN` | Replaced; the original file is kept unedited so the history stays readable. |

## Relation to the ambiguity register

Every decision here also updates the `Decision` and `Status` cell of its `AMB-*` row in `docs/ambiguities/ambiguity-register.md`. `Escalated` becomes `Resolved` only for rows answered by this phase; rows whose question remains open keep `Escalated`.
