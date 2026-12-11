# DEC-113 — Full payment only in v1; the deposit and balance-settlement clause is an open contract obligation

| | |
|---|---|
| **Question** | `CQ-COM-026` — Which orders may use a deposit, how much, when is the balance due, and may it be paid on site? |
| **Ambiguity** | `AMB-ORD-010` |
| **Date** | 2026-12-10 |
| **Revised** | 2026-12-11 — seating changed from "decided" to a v1 delivery order plus open obligation `OCO-03` |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | v1 delivery order: `Decided`. Contract clause: `Open — contract obligation` [`OCO-03`](open-contract-obligations.md) |

## Decision

**Persian (as decided).** فعلاً پرداخت کامل؛ بیعانه در v1 خاموش می‌ماند. اما بند «پرداخت بیعانه و تسویه باقیمانده» در پیوست ۱۲ بند ۱۳ الزامی است و تا تحویل یا waiver کتبی، تعهد باز باقی می‌ماند.

**English.** Checkout requires full payment, so no partial capture ships in v1. That is a **delivery order, not a waiver**: `page 11 / پیوست ۱۲ بند ۱۳` explicitly requires «پرداخت بیعانه و تسویه باقیمانده هنگام ارسال یا در محل مشتری». Until the feature ships or the client signs an addendum, `OCO-03` stays open with its delivery point and the clause cannot be reported as executed at acceptance.

When it is enabled it will use an admin-configured percentage per category, collect the balance before dispatch, block seller settlement while any balance is outstanding, and only then consider on-site collection with dual confirmation.

## What the code must do

1. No partial-capture code path is reachable while `payments.deposit_enabled` is false.
2. Enabling requires a new record naming the percentage basis, balance deadline and settlement guard — and the admin must be able to set those values without a deploy, because the client supplies no rate.
3. A second payment may never overpay the remaining balance; `ord_orders.balance_due_amount` and `deposit_amount` are projections, never client input.
4. The parent/sub-order state model already reserves the shape (`ADR-0012` F-07, `payment_status='partially_paid'`); delivering `OCO-03` must not need a redesign, only the missing guards.

## Alternatives rejected

- Percentage deposit with balance before dispatch — more sales flexibility, needs a rate and maximum deadline.
- Deposit plus on-site settlement — most flexible, highest collection risk and the most complex accounting.
- Treating "full payment in v1" as the answer to the question — what this record did until 2026-12-11; it closed a mandatory clause as if the client had dropped it.

## If this is wrong

A partial capture without eligibility, due-date and release guards creates unsecured receivables and ambiguous stock states. Conversely, leaving the clause undelivered and unmentioned exposes the whole پیوست ۱۲ heading at acceptance.

## Reversal

Enable the deposit strategy behind configuration after the eligibility/rate record exists. Closing `OCO-03` without the feature requires a signed addendum or waiver filed with `docs/contract/scope-boundaries.md`.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-026`; ambiguity row `AMB-ORD-010`; contract `page 11 / پیوست ۱۲ بند ۱۳`; answers given by the developer on 2026-12-10 in three batches of five, revised on 2026-12-11 against the contract text.