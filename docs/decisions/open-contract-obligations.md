# Open Contract Obligations

| | |
|---|---|
| **Purpose** | One place that lists contract clauses this delivery is **not yet executing**, so that "we decided not to" is never confused with "the client waived it". |
| **Audience** | Orchestrator, Architect, delivery lead before any acceptance sign-off; anyone tempted to close an `AMB-*` row by writing a decision record. |
| **Status** | Living list. An obligation leaves this list only when the feature ships **or** a written addendum/waiver is filed under `ماده ۸`. |
| **Created** | 2026-12-11, after a clause-by-clause audit of `DEC-101…DEC-116` against contract appendices ۴, ۵, ۱۱, ۱۲ and ۱۳. |

## The rule this file enforces

A decision record may choose **how** a clause is implemented. It may not choose **whether** a clause exists. `docs/decisions/README.md` already states that a record never outranks an answer the client gives in writing; this file applies the same logic one step earlier: where the contract states a requirement, an undelivered requirement is a scope negotiation, and the negotiation is the client's to conclude — through `ماده ۸` (`الحاقیه`) or a written waiver, not through a `Decided` status in this repository.

Obligations are numbered `OCO-NN` in discovery order (not priority order). Every one carries a delivery point, because an obligation without a date is a wish.

## Register

| ID | Clause | What the contract requires | Current state | Exposure | Must be delivered by | Owner |
|---|---|---|---|---|---|---|
| `OCO-01` | `page 5 / پیوست ۱ بند ۵`; `page 11 / پیوست ۱۳ بند ۷` | «استفاده همزمان از دو درگاه در یک تراکنش با انتخاب کاربر» — two gateways funding one transaction, chosen by the buyer, with a complete transaction log | Deferred; `payments.split_gateway_enabled` off, `pay_payment_legs` and `RB-PAY-01` are preparation only (`DEC-114`, `ADR-0008`) | 5 % of contract value (4,500,000 T) for the unexecuted clause inside heading پیوست ۱; caps with `OCO-02` at 9,000,000 T (`phases-and-milestones.md` §7 R-03) | Phase 4 (Payments, `v0.5.0`) for the two-leg orchestration, and in any case **before the Phase 10 appendix-۱ sign-off (`v1.0.0`, day 107)**, which cannot be claimed without either the feature or a signed waiver | Payments owner + Architect |
| `OCO-02` | `page 5 / پیوست ۱ بند ۵`; `page 11 / پیوست ۱۳ بند ۷` | «پشتیبانی همزمان از ۱۲ درگاه پرداخت بانکی مجزا» — twelve separate bank gateways available at the same time | Registry scaffolding only: one implemented driver, eleven registered slots, nothing represented as live (`DEC-116` B15) | Same 5 % heading exposure as `OCO-01`; a single live gateway is also the item a client notices first | Phase 4 (`v0.5.0`): eleven remaining drivers implemented and admin-activatable before payoff; real credentials are a client dependency (`ماده ۵` بند ۳) | Payments owner + client |
| `OCO-03` | `page 11 / پیوست ۱۲ بند ۱۳` | «پرداخت بیعانه و تسویه باقیمانده هنگام ارسال یا در محل مشتری» — deposit, then settle the balance at dispatch or at the customer's location | Hard-off; full payment only (`DEC-113`) | 5 % heading exposure on پیوست ۱۲ plus a feature the client asked for by name; also blocks `REQ-ORD-015`, `REQ-PAY-006`, `REQ-PAY-013` | Phase 4–5 boundary: the deposit strategy and balance payment must exist before Phase 10 UAT scripts are written, because the acceptance script cannot cover a disabled path | Payments owner + Finance |
| `OCO-04` | `page 7 / پیوست ۴ بند ۱۴`; `page 10 / پیوست ۱۱ بند ۱۵`; `page 11 / پیوست ۱۲ بند ۸` | Automatic delay compensation credited to the buyer's wallet, deducted from the supplier, percentage/amount approved by admin | Feature disabled until a rate and cap exist (`DEC-116` B4) | 5 % heading exposure on پیوست ۴ and ۱۱; the arithmetic is already specified in `BR-ORD-05`, so the gap is a parameter, not a design | Before Phase 5 (`v0.6.0`, Compensation) exits; needs one admin-approved percentage and cap from the client | Compensation owner + client |

## What each exit requires

1. **Feature delivered** — the clause is implemented, tested and exercised in the acceptance pack; the row is deleted and the linked `DEC-*` status becomes a plain `Decided`.
2. **Waiver or addendum** — a written instrument signed by the client, filed with `docs/contract/scope-boundaries.md` and referenced from the row; the row is deleted and the `DEC-*` status becomes `Decided — waived in writing (addendum N)`.
3. **Renegotiated scope** — the clause's replacement is written into an addendum with its own economics; the row is deleted and the replacement is tracked as a normal requirement.

The status vocabulary for records is in [`README.md`](README.md) §Status vocabulary: an obligation that is not waived is `Open — contract obligation`, never `Decided`.

## Why these four and not others

The audit that produced this list re-read `DEC-101…DEC-116` against appendices ۴, ۵, ۱۱, ۱۲ and ۱۳ clause by clause. Four other records record a **stricter internal rule** than the clause (buyer acknowledgement for supplementary invoices, all-or-nothing checkout, whole-unit quantities, coupon restoration limits). A stricter rule is not a conflict: the client cannot lose a right the contract gives them only if the stricter rule refuses it, and none of those do. The four rows above are different in kind — each one switches off something the contract states positively and the client can point at.
