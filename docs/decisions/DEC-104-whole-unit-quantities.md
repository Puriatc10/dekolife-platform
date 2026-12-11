# DEC-104 — Quantities are whole units in v1; fractional units arrive later as scaled integers

| | |
|---|---|
| **Question** | `CQ-COM-004` — Do any products need fractional quantities (metre, m², weight), and at what precision? |
| **Ambiguity** | `AMB-STK-004` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** فعلاً فقط واحد کامل؛ متر/مترمربع بعداً با عدد صحیح مقیاس‌دار.

**English.** Cart, order, reservation and stock quantities are positive integers in v1. Fractional metres, m² or weight are refused rather than rounded. A later unit design uses scaled integers with a per-product precision supplied by the developer; floats are forbidden at every layer.

## What the code must do

1. Quantity columns are `BIGINT` positive integers; validation rejects decimals and zero.
2. Line totals are `quantity × unit_price` in integer Toman with no fractional intermediate.
3. Enabling a fractional product requires a new record and a migration, not a runtime flag.

## Alternatives rejected

- Introduce scaled integers now — covers decoration goods, but needs unit and rounding rules first.
- Float quantities — fastest, but rounding becomes unreproducible across cart, stock and refund.

## If this is wrong

Mixing integer stock with decimal quantities silently loses precision in availability, line totals and refunds.

## Reversal

Scaled-integer migration with a backfill (`quantity × scale`) and boundary tests; additive, not destructive.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-004`; ambiguity row `AMB-STK-004`; answers given by the developer on 2026-12-10 in three batches of five.