# DEC-112 — Verified money arriving after expiry is refunded; the order is never restored

| | |
|---|---|
| **Question** | `CQ-COM-024` — If verified money arrives after the stock/order reservation expired, is the order restored or refunded? |
| **Ambiguity** | `AMB-PAY-005` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** همیشه به درگاه اصلی برگردانده شود؛ سفارش بازگشایی یا رزرو مجدد نشود.

**English.** A server-verified capture after expiry records the money and gateway reference, creates a reconciliation item and refunds the verified amount to the original gateway. The order stays expired; no stock, coupon or reward is reapplied. Unsupported or failed refunds enter `pending_manual` with an alert.

## What the code must do

1. The callback guard checks the hold/order deadline inside the payment transaction.
2. A late capture never emits an order-state transition.
3. Refund uses the same idempotent reference model as any other refund.

## Alternatives rejected

- Restore and re-reserve — happier buyer, risk of overselling released stock.
- Leave it for manual finance review — safest for money, buyer waits with no answer.

## If this is wrong

Restoring can oversell and silently change price or shipping terms; ignoring capture strands customer money.

## Reversal

Add an admin-only fresh-quote and stock-check command; do not relax the callback guard.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-024`; ambiguity row `AMB-PAY-005`; answers given by the developer on 2026-12-10 in three batches of five.