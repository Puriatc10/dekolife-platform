# DEC-109 — Coupon funding is explicit and snapshotted; pro-rata allocation with the residual on the largest line

| | |
|---|---|
| **Question** | `CQ-COM-019` — Is a coupon seller- or platform-funded, what is its base, and how is it split across sellers? |
| **Ambiguity** | `AMB-PRM-003` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** کوپن فروشنده فقط روی سطرهای خودش و با هزینه خودش؛ کوپن ادمین با هزینه پلتفرم؛ تقسیم به نسبت مبلغ و باقیمانده گِرد به بزرگ‌ترین سطر.

**English.** A seller-created coupon applies only to that seller's eligible lines and is seller-funded. An admin coupon is platform-funded unless configured otherwise. Minimum/threshold and percentage base are evaluated after earlier discounts and before the coupon step, excluding shipping and tax. Allocation across eligible lines is pro rata in integer Toman with the rounding residual on the largest line, and funding is stored per sub-order and per item.

## What the code must do

1. Coupon rows carry `funding_party` (`seller|platform`), basis and threshold.
2. Allocation rows sum exactly to the coupon amount; a mismatch is a hard failure, not a rounding note.
3. Refunds use the stored allocation, never a recomputation.

## Alternatives rejected

- All coupons platform-funded — simple, but the platform pays for seller promotions.
- All coupons seller-funded — platform-safe, but sellers reject admin campaigns.
- Split evenly across sellers — simple, unfair on unequal amounts.

## If this is wrong

Wrong allocation charges one seller for another's promotion and makes partial refunds uncomputable.

## Reversal

New funding/allocation strategy for future orders; old items keep snapshots and reverse against them.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-019`; ambiguity row `AMB-PRM-003`; answers given by the developer on 2026-12-10 in three batches of five.