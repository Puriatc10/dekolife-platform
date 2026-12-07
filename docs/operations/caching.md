# Caching the catalogue

**Status: no page or API cache is enabled.** This note is the precondition for turning one on,
not a description of something running today.

## The rule

Any cache that stores a rendered catalogue page, a listing fragment or a catalog API payload
**must vary by the viewer's active price level**. A response resolved for `store` and served to
a `consumer` publishes every partner amount on the list — the exact leak ADR-0011 exists to
prevent, and one that no template test would catch.

The level is `PriceResolver::roleFor()`, which is the single source of truth:

| Request | Resolved level |
| --- | --- |
| guest (web or API) | `consumer` (config `pricing.default_role`) |
| web session | the account's active role (ADR-0007), `consumer` if none |
| API token, no header | `consumer` |
| API token + `X-Active-Role: <role>` | that role, **only** if the user holds it |

## What the key must carry

- The resolved level — not the role *name* from a cookie or header, the value actually used.
- The full normalised URL (path + query). Filters, sort, page and `price_min`/`price_max` all
  change the result set, and the price predicates are evaluated per level, so the same URL has
  a different answer per level.
- The user id **only** when a response is personalised (compare list today is a query
  parameter, so it is already in the URL; a future wishlist or "recently viewed" block would
  not be).
- Localisation, if a locale switch lands.

In practice, for the listing:

```
catalog:listing:{level}:{sha1(normalised path + query)}
```

For a whole-page cache the same key, and the response must not be served to a request whose
level differs — a shared reverse-proxy cache in front of the app has to read the level from a
header the app sets (`Vary: X-Active-Role` for the API), or the app must set
`Cache-Control: private` and do the caching itself.

## What must not be cached by level

- **Session-scoped state** (active role itself, flash messages, CSRF) — those are per user.
- **Anything from the admin or supplier panels.** Those pages carry the full price list by
  design (`PriceResolver::allForMany()`), so they are `private` and never shared.

## Verifying a cache change

`tests/Feature/Catalog/PriceOrderingTest.php` already proves the two levels order and filter
differently, and that a consumer response contains no store-only amount. Any change that adds a
cache must keep those tests green **and** add one that requests the same URL as two levels in
sequence against a warm cache and asserts the second response is the second level's answer —
cache poisoning between levels is the failure mode, so the test must exercise the hit, not just
the miss.

## Related

- ADR-0011 (per-level pricing) — the reason the level is part of the key.
- ADR-0007 (one active role per session) — where the web level comes from.
- `docs/operations/runbooks.md` — invalidation is catalogue-wide for imports (the import
  command rewrites products, prices and stock in one transaction).
