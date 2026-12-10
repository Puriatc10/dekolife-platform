# DEC-113 — Full payment only; deposits stay disabled until a rate and eligibility are supplied

| | |
|---|---|
| **Question** | `CQ-COM-026` — Which orders may use a deposit, how much, when is the balance due, and may it be paid on site? |
| **Ambiguity** | `AMB-ORD-010` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** فعلاً پرداخت کامل؛ بیعانه خاموش می‌ماند تا نرخ و شرایط اعلام شود.

**English.** Checkout requires full payment. The deposit feature is hard-off in v1. When it is enabled later it will use an admin-configured percentage per category, collect the balance before dispatch, block seller settlement while any balance is outstanding, and only then consider on-site collection with dual confirmation.

## What the code must do

1. No partial-capture code path is reachable while `payments.deposit_enabled` is false.
2. Enabling requires a new record naming the percentage basis, balance deadline and settlement guard.
3. A second payment may never overpay the remaining balance.

## Alternatives rejected

- Percentage deposit with balance before dispatch — more sales flexibility, needs a rate and maximum deadline.
- Deposit plus on-site settlement — most flexible, highest collection risk and the most complex accounting.

## If this is wrong

A partial capture without eligibility, due-date and release guards creates unsecured receivables and ambiguous stock states.

## Reversal

Enable the deposit strategy behind configuration after the eligibility/rate record exists.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-026`; ambiguity row `AMB-ORD-010`; answers given by the developer on 2026-12-10 in three batches of five.