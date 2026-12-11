# ADR-0014: Treat payment callbacks as untrusted hints and capture once

- **Status:** Accepted (agent decision, pending owner review)
- **Date:** 2026-12-08
- **Deciders:** Architecture owner; Payments/Finance backend owners; security and QA reviewers
- **Related:** REQ-PAY-001, REQ-PAY-003/004, REQ-PAY-007, REQ-PAY-011/012/014/015; AMB-PAY-003…005, AMB-FIN-001; ADR-0004, ADR-0008, ADR-0012, ADR-0013

## Context

ADR-0008 isolates each bank behind `GatewayDriver` and stores the selected gateway on the payment. A browser return or server callback is outside the trust boundary: query parameters, form fields, status labels, amount and order id can all be forged, replayed, duplicated or delivered late. A successful bank debit can also occur when the buyer never returns to the shop.

Correctness requires two different facts to be represented separately:

1. **Money fact:** the gateway verified a captured amount and gateway reference.
2. **Application fact:** that capture was applied once to the expected live order.

A late capture, amount mismatch or unknown reference may be real money without being applicable to an order. Treating either fact as the other causes overselling, double-credit or invisible customer funds.

## Decision

### 1. Immutable payment intent context

Before redirecting the buyer, Payments persists:

- unique internal `reference` and `public_id`;
- `order_id`, payer, expected `amount` (integer Toman), `currency='IRT'` and expiry;
- `gateway_id`, where that id identifies one configured merchant account, not just a driver class;
- driver key/mode, fee terms in force, and the gateway `authority`/session token once returned;
- `idempotency_key`, status `initiated`/`pending`, and `application_status='unapplied'`.

The driver sends the internal reference and expected amount to the gateway. The callback route uses the stored driver on the payment, so disabling a gateway for new checkouts does not prevent verification/refund of an in-flight payment. Route parameters never select an arbitrary driver class or replace the payment's expected amount/order.

Database uniqueness includes `pay_payments.reference`, `(gateway_id, authority)` when authority is present, `(gateway_id, gateway_reference)` when the gateway reference is present, and a generated `applied_order_key` equal to `order_id` only when `application_status='applied'`. The last key prevents two different successful gateway transactions from funding one parent order in the single-payment phase.

### 1a. Composite payments: one intent, more than one leg

DEC-114 lets a checkout spend wallet balance first and capture the remainder through one gateway. That is **one payment intent with two legs**, and the two legs are not interchangeable:

| | Wallet leg | Gateway leg |
|---|---|---|
| Evidence | Internal ledger posting, deterministic reference `wallet:{order_id}:apply` | Server-to-server `verify` result, `gateway_reference` |
| Amount | `pay_payment_legs.amount`, part of the order's paid total | `verified_amount` / `captured_amount` on `pay_payments` |
| Reversal | Compensating ledger posting `wallet:{order_id}:release` from the order command (ADR-0013 §6) | `pay_refunds` instruction through the driver |
| Who may touch it | Orders/Finance ledger service | Payments only |

`verified_amount` and every refund instruction cover the **gateway leg only**. A refund handler that treats `captured_amount` as "everything the buyer paid" will either refund the wallet leg twice (once as a gateway refund for an amount that never reached the gateway, once as the ledger release) or strand the debit when the order dies before the bank approves. `0 <= refunded_amount <= captured_amount` is therefore a gateway-leg invariant, and the wallet leg has its own pairing invariant: one `apply` posting, at most one `release` posting.

### 2. Callback ingress and evidence

1. Accept only the driver's configured callback method(s), content type and required fields. Apply gateway-specific signature/HMAC and source-IP verification where supported. This is an ingress control, not a substitute for server verification.
2. Persist a `pay_callbacks` receipt before calling the provider: gateway, candidate payment if resolvable, provider event id if present, received time, request id, source classification, redacted headers/body/query and a SHA-256 `payload_hash` over the exact received bytes.
3. Redact PAN/CVC, full IBAN, credentials, access tokens, secrets and OTP-like fields before persistence or logging. “Raw callback for audit” means the raw shape with sensitive values redacted, never secrets in plaintext.
4. Resolve a candidate using the internal reference/authority, then call `GatewayDriver::verify` server-to-server with the stored authority and intent context. Callback `status`, `amount`, `order_id`, card data and success URLs are never authoritative.
5. Keep provider calls outside database row locks/transactions. Store the redacted verification response and outcome on the callback/payment attempt. The `PaymentCaptureVerified` event's outbox row is written in the **same transaction** that finalises this receipt (see `../architecture/commerce-domain-events.md` §1), which is why that event may be emitted for money that is never applied to an order.

`UNIQUE(gateway_id, provider_event_id)` deduplicates providers that supply event ids. For providers without one, `payload_hash` identifies exact byte-for-byte repeats but is only an optimisation: reordered form fields and a second browser return may differ. The payment lock and unique gateway/application references below are the correctness mechanism, not the hash.

### 3. Server-side verification checks

A `PaymentResult` is eligible for capture only when the driver confirms all of the following from the gateway's server-side response:

- the verified merchant/order reference equals the payment's stored internal `reference` (or the authority resolves cryptographically to that same intent);
- verified amount equals the stored expected `amount`, as integer Toman after the driver's explicit Rial→Toman boundary conversion;
- currency and merchant account match;
- status is a final successful capture, not an authorisation, pending message or browser-declared success;
- `gateway_reference` is non-empty and either already bound to this same payment or unused.

A driver must distinguish `captured`, `pending`, `failed`, transport-unknown and malformed/untrusted results. Timeout or 5xx leaves the payment `pending` for retry; it never becomes `failed` merely because the shop did not receive an answer.

### 4. Atomic capture application

After successful verification, one application command locks the payment, then parent order, coupon, stock rows and reservations in ADR-0013 order:

1. If this capture was already applied, return the original result. A repeated callback is acknowledged without another order transition, stock movement, coupon redemption, outbox event or ledger posting.
2. Bind `gateway_reference` write-once. A different reference on an already-bound payment, or a reference belonging to another payment, creates a reconciliation exception and is not applied.
3. Re-check verified amount/order/currency against stored values. A mismatch follows §6 and never enters O-02.
4. Persist the money fact (`captured_amount`, `verified_amount`, `paid_at`, redacted evidence and gateway fee snapshot).
5. If the parent is live and reservations are valid, apply ADR-0013 commit, O-02/S-02, payment allocations and Finance posting `pay:{payment_id}:capture` in the same transaction. Set `application_status='applied'` and emit `OrderPaid` once.
6. If the parent/reservations have expired or the applied-order uniqueness guard fails, retain the money fact but set `application_status='late_capture'`, emit no `OrderPaid`, and follow §7.

The callback receipt is marked `applied`, `duplicate`, `quarantined` or `retryable` with a stable result. Provider-specific acknowledgement responses come from this stored outcome; duplicate requests receive the same semantic answer as the first fully processed request. A process crash before the final receipt update leaves an unprocessed receipt that reconciliation can safely retry.

### 5. Replay protection and double callbacks

Protection is layered:

- signature/IP checks reject forged ingress where the provider supports them;
- provider event uniqueness removes exact event replays;
- payment row locking serialises double callbacks and parallel browser/server returns;
- write-once gateway reference and `UNIQUE(gateway_id, gateway_reference)` stop reference reuse;
- `application_status` plus the unique applied-order key stops two captures funding one order;
- deterministic stock movement, coupon redemption, order transition, outbox and Finance references make every side effect idempotent independently.

A second callback for an already-applied capture returns success to stop provider retries, but performs no writes beyond the receipt's `duplicate` result. A callback currently being processed waits on the payment lock and then follows the same rule. Transport failures return the driver-specific retryable response; they are never acknowledged as captured.

### 6. Amount or order mismatch

If server verification reports real captured money but the amount, internal order reference, currency or merchant account differs from the stored intent:

- set payment `status='mismatch'`, store `verified_amount` and the actual verified reference, and create a high-priority `pay_reconciliation_items` exception;
- do not emit `OrderPaid`, commit stock, redeem a coupon, issue an invoice or credit a wallet;
- create an idempotent refund instruction for the **verified actual amount** to the original payment method when the driver supports safe refunds; otherwise mark `pending_manual` and alert Finance;
- never “correct” the order total to the gateway amount, apply a partial payment silently, or trust a callback explanation.

Refund success/failure is recorded separately from the mismatch. Operations sees both the expected and verified Toman amounts, never just a generic failed payment.

### 7. Capture after reservation/order expiry

A verified capture after the order or reservation deadline remains evidence of money received. The handler stores `captured_amount` and `gateway_reference`, marks `application_status='late_capture'`, and creates a refund instruction **for the verified gateway amount** plus a Finance alert. It does not reopen the order, recreate stock, redeem a coupon or make the buyer's order page say paid. The wallet leg of a composite payment is not refunded here: it is released by the order-expiry command under its own deterministic reference (ADR-0013 §6), and a refund that also covered it would pay the buyer twice.

The default proposed for AMB-PAY-005 is automatic refund to the original gateway, with `pending_manual` when unsupported or failed. The buyer receives “payment received after the order expired; refund initiated”, not a success message. Any owner-approved alternative recovery flow must be a separate admin action with fresh stock/price checks and an audit trail; it is never an automatic callback path.

### 8. Buyer closes the browser before returning

Order completion never depends on the buyer's browser session:

- the return page only reads payment status and may trigger the same verification command; polling itself never marks a payment captured;
- `payments:verify-pending` runs every five minutes, selects pending payments with stored authority older than two minutes, and calls server-side verify with bounded backoff;
- nightly statement reconciliation and an hourly stale-payment sweep provide additional recovery;
- after the configured attempts, payment remains `pending_unknown` and raises an operations alert rather than being guessed failed or successful;
- reservation expiry still proceeds independently. A later discovery of money follows §7.

The status page offers “check again” and support reference, but closing it cannot strand an otherwise verifiable successful payment.

### 9. Reconciliation of unknown and divergent payments

Reconciliation matches by `(gateway_id, gateway_reference)` first and amount/currency second as a validation, never by amount alone:

| Case | Required action |
|---|---|
| Gateway reference exists here and on statement | Compare verified status, amount, fee and date; divergences become exception rows. |
| Statement/verified reference is unknown here | Create `pay_reconciliation_items(type='unknown_gateway_payment', status='open')` with redacted evidence. Do not create an order or guess a buyer from amount/mobile/time. |
| Payment exists here but not on statement | Keep/retry server verification; create `missing_at_gateway` only within the provider's declared settlement window. |
| Same reference points to two local payments | Quarantine both application attempts, alert Finance, and allow no order capture until resolved. |
| Unknown item is manually identified | Finance performs a fresh server verify, records the exact payment link and reason, and uses the same idempotent capture/refund commands. Money-affecting manual action follows the configured second-approval rule. |

Unknown items remain open until linked/refunded/dismissed with a reason and actor. A statement line by itself never marks an order paid. Reconciliation jobs are idempotent on `(gateway_id, gateway_reference, exception_type)` and produce the failed/returned/mismatch report required by appendix 13 clause 6.

### 10. Gateway fee evidence

At intent creation, Payments snapshots the configured fee basis points and fixed Toman fee. At capture it stores `gateway_fee_amount` using actual verified fee evidence when available, otherwise the snapshotted terms through `Money`; historical fees are never recomputed after a tariff edit. If a later statement reports a different fee, reconciliation records an adjustment issue rather than rewriting the original capture. Allocation of that fee to platform, buyer or supplier is a commercial rule pending AMB-PAY-004, not a callback concern.

## Adversarial review — 2026-12-11

The callback design was attacked with forged payloads, replays, duplicates, late delivery, parallel return/callback/sweep, and composite wallet+gateway payments. It held on the gateway path: every authority decision is a server-side `verify`, the payment lock serialises double callbacks, `applied_order_key` stops two captures funding one order, and the two legal capture/expiry outcomes are exhaustive. Two gaps were fixed:

| ID | Severity | Attack scenario | Resolution |
|---|---|---|---|
| `RV-10` | Medium | Buyer pays 40 % from the wallet and the rest through the gateway, then the order expires. A refund helper written against `captured_amount` treats the whole paid total as gateway money: the buyer gets the wallet share back twice, or the wallet share never comes back because the refund path "already handled the payment". | New §1a: one intent, two legs with different evidence, reversal and ownership; refunds and `refunded_amount` cover the gateway leg only; §7 states the wallet leg is released by the expiry command. |
| `RV-15` | Low | `PaymentCaptureVerified` is emitted "even if not applicable", but the event contract requires an outbox row in the same transaction as the state change — so the event had no transactional home and a crash between verify and receipt could lose it. | §2.5 names the transaction: the receipt finalisation. |

Rejected as not-a-finding: "the callback says success but the buyer never returned" (server verify, §8), "two callbacks arriving in parallel" (payment lock, §5), "replaying a capture after a refund" (`application_status='applied'` short-circuits before any write, §4.1), and "matching an unknown statement line by amount" (forbidden in §9).

## Consequences

**Positive**

- Forged/replayed callback parameters cannot capture an order or move stock and money twice.
- Real money is preserved and made visible even when it cannot be applied to an order.
- Browser abandonment, double delivery and scheduler races degrade into retry or refund, not silent loss.
- Unknown payments have an explicit, auditable queue and no risky amount-based auto-matching.
- Every driver inherits the same contract-testable safety behaviour.

**Negative**

- Every driver must implement robust pending/timeout semantics and reference mapping; a thin redirect-only adapter is insufficient.
- Late/mismatched capture can create refunds and manual Finance workload.
- Callback evidence needs disciplined redaction and retention, increasing implementation and review effort.
- A pending sweep requires gateway authority to remain usable after the buyer leaves and after gateway deactivation for new payments.

**Neutral**

- Payment capture and order application are separate states even though the happy path commits them together.
- Reconciliation is a daily operational process as well as an automated job.

## Alternatives considered

| Alternative | Why it lost |
|---|---|
| Trust signed callback fields without server verify | Not all providers sign callbacks; a signature does not prove the expected amount/order in every flow. Server verification is uniform. |
| Deduplicate only on callback body hash | Reordered fields and separate browser/server returns bypass it; unique business references and locks are required. |
| Mark any callback after expiry as failed | Loses evidence of real customer money and prevents correct refund/reconciliation. |
| Accept late payment and recreate the order | Can oversell released stock and silently change price/shipping/coupon terms. |
| Apply the smaller of expected and paid amounts | Creates an unauthorised partial payment and breaks totals; mismatches are quarantined/refunded. |
| Match unknown statement lines by amount and time | Different buyers can pay identical amounts; false attribution is worse than a manual queue. |
| Require the browser return for completion | Closing the browser would strand paid orders and reservations indefinitely. |

## References

- Contract page 5 / appendix 1 clause 5; page 8 / appendix 5 clause 15; page 11 / appendix 12 clause 13; page 11 / appendix 13 clauses 2, 6–7.
- `docs/requirements/functional-requirements.md` REQ-PAY-003/004/007/011/012/014/015.
- ADR-0004 (integer Toman and idempotent ledger references), ADR-0008 (gateway adapter and stored driver), ADR-0013 (capture/expiry lock race); `docs/architecture/integrations.md` §2, `docs/architecture/background-jobs.md` §2–§5.
