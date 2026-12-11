# DEC-106 — Staged paid cancellation: direct before acceptance, stop until dispatch, complaint and held payout up to one week after dispatch

| | |
|---|---|
| **Question** | `CQ-COM-009` — After payment, who may cancel, in what window, and where is the money returned? |
| **Ambiguity** | `AMB-ORD-011` |
| **Date** | 2026-12-10 |
| **Amended** | 2026-12-11 — contract conformance; the "24 hours from payment" stop window is withdrawn (see `## Correction`) |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** قبل از پذیرش: خریدار مستقیم؛ از پذیرش تا ارسال: درخواست توقف بدون مهلت ۲۴ساعته و با تأیید فروشنده؛ تا یک هفته پس از ارسال: ثبت شکایت و توقف آماده‌سازی، و پرداخت به فروشنده تا تعیین تکلیف متوقف می‌ماند؛ فروشنده/ادمین تا قبل از ارسال با دلیل؛ پول به درگاه اصلی، در غیر این صورت کیف پول؛ رد فروشنده → شبا.

**English.** The buyer cancels directly before the seller accepts. From acceptance until dispatch there is **no clock-based stop window**: the buyer may request a stop at any time while the sub-order has not shipped, and the seller's decision (approve → cancel and refund; reject → resume the recorded prior state) governs. After dispatch the buyer may still **complain and freeze preparation up to one week after the shipment event** (appendix 4 clause 15; appendix 5 clause 32), and supplier payout stays held until the matter is resolved; with the supplier's confirmation the order is cancelled and the money returns to the buyer (appendix 4 clause 16). The seller or an admin may cancel before dispatch with a recorded reason. Paid cancellation enters `refund_pending` and reaches `cancelled` only after the required refund outcome. Refunds go to the original gateway where supported, otherwise the wallet with a SHEBA option; a seller rejection refunds to registered SHEBA. No cancellation fee. After the complaint window closes, shipped goods go through returns.

## Correction — why the 24-hour window was withdrawn (2026-12-11)

The first version of this record read: *"After acceptance a stop request inside 24 hours of payment needs seller approval."* No clause fixes a 24-hour clock, and three clauses fix a different one:

- `page 7 / پیوست ۴ بند ۱۵` — «امکان ثبت شکایت و توقف مراحل آماده‌سازی سفارش **تا یک هفته پس از ارسال بار** فراهم است و پرداخت به عرضه‌کننده **تا تعیین تکلیف متوقف می‌ماند**».
- `page 8 / پیوست ۵ بند ۳۲` — «امکان ثبت شکایت و ایجاد توقف در آماده‌سازی سفارش **حتی یک هفته پس از ارسال بار** و توقف پرداخت تا تعیین تکلیف».
- `page 7 / پیوست ۴ بند ۱۶` — the stop control exists «پس از صدور فاکتور و پرداخت **تا مدت معین**»; with «تأیید تولیدکننده یا عرضه‌کننده» the order is cancelled and the money returned. The period is governed by the one-week-after-dispatch rule of clause 15, not by a payment clock.

A 24-hour-from-payment timer therefore **shortened a contractual right** in both windows the client actually wrote down: it refused a stop the buyer is entitled to make on day 3 of a pre-dispatch wait, and it excluded the whole post-dispatch week in which clause 15 lets a complaint freeze payout. This is a factual correction to a record, not a reversal of a business decision, so it is amended in place rather than superseded.

The one number this record still owns sits *inside* the contract window: the complaint/stop window is the configured 7 × 24 h from `shipped_at` (DEC-116 B1, `REQ-ORD-010`), measured from the shipment event because the clause says «ارسال» and the platform does not reliably know the receipt date (`AMB-ORD-001`).

## What the code must do

1. Stop window before dispatch: **open from payment until the `shipped` event, with no timer**. The only gates are the sub-order's own status and a caller-supplied reason. No configuration key may re-introduce a payment-relative deadline.
2. Complaint/stop after dispatch: **≤ 7 days from `shipped_at`** (config default 7 × 24 h, admin-configurable), compared in UTC against the stored shipment timestamp. After it closes the only route is an admin goodwill ticket, never an automatic hold.
3. An open complaint or stop **holds supplier payout for that sub-order only** (DEC-116 B2): it blocks preparation, shipment, completion and settlement release, and never touches a sibling sub-order or the buyer's other money.
4. Post-shipment cancellation is reachable: with supplier confirmation inside the window the sub-order cancels and refunds. The state path must exist — `ADR-0012` today forbids `shipped → cancelled` and offers only the pre-dispatch F-04 path; its 2026-12-11 review adds F-08 (`shipped → stop_requested → refund_pending → cancelled`), and the feature must not ship as "supported" until that row is implemented.
5. Actor, window and destination checks are server policies, never UI state; a hidden button is not a guard.
6. `refund_pending` blocks completion and settlement but not the refund itself.
7. Restock and coupon release happen exactly once per cancellation, keyed by the cancellation id.

## Alternatives rejected

- Keep the 24-hour payment clock — internal convenience; contradicts the only timing rules the contract states and cannot survive a clause-by-clause sign-off.
- Cancel pre-dispatch without seller approval — easy for buyers, sellers absorb preparation cost.
- Let the complaint stop expire by itself without a payout decision — turns a held payout into an interest-free loan (AMB-ORD-002).
- Admin-only cancellation — full control, slow and ticket-heavy.
- Cancellation with a fee — deterrent, needs a rate nobody has defined.

## If this is wrong

A payment-relative stop timer silently deletes contractual rights on both sides of dispatch: buyers lose the pre-dispatch stop and the post-dispatch week, and suppliers are paid out while a valid complaint is open. Either failure is a clause-level non-conformance, not a usability defect.

## Reversal

Change window/actor/destination policy for new orders; existing refund rows are never edited. The 7-day post-dispatch window is one configuration key; the pre-dispatch window is the sub-order status, so it has no value to reverse.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-009`; ambiguity row `AMB-ORD-011`; contract `page 7 / پیوست ۴ بند ۱۵–۱۶`, `page 8 / پیوست ۵ بند ۳۲`; answers given by the developer on 2026-12-10 in three batches of five, corrected on 2026-12-11 against the contract text.