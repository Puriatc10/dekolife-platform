# DEC-106 — Staged paid cancellation: direct before acceptance, approval within 24 hours after, pre-shipment by seller/admin

| | |
|---|---|
| **Question** | `CQ-COM-009` — After payment, who may cancel, in what window, and where is the money returned? |
| **Ambiguity** | `AMB-ORD-011` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** قبل از پذیرش: خریدار مستقیم؛ بعد از پذیرش: توقف تا ۲۴ ساعت با تأیید فروشنده؛ فروشنده/ادمین تا قبل از ارسال با دلیل؛ پول به درگاه اصلی، در غیر این صورت کیف پول؛ رد فروشنده → شبا.

**English.** The buyer cancels directly before the seller accepts. After acceptance a stop request inside 24 hours of payment needs seller approval. Seller or admin may cancel pre-shipment with a recorded reason. Paid cancellation enters `refund_pending` and reaches `cancelled` only after the required refund outcome. Refunds go to the original gateway where supported, otherwise the wallet with a SHEBA option; a seller rejection refunds to registered SHEBA. No cancellation fee; shipped goods use returns.

## What the code must do

1. Actor/window checks are server policies, not UI state.
2. `refund_pending` blocks completion and settlement but not the refund itself.
3. Restock and coupon release happen exactly once per cancellation, keyed by the cancellation id.

## Alternatives rejected

- Cancel pre-shipment without seller approval — easy for buyers, sellers absorb preparation cost.
- Admin-only cancellation — full control, slow and ticket-heavy.
- Cancellation with a fee — deterrent, needs a rate nobody has defined.

## If this is wrong

An unrestricted cancel transition cannot represent approval, physical goods, partial allocations and asynchronous money return at once.

## Reversal

Change window/actor/destination policy for new orders; existing refund rows are never edited.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-009`; ambiguity row `AMB-ORD-011`; answers given by the developer on 2026-12-10 in three batches of five.