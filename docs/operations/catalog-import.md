# Catalog Import — CSV Format and Operation

| | |
|---|---|
| **Purpose** | How to load the initial catalog (categories, brands, sample products) from the client's data with `php artisan catalog:import`, and why running it twice is safe. |
| **Audience** | Operator, delivery lead, anyone doing the first deployment or a data refresh. |
| **Status** | Baseline v1 — Phase 2 (catalog). |
| **Source** | پیوست ۹ بند ۴ («ورود اطلاعات اولیه ... از داده‌های کارفرما»); `app/Modules/Catalog/Console/Commands/ImportCatalogCommand.php`. |

## 1. Shape of the file

One CSV, UTF-8, with a header row. A `type` column decides what each row is, so the file seeds
categories, brands and products in one run, in dependency order.

| Column | category | brand | product |
|---|---|---|---|
| `type` | `category` | `brand` | `product` |
| `key` | slug (natural key) | slug (natural key) | SKU (natural key) |
| `parent` | parent slug, empty for a root | — | — |
| `name_fa` | name | name | — |
| `name_en` | — | optional Latin name | — |
| `name` | — | — | product name |
| `slug` | — | — | optional URL slug |
| `category` | — | — | category slug |
| `brand` | — | — | brand slug, empty allowed |
| `short_description`, `description` | — | — | text |
| `price_consumer`, `price_store`, `price_supplier`, `price_marketer` | — | — | integer Toman |
| `discount_consumer` … `discount_marketer` | — | — | whole percent (0–90) |
| `stock` | — | — | integer, sets the balance |
| `status` | — | — | `draft` or `published` (default) |
| `supplier_mobile` | — | — | owner; falls back to `--supplier` |

A product row needs `key` (SKU), `name`, `category` and a supplier. Unknown categories, brands
and suppliers are **reported and skipped** — the command never invents a parent or a user.

## 2. Running it

```bash
php artisan catalog:import storage/app/catalog.csv --supplier=09121234567
php artisan catalog:import storage/app/catalog.csv --dry-run     # writes nothing
```

`--dry-run` executes the same import inside a transaction that is rolled back, so the report
tells you exactly what a live run would create or update — and the database is untouched.

Exit code: `0` when every row was accepted, `1` when at least one row was rejected (the reason
is printed per row). A rejected row does not stop the others.

## 3. Why it is idempotent

- Categories upsert on slug, brands on slug, products on SKU. The second run finds the row and
  updates it instead of inserting another.
- Stock is **set**, not added: `stock=18` means "balance is 18". When the balance is already 18,
  `StockService::setOnHand()` computes a zero delta and writes no movement row, so re-running
  an import does not pollute the stock log.
- Prices upsert on `(product_id, role_code)` and levels missing from the CSV are left alone.

## 4. What it does not do

- No images: media is a URL column per product on the product form (the CSV has no media
  columns in this phase).
- No partial-row repair: a rejected row is reported, not guessed.
- No deletes: removing a category/brand from the CSV does not remove it from the site
  (deletion is an admin decision with its own guard rails).
