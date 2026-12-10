# DEC-107 — No automatic partial shipment; a partial offer needs explicit buyer acceptance

| | |
|---|---|
| **Question** | `CQ-COM-010` — May a supplier partially fulfil, and who approves the cancelled remainder? |
| **Ambiguity** | `AMB-ORD-011` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** بدون ارسال جزئی خودکار؛ فروشنده پیشنهاد مقدار جزئی می‌دهد و خریدار قبول یا باقی را لغو می‌کند.

**English.** Nothing partial happens automatically. After payment a seller may offer a reduced quantity; the buyer either accepts it (with the remainder refunded against the original line and coupon allocations) or cancels the remainder. Shipping is recalculated under DEC-111/DEC-112 rules, never invented.

## What the code must do

1. Partial acceptance is a recorded buyer decision with its own event and refund allocation.
2. Refund uses the original line allocation, including coupon shares; it is never recomputed from current prices.
3. The sub-order cannot reach `completed` while an unaccepted partial offer is open.

## Alternatives rejected

- Automatic partial shipment with difference refund — easy for sellers, buyers may not want a broken set.
- Cancel the whole order when stock is short — strict but unambiguous.

## If this is wrong

Automatic partials create refunds the buyer never agreed to and corrupt the original allocation maths.

## Reversal

Policy flag on the sub-order workflow; existing partial rows keep their accepted evidence.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-010`; ambiguity row `AMB-ORD-011`; answers given by the developer on 2026-12-10 in three batches of five.