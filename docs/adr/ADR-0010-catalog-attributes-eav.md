# ADR-0010: Category-defined attributes in EAV tables; display-only specs stay key/value

- **Status:** Accepted (agent decision, pending owner review)
- **Date:** 2026-12-06
- **Deciders:** Architecture owner; catalog owner; performance reviewer
- **Related:** REQ-CAT-002, REQ-CAT-005, REQ-CAT-006, REQ-CAT-014; ADR-0002 (MySQL 8.4); `../architecture/domain-boundaries.md` §4

## Context

پیوست ۲ بند ۳ requires a category page whose filters are *dynamic* — price, brand, availability,
rating, discounted — and پیوست ۷ بند ۴ requires each product type to define «ویژگی‌های محصول با
پارامترهای متفاوت و فیلترینگ متفاوت». Requirements CAT-002/006 turn that into: an admin adds a
product type and its attributes **from the panel, with no deployment**, and those attributes
appear as filters on the category page.

So the set of attributes is data, not code, and the storefront must filter on it:

- every filter is an AND condition combined with the others (`REQ-CAT-002` acceptance 1);
- the listing is paginated and sortable, so the database must narrow rows *before* the page
  is cut, not in PHP;
- the filter values are typed (number, enum, boolean, text) and the numeric ones need range
  filters (`price_min`, `price_max`, attribute ranges).

Two storage shapes were on the table, and the choice is expensive to reverse once products exist.

## Decision

**Hybrid storage, split by whether the value is ever filtered.**

1. **Filterable attributes are EAV**: `cat_attributes` (definition: category, code, type, unit,
   `is_filterable`, `is_required`, options JSON) and `cat_product_attribute_values`
   (`product_id`, `attribute_id`, typed columns `value_text`, `value_num`, `value_bool`,
   unique on `(product_id, attribute_id)`).
2. **Technical specs are key/value rows** in `cat_product_specs` (`product_id`, `label`,
   `value`, `sort_order`) — they are printed on the product page and never filtered, so they
   do not need a definition, a type, or an index.
3. **Indexes that make the filters work**:
   - `(attribute_id, value_num)` on the values table — equality and range on numeric attributes;
   - `(attribute_id, value_text(64))` — equality/IN on enum and text attributes;
   - `(attribute_id, value_bool)` — boolean filters;
   - filters are applied as `EXISTS (SELECT 1 FROM cat_product_attribute_values v WHERE v.product_id = p.id AND v.attribute_id = ? AND v.value_num BETWEEN ? AND ?)`, one semi-join per active filter, so the optimizer can use the composite index and stop at the first match per product.

## Why not JSON on the product row

A JSON column (`products.attributes = {"thickness_mm": 8}`) is simpler to write and worse to
filter, and the difference is measurable at the sizes this catalog is designed for:

| Concern | JSON column | EAV (chosen) |
|---|---|---|
| Equality filter on one attribute | `JSON_EXTRACT` in `WHERE` — full scan unless a **generated column + index per attribute** exists, which means a migration per new attribute | composite index `(attribute_id, value_num)` works for every attribute, today and tomorrow |
| Range filter (`8 ≤ thickness ≤ 12`) | Generated columns cannot be created from the admin panel; range scans over JSON are not indexable | one B-tree range per attribute, index-only for the semi-join |
| Enum / IN filter | Multi-valued index indexes *existence* of array members, not the typed value; `JSON_CONTAINS` still scans unless the value is a generated column | `(attribute_id, value_text)` B-tree |
| Combining 3–5 filters | 3–5 generated columns and a wide composite index; every new filter is a migration | 3–5 semi-joins, each hitting its own index |
| Adding an attribute from the panel | impossible without deploy (violates REQ-CAT-006 acceptance 3) | one row in `cat_attributes` |
| Type safety | none — JSON accepts `"8"`, `8`, `true` in the same key | typed columns + service validation |

A JSON column would win only for attributes that are *never* filtered, which is exactly what
`cat_product_specs` covers: those stay JSON-free key/value rows and are read once with the
product, not joined in a listing query.

## Consequences

**Positive**

- New product type + attributes + filters with no schema change and no deploy (REQ-CAT-006).
- Every filter is index-backed; the listing query shape is stable as attributes grow.
- Attribute values are typed, so "۸ میلی‌متر" and "8" cannot become two different filters.

**Negative**

- Five joins/EXISTS on a heavily filtered page; measured and bounded by the listing test
  (query count assertion) and by index design, but a careless new filter can still scan.
- Deleting or retyping an attribute definition needs a data migration (values already stored
  in `value_num` cannot become text) — the service refuses a type change while values exist
  rather than silently dropping them.
- Values are one row per product per attribute: bulk attribute updates need `upsert`, not an
  array write.

**Neutral**

- The product form reads definitions from the category, so moving a product to a category with
  different attributes drops the values that no longer apply (recorded in the audit row).
- `cat_product_specs` duplicates nothing: specs are presentation, attributes are data.

## Alternatives considered

| Alternative | Why it lost |
|---|---|
| All-JSON column | Cannot filter without per-attribute generated columns, so it fails REQ-CAT-006 ("no deployment") and REQ-CAT-002 (range filters) |
| Pure EAV for everything, including specs | Specs are printed, not filtered; EAV would add a definition row and a join for every line of the "مشخصات فنی" table |
| Separate table per product type (`parquet_products`, …) | Schema per type is the deploy-per-type model the contract explicitly forbids |
| Search engine (Meilisearch/Elastic) as the filter store | Correct long-term for faceting, but adds a service the client must host and back up (`ماده ۵`); the EAV indexes carry the listed filters without it. Revisit when facets exceed what the listing query can do |

## References

- Contract page 5 / پیوست ۲ بند ۳ (dynamic filters), page 9 / پیوست ۷ بند ۴ (attribute sets
  per product type), page 5 / پیوست ۱ بند ۸ (add a product type without rewriting the core).
- `docs/requirements/functional-requirements.md` REQ-CAT-002, REQ-CAT-005, REQ-CAT-006,
  REQ-CAT-014.
- `app/Modules/Catalog/database/migrations/*cat_attributes*`, `*cat_product_attribute_values*`.
