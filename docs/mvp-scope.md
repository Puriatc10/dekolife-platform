# MVP scope — six-week vertical slice

| | |
|---|---|
| **Purpose / audience** | Lean build and client scope; delivery, Backend, QA and Reviewer. |
| **Status** | Proposal, not a waiver. Phase 2 requires a written addendum under ماده ۸/۱۵. |
| **Source** | [Contract matrix](contract/contract-requirements-matrix.md), [ADR-0012](adr/ADR-0012-order-state-machine.md)…[0014](adr/ADR-0014-payment-callback-idempotency.md), DEC-101…116 and their reviews. |

**MVP:** register → browse role/level prices → cart → full payment via **one** gateway → supplier confirms/ships → buyer sees status. Include marketer link/QR attribution and one pending commission record per paid attributed supplier sub-order; amount-based points with 4%/5% next-invoice tiers; basic admin; installable PWA. Everything else is deferred except the reservation module, which belongs to another contract.

## 1. Every contract-appendix item

`1–4` denotes inclusive clauses; appendix 3 roles are `S1…S5`, children `S1.1`, etc. Compound clauses may split. **Every matrix item or item part not named MVP or Dropped is Phase 2, not implemented, for its row's reason; “remainder” is a complete mapping.** This covers all 211 matrix rows. Dropped means outside this contract, never waived.

| Source | MVP — items and reason | Phase 2, not implemented — items and reason | Dropped |
|---|---|---|---|
| p5 / appendix 1 | **1–4, 5 (one gateway), 6–10** — web/PWA foundation, basic admin and one full-payment driver. | **5 (remainder)** — more drivers and split payment are not core. | — |
| p5 / appendix 2 | **1–4, 6–8, 11 (core buyer flows only)** — register, browse, buy and see status. | **5, 9, 10, 12 + remainder** — merchandising, reviews, wallet and CMS. | — |
| pp5–6 / appendix 3 | **S1, S1.1 (cart), S1.5 (profile), S1.7–8; S2, S2.4, S2.6; S3, S3.1, S3.2 (cart/purchases), S3.4 (profile); S4, S4.1 (core panel); S5, S5.1 (basic admin)** — permissions used by the flow. | **Remainder** — publishing, messaging, settlement, visits, tenders and reports. | — |
| pp6–7 / appendix 4 | **1 (amount only), 5, 20, 22 (commission disable)** — persistent points, 1–99→4%, 100–200→5%, admin control. | **Remainder** — other coefficients, rewards, >200 rule, complaints and penalties. | — |
| pp7–9 / appendix 5 | **1, 3 (unique mobile), 16 (tier calculation/display), 18 (consumer price + commission), 25, 27, 29 (own-data scope), 40 (manual method/waybill), 42** — attributed web/PWA purchase. | **Remainder** — community, field-ops, finance, notifications and promotions. | **Reservation note** — separate contract no. 2. |
| p9 / appendix 6 | **3 (one admin-set % of discounted goods excluding shipping + pending record)** — evidence only; no payout. | **Remainder** — visits, photos, plans A–D, salaries and edit windows. | — |
| p9 / appendix 7 | **1, 2 (read-only orders/payments/refunds), 3 (sales list), 4, 9 (core settings)** — basic operations. | **Remainder** — CMS, tickets, manual finance, messaging and Excel. | — |
| pp9–10 / appendix 8 | **2 (iOS via PWA), 4 (MVP data), 5–6 (PWA identity)** — install the same app. | **1, 3, 7–8 + native/full-sync remainders** — native clients, push and stores. | — |
| p10 / appendix 9 | **3–4, 6 (core handover)** — security, initial catalog and admin walkthrough. | **Remainder** — SEO/performance campaigns, branding, extended training. | — |
| p10 / appendix 10 | **1–4 (MVP acceptance), 6 (source + concise docs)** — pilot, test, fix, hand over. | **Remainder** — 29 sessions and full video programme. | — |
| pp10–11 / appendix 11 | **1, 11 (core responsive panel), 15 (waybill/shipped record)** — stock/price/order/shipping work. | **Remainder** — reports, showcases, auctions, cancellation, compensation, accounting. | — |
| p11 / appendix 12 | **1, 5 (search + ordinary shipping), 12 (manual shipping choice)** — consumer purchase. | **Remainder** — intermediaries, vouchers, volume rules, deposits, returns, favourites. | — |
| p11 / appendix 13 | **6 (exception record + refund/fallback), 7 (one gateway + log)** — money safety/evidence. | **Remainder** — settlement, wallets, bank exports, reconciliation, extra drivers. | — |
| p11 / appendix 14 | — | **1–2** — location capture, live tracking and route analysis. | — |

Native mobile and the other eleven gateways are **Phase 2, not implemented**, not dropped.

## 2. Smallest Phase-3 design subset

Retain only: server-priced integer-Toman snapshots (ignore client amounts); atomic all-or-nothing stock holds with sorted locks and 20-minute expiry; one server-verified exact-amount gateway capture with unique references and idempotent replay; no order effect on failure/expiry, with verified late/mismatched money refunded once to the original gateway or queued `pending_manual`. Successful capture writes points, commission and its payment posting once; refunds use separate idempotent postings. No outbox framework.

| Design | MVP | Phase 2, not implemented |
|---|---|---|
| ADR-0012 | O-01…05, S-01…08, ownership guards, simple projection/history through `shipped`; manual confirmation without deadline. | S-09…10, F-01…08, delivery/completion, paid cancellation, complaints, returns, deposits, drift operations. |
| ADR-0013 | §§1–6 reduced to cart/stock/order/payment: re-quote, whole units, locks, hold/commit/release, `on_hand >= reserved`, capture/expiry race tests. | Coupon/wallet legs, payment links, warehouse splitting, paid-cancellation restock. |
| ADR-0014 | §§1–8 for one driver: stored intent, redacted receipt, verify, exact capture, replay no-op, pending verification, late/mismatch refund. | §1a wallet, §9 statements, §10 fees, extra drivers/composite recovery. |
| DEC-101 | 20-minute gateway hold; idempotent expiry. | 24-hour payment-link hold. |
| DEC-102 | Reprice, all-or-nothing checkout, changed-quote acknowledgement. | None. |
| DEC-103 | Refuse stock below holds. | Audited cancellation/rebalancing UI. |
| DEC-104 | Positive whole units. | Fractional scaled units. |
| DEC-105 | Manual supplier confirmation. | SLA, deadline snapshot, automatic child refund. |
| DEC-106 / DEC-107 | None; no paid stop or partial fulfilment. | Entire cancellation, complaint, destination and partial workflows. |
| DEC-108 | Base → role price → 4%/5% tier; integer snapshot; never negative. | Volume, campaign, coupon, first-invoice, wallet rewards. |
| DEC-109 / DEC-110 | None; no coupons. | Entire coupon design. |
| DEC-111 | No surcharge; capture the server total. | Fee snapshots, allocation, payable/profit reporting. |
| DEC-112 | Late/mismatch original-gateway refund; never reopen. | Admin fresh-quote recovery. |
| DEC-113 | Exact full payment only. | Deposit/balance/on-site collection; OCO-03 stays open. |
| DEC-114 | One gateway only; OCO-01/02 stay open. | Wallet, split gateway, other eleven drivers. |
| DEC-115 | None. | Entire supplementary-invoice workflow. |
| DEC-116 | B6 manual waybill; B7 one flat shipping rule; B8 per-seller sum; B11 accrue on paid invoice; B13 exact-reference quarantine; B15 one driver; B16 final prices/tax 0. | B1–5, B9–10, B12, B14 and completion, vesting/clawback, weight/free-shipping, manual-assignment and eleven-driver remainders. |

**Review findings:** MVP keeps RV-03/RV-08 lock ordering and RV-12's refund-uniqueness idea for late/mismatch refunds. **Phase 2, not implemented:** RV-01, RV-02 (paid stop); RV-04, RV-10, RV-11, RV-14 (wallet); RV-05, RV-07, RV-17 (SLA/delivery/projection operations); RV-09, RV-22 (coupons); RV-12 cancellation path; RV-13 (SHEBA); RV-15, RV-16 (event/cancellation payloads). RV-06 and RV-18…21 are absent from the current review docs.

## 3. Six-week build plan

One commit per work item with tests; stop/report each week. Architect guards scope, Backend builds, QA demos, Reviewer checks money and authorization.

| Week | Demoable result |
|---|---|
| 1 | OTP-test registration/login, five scoped roles, admin 2FA/approval; store registration through marketer link/QR preserves attribution. |
| 2 | Supplier/admin imports/creates products, stock and consumer/store prices with audited changes; buyers see only their price; PWA installs and caches static assets, never quotes/API money data. |
| 3 | Server-priced cart/checkout applies a seeded 4%/5% tier once on the next invoice, reserves whole-unit stock atomically, rejects changed quotes and releases expired holds; last-unit race demo. |
| 4 | One sandbox/fake gateway pays in full; duplicate/forged/wrong-amount callbacks are safe; late money refunds once; capture creates points and each attributed sub-order commission once. |
| 5 | Supplier confirms/prepares/ships with waybill; buyer sees per-supplier status; marketer sees commission; admin manages users, catalog, orders, payments and exception refunds. |
| 6 | Client-server pilot passes complete UAT: happy path, PWA, access denial, failure/expiry/refund; fixes, backup/restore demo and concise handover. |

## 4. Telegram message to client (5 lines)

```text
سلام آقای داودی؛ MVP شامل ثبت‌نام، مشاهدهٔ قیمت بر اساس سطح، سبد خرید و پرداخت کامل با یک درگاه است.
تأمین‌کننده سفارش را می‌بیند و ارسال می‌کند، خریدار وضعیت را می‌بیند؛ لینک/QR بازاریاب با ثبت کمیسیون، امتیاز ساده و تخفیف ۴/۵٪ نیز شامل است.
مدیریت پایه و PWA در همین نسخه است و برنامهٔ پیشنهادی اجرا شش هفته است.
سایر قابلیت‌های پیوست‌ها حذف نمی‌شوند؛ آن‌ها را برای فاز ۲ برنامه‌ریزی می‌کنیم و در MVP پیاده‌سازی نمی‌کنیم.
انتقال موارد باقی‌مانده به فاز ۲ با الحاقیهٔ کتبی، مشخص‌کردن محدوده، زمان و هزینه و تأیید طرفین انجام می‌شود؛ لطفاً تأیید این محدوده را اعلام کنید.
```
