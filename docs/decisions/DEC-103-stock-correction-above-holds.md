# DEC-103 — Physical stock may not be corrected below the reserved quantity

| | |
|---|---|
| **Question** | `CQ-COM-003` — May a supplier or admin set physical stock below units already held for unpaid buyers? |
| **Ambiguity** | `AMB-STK-003` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** ممنوع؛ اول باید رزروها با فرایند ثبت‌شده لغو/بازتخصیص شوند.

**English.** The stock adjustment command fails when the target `on_hand` is below `reserved`. The actor must first cancel or rebalance the affected holds through the audited cancellation workflow.

## What the code must do

1. `on_hand >= reserved` is enforced in the adjustment command and in a database check constraint.
2. A refused adjustment returns the offending holds (order, buyer, expiry) so the actor can resolve them.
3. Releasing holds to make room is an audited command, never a form bypass.

## Alternatives rejected

- Allow it and auto-cancel the excess holds — convenient for the warehouse, can break a paid order.
- Allow it with a warning — least friction, most risk to buyers.

## If this is wrong

Allowing it makes availability negative and can produce paid orders that cannot ship.

## Reversal

Would require an approved backorder/oversell strategy plus buyer communication; not a stock-form setting.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-003`; ambiguity row `AMB-STK-003`; answers given by the developer on 2026-12-10 in three batches of five.