# DEC-108 — Fixed discount pipeline with a goods-subtotal cap

| | |
|---|---|
| **Question** | `CQ-COM-018` — Which discounts stack, in what order, and is there a cap? |
| **Ambiguity** | `AMB-PRI-001` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** پایه → سطح کاربر → حجم → کمپین → یک کوپن → تخفیف فاکتور اول → سطح وفاداری → پاداش کیف پول؛ سقف = جمع کالا و هیچ سطری منفی نمی‌شود.

**English.** One server-side pipeline in that exact order, one coupon per order, every step recording its rule id and version on the line. Total discount is capped at the goods subtotal, so no line and no parent total can go negative.

## What the code must do

1. The pipeline is an ordered list of rule classes in configuration; order changes apply to new quotes only.
2. Each applied step writes rule id, version and delta onto the line snapshot.
3. A negative or zero payable total is refused with an error, not clamped silently.

## Alternatives rejected

- Same order with a cap up to the full invoice including shipping — more discount, risk of selling below cost.
- Best-of for the customer — simple to explain, impossible to audit.
- Admin-defined order — flexible, but changes the pricing of future invoices invisibly.

## If this is wrong

Two implementations of 'the same' stacking differ by percent-levels and neither can explain a receipt.

## Reversal

Reorder or replace rule classes in configuration; historical lines keep their snapshot (AMB-PRI-003).

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-018`; ambiguity row `AMB-PRI-001`; answers given by the developer on 2026-12-10 in three batches of five.