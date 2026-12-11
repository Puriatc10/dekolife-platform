# DEC-114 — Wallet first, then one gateway for the remainder; the two-gateway transaction is an open contract obligation, not a settled decision

| | |
|---|---|
| **Question** | `CQ-COM-027` — Can wallet and gateway be combined, and can two gateways fund one checkout? |
| **Ambiguity** | `AMB-PAY-001` |
| **Date** | 2026-12-10 |
| **Revised** | 2026-12-11 — the two-gateway leg is reclassified from "deferred decision" to open contract obligation |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | Wallet leg: `Decided`. Two-gateway leg: `Open — contract obligation` [`OCO-01`](open-contract-obligations.md) |

## Decision

**Persian (as decided).** اول کیف پول، بعد یک درگاه فعال برای باقیمانده با ارجاع‌های اتمی. پرداخت دو درگاهی **تصمیم داخلی نیست**: قرارداد آن را الزام کرده و تا دریافت الحاقیه/ waiver کتبی، تعهد باز باقی می‌ماند.

**English.** A checkout may spend wallet balance first and then capture the remainder through one active gateway, in a single transaction with atomic ledger references. That part is decided and buildable now.

**The two-gateway leg is not decided.** Both gateway clauses require it in the same sentence as the wallet feature:

- `page 5 / پیوست ۱ بند ۵` — «پشتیبانی همزمان از ۱۲ درگاه پرداخت بانکی مجزا و **امکان استفاده همزمان از دو درگاه در یک تراکنش با انتخاب کاربر**».
- `page 11 / پیوست ۱۳ بند ۷` — «اتصال ۱۲ درگاه بانکی با **امکان انتخاب دو درگاه همزمان** و ثبت لاگ کامل تراکنش‌ها».

There is no internal reading that makes this optional: پیوست ۱ is a numbered appendix heading, and the deadline materials price an unexecuted clause inside a heading at 5 % of contract value (4,500,000 T, capped at 9,000,000 T — `docs/delivery/phases-and-milestones.md` R-03). Choosing not to build it is a **scope reduction that only the client can grant in writing**, through the addendum mechanism of `ماده ۸` and `ماده — جایگاه فیچرهای اضافه و الحاقیه‌ها`. This record therefore tracks `OCO-01` as an obligation with a delivery point instead of closing it as an answer.

## What the code must do

1. Wallet debit and gateway initiation are one unit of work; a gateway failure releases the wallet debit. Managed by `payments.wallet_leg_enabled`.
2. Each leg has its own ledger reference and appears in the transaction log; the wallet leg and the gateway leg are separate rows, never one blended amount.
3. Until `OCO-01` is delivered, `payments.split_gateway_enabled` is off and **no code path may initiate a second gateway leg for one payment**, and no UI copy may promise two-card payment.
4. The Payment module must keep the two-leg path cheap to switch on: `pay_payment_legs` with its own state, partial-success handling and compensating reversal, and a driver `multiLeg` capability — this is preparation, not delivery (`ADR-0008`).
5. Delivering `OCO-01` needs a partial-success policy for this order of outcomes: leg A captured, leg B failed → refund leg A (gateway where possible) and leave the order `awaiting_payment`; both captured but the sum overshoots the order total → refund the excess, never credit a wallet; leg B captured after the order expired → `ADR-0014` §7 late-capture path per leg. None of this may be inferred at implementation time.

## Alternatives rejected

- One method per payment — simplest and most auditable, leaves wallet balance unused; does not discharge the clause either.
- Recording the deferral as an answered question — what this record did until 2026-12-11: it converted a client-owned scope decision into an internal one and made the obligation invisible to the acceptance sign-off.
- Wallet + gateway + two gateways in one order all at once — maximum flexibility, but needs the partial-success and reversal design above before either leg ships.

## If this is wrong

A second leg without defined partial-success handling turns one payment into two unreconcilable money movements. Conversely, treating the clause as settled without a written waiver exposes every appendix-۱ heading to an individual non-conformance finding at acceptance.

## Reversal

Enable split payment as a new payment strategy with compensating reversal; historical payments keep one leg. Closing `OCO-01` without the feature requires a signed addendum or waiver filed with `docs/contract/scope-boundaries.md` §3.2.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-027`; ambiguity row `AMB-PAY-001`; contract `page 5 / پیوست ۱ بند ۵`, `page 11 / پیوست ۱۳ بند ۷`; answers given by the developer on 2026-12-10 in three batches of five, revised on 2026-12-11 against the contract text.