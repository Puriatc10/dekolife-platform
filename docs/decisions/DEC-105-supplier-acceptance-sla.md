# DEC-105 — Supplier acceptance is mandatory per sub-order, with a deadline that cancels only that child

| | |
|---|---|
| **Question** | `CQ-COM-005` — Must each supplier explicitly accept before preparation, and what happens if it does not respond? |
| **Ambiguity** | `AMB-ORD-008` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** پذیرش الزامی؛ بعد از مهلت تنظیمی ادمین فقط همان زیرسفارش با بازگشت پول لغو شود.

**English.** A sub-order waits in `awaiting_acceptance` until the seller accepts. After an admin-configured deadline it is cancelled through the paid-refund path. Siblings and the parent continue independently; the parent never hangs because one seller is silent.

## What the code must do

1. New transition `awaiting_confirmation → confirmed|preparing`, using the state names fixed by `ADR-0012` §1 — **not** a child state called `paid`/`awaiting_acceptance`, because `paid` is a payment fact and the parent's projection. The deadline is configuration **snapshotted per sub-order** (`accept_deadline_at`), so an admin edit cannot move the deadline of a sub-order already waiting.
2. Deadline breach cancels one child, enters `refund_pending`, and emits its own event. The breach is a `system`-initiated transition, so the allowlist must name `system` as an actor for it (`ADR-0012` F-04 currently lists buyer/supplier/admin only).
3. No transition may cancel a sibling or the parent as a side effect.

## Alternatives rejected

- No acceptance step — faster, but more post-payment cancellations.
- Cancel the whole parent on silence — strict, but one slow seller destroys an unrelated basket.

## If this is wrong

Without an explicit acceptance state, delay measurement and cancellation rights start from an event that never happened.

## Reversal

Remove the state from the allowlist and project `paid` straight to `preparing`; historical sub-orders keep their rows.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-005`; ambiguity row `AMB-ORD-008`; answers given by the developer on 2026-12-10 in three batches of five.