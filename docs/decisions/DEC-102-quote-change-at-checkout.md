# DEC-102 — A changed price or stock never silently clamps a cart: re-price, require acknowledgement, else reject the whole checkout

| | |
|---|---|
| **Question** | `CQ-COM-002` — If price or stock changes between browsing and placing the order, may the system reduce, drop or partially place lines? |
| **Ambiguity** | `AMB-STK-001` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** کل سفارش رد شود؛ قیمت دوباره محاسبه و تغییر قیمت باید تأیید شود.

**English.** No partial placement, ever. The server re-prices the quote; if any line is short on stock the entire checkout is rejected with per-line availability, and if the total changed the buyer must acknowledge the new quote hash before a second attempt.

## What the code must do

1. A checkout is all-or-nothing: one failing line means zero orders, zero holds, zero outbox events.
2. The quote carries a server-computed hash; a stale hash is refused with 409 and the new quote is shown.
3. The client never sends an amount; any client-supplied price is ignored and logged as tampering.

## Alternatives rejected

- Ask for acknowledgement then place the whole cart — same safety, one extra click.
- Drop unavailable lines and place the rest — faster buying, unintended partial orders.
- Apply the new price without acknowledgement — 'I saw a different price' complaints and cancellations.

## If this is wrong

Partial placement silently changes what the buyer paid for and breaks the parent/child totals every settlement and refund depends on.

## Reversal

Policy branch in the checkout orchestrator; historical orders are unaffected because they hold snapshots.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-002`; ambiguity row `AMB-STK-001`; answers given by the developer on 2026-12-10 in three batches of five.