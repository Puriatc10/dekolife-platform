# DEC-114 — Wallet first, then one active gateway for the remainder; two gateways in one checkout stay deferred

| | |
|---|---|
| **Question** | `CQ-COM-027` — Can wallet and gateway be combined, and can two gateways fund one checkout? |
| **Ambiguity** | `AMB-PAY-001` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** اول کیف پول، بعد یک درگاه فعال برای باقیمانده با ارجاع‌های اتمی؛ پرداخت دو درگاهی همچنان تعلیق (RB-PAY-01).

**English.** A checkout may spend wallet balance first and then capture the remainder through one active gateway, in a single transaction with atomic ledger references. Two gateways funding one checkout remains deferred; the idempotent `reference` model keeps it additive.

## What the code must do

1. Wallet debit and gateway initiation are one unit of work; a gateway failure releases the wallet debit.
2. Each leg has its own ledger reference and appears in the transaction log.
3. `RB-PAY-01` stays off: no code path may initiate a second gateway leg for one payment.

## Alternatives rejected

- One method per payment — simplest and most auditable, leaves wallet balance unused.
- Wallet + gateway + two gateways in one order — maximum flexibility per appendix 1 clause 5, needs partial-success and reversal design.

## If this is wrong

A second leg without defined partial-success handling turns one payment into two unreconcilable money movements.

## Reversal

Enable split payment as a new payment strategy with compensating reversal; historical payments keep one leg.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-027`; ambiguity row `AMB-PAY-001`; answers given by the developer on 2026-12-10 in three batches of five.