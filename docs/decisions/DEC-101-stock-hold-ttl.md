# DEC-101 — Stock hold TTL: 20 minutes for gateway checkout, 24 hours for an issued payment link

| | |
|---|---|
| **Question** | `CQ-COM-001` — How long may an unpaid order hold stock, and is a payment-link hold different? |
| **Ambiguity** | `AMB-STK-001` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** ۲۰ دقیقه برای درگاه، ۲۴ ساعت برای لینک پرداخت (هر دو در تنظیمات).

**English.** A checkout that starts a gateway payment takes a soft stock hold of 20 minutes. An explicitly issued payment link takes a 24-hour hold. Both values are configuration keys, not constants. Capture always re-checks the hold deadline under a row lock, so a late scheduler cannot allow a capture against an expired hold.

## What the code must do

1. `crt_*`/`stk_*` holds carry `expires_at`; the default is `+20 minutes` for `checkout_gateway` and `+24 hours` for `payment_link`.
2. Capture validates `expires_at > now()` inside the same transaction that commits the stock movement.
3. The expiry job releases holds in chunks and is idempotent; a released hold can never be re-revived by a late scheduler pass.
4. A capture that arrives after expiry follows DEC-103 (refund), never a silent re-reservation.

## Alternatives rejected

- 30 minutes for both — more payment time, more stock locked.
- 24 hours for both — buyer comfort, seller frustration.
- No hold at all, allocate only at payment — simplest, but oversell becomes likely.

## If this is wrong

Wrong TTL either locks stock for abandoned carts or releases it before a buyer can pay, producing oversell and cancellations.

## Reversal

Two configuration values; no migration. Existing holds keep the value they were created with.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-001`; ambiguity row `AMB-STK-001`; answers given by the developer on 2026-12-10 in three batches of five.