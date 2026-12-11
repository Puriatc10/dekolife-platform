# DEC-115 — Supplementary charges need a separate accepted invoice with an admin cap

| | |
|---|---|
| **Question** | `CQ-COM-031` — When may a seller add cost after the invoice, what cap applies, and must the buyer accept? |
| **Ambiguity** | `AMB-INV-002` |
| **Date** | 2026-12-10 |
| **Decided by** | `decided by: developer, delegated by client` |
| **Status** | `Decided` |

## Decision

**Persian (as decided).** فاکتور الحاقی جداگانه با ارجاع به اصلی؛ فقط با تأیید خریدار قابل پرداخت؛ سقف ادمین قبل از فعال‌سازی.

**English.** Extra seller cost creates a supplementary invoice referencing the original; the order and original invoice are immutable. It becomes payable only after buyer acknowledgement, and the feature cannot be enabled without an admin-configured cap and a stated reason per charge.

## What the code must do

1. Original order/invoice rows are append-only; a supplementary invoice carries `references_invoice_id`.
2. An unacknowledged supplementary invoice has no payable state and no capture path.
3. Above-cap charges are refused, not flagged.

## Alternatives rejected

- Supplementary invoice payable without acceptance — fast, creates unilateral buyer debt.
- Edit the original invoice — simplest, destroys the audit trail.
- Forbid extras entirely — safest, contradicts appendix 11 clause 17 and real shipping costs.

## If this is wrong

Auto-payable extras let a seller create debt; editing history destroys evidence in any dispute.

## Reversal

Set cap and eligibility through admin policy; changes affect only new supplementary invoices.

## Source

`docs/ambiguities/cart-orders-client-questions.md` → `CQ-COM-031`; ambiguity row `AMB-INV-002`; answers given by the developer on 2026-12-10 in three batches of five.