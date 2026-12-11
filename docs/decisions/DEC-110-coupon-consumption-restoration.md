# DEC-110 — Coupon usage counts only on verified payment; full pre-shipment cancellation restores a still-valid coupon

| | |
|---|---|
| **Question** | `CQ-COM-020` — When is coupon usage consumed, and is it restored after cancellation or return? |
| **Ambiguity** | `AMB-PRM-004` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** در تسویه رزرو می‌شود؛ با پرداخت تأییدشده مصرف حساب می‌شود؛ لغو کامل قبل از ارسال برمی‌گرداند اگر هنوز معتبر باشد؛ لغو جزئی برنمی‌گرداند.

**English.** Checkout reserves coupon capacity without incrementing usage. Verified payment converts the reservation to redeemed and increments the counter exactly once. Unpaid cancellation or expiry releases it. A full pre-shipment cancellation restores a redeemed coupon only if it is still inside its validity window; a partial cancellation or return does not restore it.

## What the code must do

1. `used_count` increments only in the captured-payment transaction; duplicate callbacks must not increment twice.
2. Counter transitions lock the coupon row.
3. Restoration is conditional on validity at the moment of restoral, not at the moment of redemption.

## Alternatives rejected

- Consume on placement — burns coupons on abandoned carts.
- Consume on payment and never restore — harsh, more complaints.
- Always restore on cancellation — can exceed the configured usage limit.

## If this is wrong

Early or duplicated consumption either breaks limits or burns buyers' coupons; later changes need counter reconciliation.

## Reversal

Change the restoration policy for new redemptions; redemption history stays append-only.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-020`; ambiguity row `AMB-PRM-004`; answers given by the developer on 2026-12-10 in three batches of five.