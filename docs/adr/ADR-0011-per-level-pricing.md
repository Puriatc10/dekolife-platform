# ADR-0011: One price row per product per user level, resolved from the active role

- **Status:** Accepted (agent decision, pending owner review)
- **Date:** 2026-12-06
- **Deciders:** Architecture owner; pricing owner; security reviewer
- **Related:** REQ-PRI-001, REQ-PRI-002, REQ-CAT-005, REQ-CAT-002; ADR-0004 (Money), ADR-0007 (roles), ADR-0010 (attributes)

## Context

پیوست ۷ بند ۴ requires «تعریف مبلغ محصول برای هر سطح کاربری به‌صورت مجزا» and پیوست ۳-۱ بند ۸
requires the storefront to show the store its own price and the wholesale price. The platform
has five levels (ADR-0007) and a user may hold several of them, with exactly one **active** per
session — the rule that stops a store+consumer account from seeing both price lists at once.

Two failure modes matter more than the storage shape:

1. **Leaking a partner price to a consumer.** If the API or the HTML ships every level's price
   and lets the page choose, one template mistake exposes wholesale prices. The contract's
   price advantage for stores is the product's core commercial asset.
2. **Showing a silent zero.** A missing row for a level must not become «۰ تومان» at checkout
   or on the page (REQ-PRI-002 acceptance 2).

## Decision

1. **Storage**: `pri_product_prices(product_id, role_code, amount, discount_percent)` with
   `amount` an integer Toman (`BIGINT`, ADR-0004) and `discount_percent` in whole percent
   converted to basis points for `Money::percentage()`. Unique on `(product_id, role_code)`.
   A new level is a new `role_code` row, not a schema change.
2. **One resolver**: `PriceResolver::for(Product, RoleCode)` returns the row for that role or
   falls back to the level configured in `config('pricing.default_role')` (consumer) and marks
   the result `fallback: true`. It never returns a zero price for a missing row unless the row
   itself is zero — admin screens list the missing levels as «تعیین نشده».
3. **Visibility is decided on the server, in the DTO.** The storefront and the API receive
   *only* the resolved price for the viewer: `{amount, discount_percent, final_amount,
   currency, level, fallback}`. Other levels' amounts are not serialized anywhere — no
   `prices` array in HTML data attributes, no eager-loaded collection handed to the view.
4. **Which role resolves**:
   - Web: the session's active role (`HasRoles::activeRole()`, ADR-0007).
   - Guest: consumer.
   - API (bearer token, no session): consumer **unless** the request sends
     `X-Active-Role: <code>` that the token's user actually holds. Safe default, explicit opt-in
     — a mobile client for stores asks for the store level; a consumer client never does, and
     cannot get a partner price by accident.
5. **Admin and the owning supplier** see every price row of a product (supplier: own products
   only); that is a management surface, not the storefront.

## Consequences

**Positive**

- A consumer cannot receive a partner amount from the API or the HTML, because it is never
  built into the response — not because a template remembered to hide it.
- Missing levels are visible to the admin as a gap, never as a zero to the buyer.
- Discounts live on the price row, so the "discounted" filter (REQ-CAT-002) and the display
  price use the same arithmetic (`Money::percentage()`), one rounding rule.

**Negative**

- Every listing page needs the viewer's resolved price for each product — one join or one
  eager load per page, not one per product (asserted by the listing query-count test).
- API clients must opt in to a partner level explicitly; a store app that forgets
  `X-Active-Role` silently sees consumer prices. Documented in the API guidelines.
- Sorting by price sorts on the *viewer's* price, so the same URL can order differently for a
  store and a consumer. That is correct, and worth stating in the UI ("قیمت شما").

**Neutral**

- Prices are per product, not per variant (variants are stock dimensions in this phase); a
  variant price list is an additive table later.
- Volume tiers and promotions (REQ-PRI-001 precedence) are Phase 3; the resolver keeps a single
  entry point so they slot in without touching controllers.

## Alternatives considered

| Alternative | Why it lost |
|---|---|
| One `price` column plus a multiplier per level | Rounding compounds and the store's negotiated price cannot be represented; the contract says a separate amount per level |
| JSON `prices` column | Filtering and sorting by price would need JSON extraction; also invites shipping the whole map to the client, which is the leak this ADR exists to prevent |
| Client picks the price by role | Trivially forgeable (REQ-PRI-001 acceptance 1) and the leak returns |
| Separate table per level (`consumer_prices`, `store_prices`) | A new level becomes a migration and every query becomes a UNION |
| Always show the highest price to everyone | Breaks the store's price advantage (پیوست ۳-۱ بند ۸) |

## References

- Contract page 6 / پیوست ۳-۱ بند ۸ (own price + wholesale), page 9 / پیوست ۷ بند ۴
  (per-level amount), page 5 / پیوست ۲ بند ۳ (discounted filter).
- ADR-0004 (integer Toman, basis points), ADR-0007 (active role), ADR-0010 (attributes).
- `app/Modules/Pricing`, `tests/Feature/Catalog/PriceVisibilityTest.php`.
