# DEC-116 — Group B defaults accepted: sixteen commerce rules buildable without waiting

| | |
|---|---|
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Scope** | The 16 questions triaged as *can wait* in [phase3-triage.md](phase3-triage.md) §3. |
| **Status** | `Decided — accept now`, except B4 and B15 which stay `Decided — feature disabled`. |

## Decision

The defaults below are accepted as the working rule. Each one is recorded so that no rule in the build is undocumented, and each names the moment its answer is really needed. Accepting a default does not enable a feature: B4 (delay penalty) and B15 (real gateways) remain disabled.

## The sixteen defaults

| # | Question | Ambiguity | Topic | Accepted default | Why it is safe now |
|---|---|---|---|---|---|
| B1 | `CQ-COM-006` | `AMB-ORD-001` | Complaint window | 7 days from the shipment event, configurable; admin goodwill ticket after it closes. | Hides the button late but never removes all recourse. |
| B2 | `CQ-COM-007` | `AMB-ORD-002` | What a hold freezes | A hold blocks preparation/shipment/completion/payout of the affected sub-order only, with expiry and an audited releaser. | Siblings and unrelated wallet funds stay untouched. |
| B3 | `CQ-COM-008` | `AMB-ORD-003` | Incomplete orders | Structured missing fields are mandatory; buyer has 72 hours (configurable) to correct, then the child may cancel/refund; misuse is scored, not punished arbitrarily. | Suppliers keep the veto but cannot use it silently. |
| B4 | `CQ-COM-011` | `AMB-ORD-004` | Late-delivery penalty | **Feature disabled** until a rate and cap are supplied. Then: percentage per calendar day on discounted goods excluding shipping/tax, against the snapshotted promise, auto-credited with an admin waiver. | No money moves while the rate is undefined. |
| B5 | `CQ-COM-012` | `AMB-RTN-001` | Returns | Admin eligibility per category, default 7 days from confirmed delivery; seller fault pays return shipping, buyer remorse does not; restock only after inspection. | Refunds follow original allocations and reverse rewards once. |
| B6 | `CQ-COM-013` | `AMB-SHP-001` | Delivery evidence | Manual waybill plus buyer or authorised admin confirmation; auto-complete 7 days after a valid delivery event, never from dispatch alone. | An open complaint or hold blocks completion. |
| B7 | `CQ-COM-014` | `AMB-ORD-009` | Shipping rate inputs | Admin-maintained flat/value rules per seller + method + city/province/nationwide; weight rules fail closed until weight data exists. | Missing weight is refused, never treated as zero. |
| B8 | `CQ-COM-015` | `AMB-SHP-004` | Multi-seller shipping | Quote and selection per sub-order; buyer pays the displayed sum; no hidden consolidation; one shipment per sub-order initially. | Each seller's charge, refund and payable stay auditable. |
| B9 | `CQ-COM-016` | `AMB-ORD-009` | Free-shipping precedence | City > province > nationwide; seller rule > platform default; threshold on discounted goods excluding shipping/tax; the rule creator funds the cost. | Zero buyer charge and the winning rule are both stored. |
| B10 | `CQ-COM-017` | `AMB-ORD-011` | Shipping on cancellation | Before dispatch refunded in full; after dispatch only evidenced unrecoverable carrier cost with admin approval; seller payable excludes buyer shipping. | No shipping margin is invented after the fact. |
| B11 | `CQ-COM-021` | `AMB-LOY-009` | Points accrual | Accrue once from the paid immutable invoice, vest on sub-order completion, claw back by original line allocation on cancel/return. | Late, mismatched or unknown payments earn nothing. |
| B12 | `CQ-COM-022` | `AMB-LOY-001` | First-invoice discount vs reward | Same pipeline position as DEC-108; 4× rule applies; the unused half stays available until expiry. | Stacking cannot produce a negative line. |
| B13 | `CQ-COM-025` | `AMB-PAY-003` | Unknown/mismatched money | Never auto-match by amount or time; quarantine for Finance after server verification; link only by exact gateway reference with reason and approval. | A statement line can never create an order effect by itself. |
| B14 | `CQ-COM-028` | `AMB-ORD-007` | Intermediary orders | Consumer is buyer of record; the intermediary is an audited proxy actor; points, complaints and refunds attach to the consumer. | Commission for the intermediary is separate and cannot redirect them. |
| B15 | `CQ-COM-029` | `AMB-PAY-002` | Gateway list and credentials | Registry scaffolding only: one implemented driver, eleven registered slots, nothing represented as live until a verified transaction exists. | Activation waits on the developer naming a provider and supplying sandbox/live credentials. |
| B16 | `CQ-COM-030` | `AMB-INV-001` | Tax line | `tax_total_amount = 0`, displayed prices final, no VAT computed or invented; a later fiscal rule applies to new snapshots only. | No compliance claim we cannot support. |

## What this does not license

- B4 stays off until a rate and cap exist; B15 stays off until a provider and credentials exist.
- B7, B9 and B12 touch money. A later change applies to new orders only: historical lines keep their snapshot (`AMB-PRI-003`).
- A client answer that contradicts a default here gets a **new** record that supersedes this one; this file is never edited.

## Contract obligations these defaults defer (appended 2026-12-11)

This file records accepted defaults and is otherwise not edited. Two of its rows are not defaults at all — they are contract requirements parked behind a missing input — so they are also tracked as open obligations with delivery points in [`open-contract-obligations.md`](open-contract-obligations.md). Nothing in the sixteen accepted defaults changes; this section only names where the debt sits.

| Row | Clause | Obligation | What is actually missing |
|---|---|---|---|
| B4 — late-delivery penalty | `پیوست ۴ بند ۱۴`, `پیوست ۱۱ بند ۱۵`, `پیوست ۱۲ بند ۸` | [`OCO-04`](open-contract-obligations.md) | One admin-approved percentage and cap. The arithmetic already exists (`BR-ORD-05`), so this is a parameter, not a design. |
| B15 — twelve gateways | `پیوست ۱ بند ۵`, `پیوست ۱۳ بند ۷` | [`OCO-02`](open-contract-obligations.md) | The client's provider list and credentials (`ماده ۵` بند ۳). Drivers can be built against sandboxes before credentials arrive. |

A default accepted "because the client has not answered yet" is a scheduling convenience; a clause the client wrote down is not. B4 and B15 are the second kind.

## Reversal

Each default is a policy class or a configuration value named in the linked `DEC-*` implementation; reversing one is a new record plus a policy switch, never a data rewrite.
