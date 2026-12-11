# DEC-111 — The platform absorbs the gateway fee; no buyer surcharge and no seller deduction

| | |
|---|---|
| **Question** | `CQ-COM-023` — Who pays the gateway fee, and is it deducted from supplier settlement? |
| **Ambiguity** | `AMB-PAY-004` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** پلتفرم از هزینه عملیاتی خودش می‌دهد؛ نه اضافه‌بار به خریدار، نه کسر از طلب فروشنده؛ مبلغ واقعی کارمزد ذخیره می‌شود.

**English.** Checkout shows no gateway surcharge and the seller payable is not reduced by gateway cost. Every successful payment stores the configured/actual fee so net and profit reports can expose platform cost. A different allocation needs a new record before any settlement rule changes.

## What the code must do

1. Fee terms and the actual fee are snapshotted per capture, including later balance payments.
2. Seller payable derives from the captured goods amount, never from the net-of-fee figure.
3. No historical capture is re-allocated without a reversal entry.

## Alternatives rejected

- Buyer surcharge — protects platform revenue, raises the visible price and complaints.
- Deduct from the seller — free for the platform, contested at every settlement.
- Split between buyer and seller — fair, but needs defined shares.

## If this is wrong

A wrong default changes every seller settlement and can create an undisclosed buyer charge.

## Reversal

Introduce an explicit fee-allocation policy for new payments and ledger postings only.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-023`; ambiguity row `AMB-PAY-004`; answers given by the developer on 2026-12-10 in three batches of five.