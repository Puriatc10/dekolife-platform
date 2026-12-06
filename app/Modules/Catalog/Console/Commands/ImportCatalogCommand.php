<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Console\Commands;

use App\Models\User;
use App\Modules\Catalog\Application\CategoryService;
use App\Modules\Catalog\Application\ProductService;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Initial catalogue import from one CSV (پیوست ۹ بند ۴: «ورود اطلاعات اولیه ... از داده‌های
 * کارفرما»).
 *
 * The file is a single sheet with a `type` column, so categories, brands and products can be
 * seeded in one run and in dependency order. Every row upserts on its natural key — category
 * slug, brand slug, product SKU — which is what makes the command idempotent: running it twice
 * leaves the same rows, and stock is *set*, not added, so the second run writes no movement.
 *
 *   type     key / sku   other columns
 *   category slug         parent (parent slug), name_fa
 *   brand    slug         name_fa, name_en
 *   product  sku          name, slug, category (slug), brand (slug), short_description,
 *                         description, price_consumer, price_store, price_supplier,
 *                         price_marketer, stock, status (draft|published)
 *
 * Products are owned by `--supplier=<mobile>` (or a per-row `supplier_mobile` column); a
 * product whose supplier or category is unknown is reported and skipped, never guessed.
 */
final class ImportCatalogCommand extends Command
{
    protected $signature = 'catalog:import
        {file : Path to the CSV file}
        {--supplier= : Mobile of the supplier that owns the imported products}
        {--dry-run : Validate and report without writing anything}';

    protected $description = 'Import categories, brands and sample products from a CSV (idempotent, upsert by slug/SKU).';

    /** @var array<int, array<string, string>> */
    private array $errors = [];

    /** @var array{categories: int, brands: int, products: int} */
    private array $created = ['categories' => 0, 'brands' => 0, 'products' => 0];

    /** @var array{categories: int, brands: int, products: int} */
    private array $updated = ['categories' => 0, 'brands' => 0, 'products' => 0];

    public function handle(CategoryService $categories, ProductService $products): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path) || ! is_readable($path)) {
            $this->error("فایل خواندنی نیست: {$path}");

            return self::FAILURE;
        }

        $rows = $this->readRows($path);

        if ($rows === []) {
            $this->error('فایل ردیف معتبری ندارد (سرستون‌ها و حداقل یک ردیف لازم است).');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        // Dry-run is the real import inside a transaction that is always rolled back: the
        // validation, the lookups and the reports are therefore identical to a live run, and
        // "nothing was written" is guaranteed by the database rather than by a parallel code
        // path that could drift.
        if ($dryRun) {
            DB::beginTransaction();
        }

        try {
            $this->importCategories(array_filter($rows, static fn (array $row): bool => $row['type'] === 'category'), $categories);
            $this->importBrands(array_filter($rows, static fn ($row): bool => $row['type'] === 'brand'));
            $this->importProducts(array_filter($rows, static fn ($row): bool => $row['type'] === 'product'), $products);
        } finally {
            if ($dryRun) {
                DB::rollBack();
            }
        }

        $this->report($dryRun);

        return $this->errors === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     */
    private function importCategories(array $rows, CategoryService $categories): void
    {
        // Two passes: roots first so a child's parent always exists when it is processed.
        $pending = $rows;
        $known = array_fill_keys(Category::query()->pluck('slug')->all(), true);

        for ($pass = 0; $pass < Category::MAX_DEPTH + 2 && $pending !== []; $pass++) {
            $progress = false;

            foreach ($pending as $index => $row) {
                $slug = $this->value($row, 'key') ?: $this->value($row, 'slug');
                $name = $this->value($row, 'name_fa');

                if ($slug === '' || $name === '') {
                    $this->recordError('category', $index, 'key و name_fa الزامی است.');
                    unset($pending[$index]);

                    continue;
                }

                $parentSlug = $this->value($row, 'parent');
                $parent = $parentSlug === '' ? null : Category::query()->where('slug', $parentSlug)->first();

                // In dry-run nothing is written, so a parent listed earlier in the same file
                // counts as present for the child that follows it.
                $parentResolvable = $parentSlug === '' || $parent !== null || isset($known[$parentSlug]);

                if (! $parentResolvable) {
                    continue; // parent may appear later in the file
                }

                $existing = Category::query()->where('slug', $slug)->first();

                try {
                    if ($existing === null) {
                        $categories->create([
                            'parent_id' => $parent?->getKey(),
                            'slug' => $slug,
                            'name_fa' => $name,
                            'description' => $this->value($row, 'description') ?: null,
                            'sort_order' => (int) $this->value($row, 'sort_order'),
                        ]);
                        $this->created['categories']++;
                    } else {
                        $categories->update($existing, [
                            'parent_id' => $parent?->getKey(),
                            'slug' => $slug,
                            'name_fa' => $name,
                            'sort_order' => (int) $this->value($row, 'sort_order'),
                        ]);
                        $this->updated['categories']++;
                    }
                } catch (Throwable $e) {
                    $this->recordError('category', $index, $e->getMessage());
                }

                $known[$slug] = true;
                unset($pending[$index]);
                $progress = true;
            }

            if (! $progress) {
                break;
            }
        }

        foreach ($pending as $index => $row) {
            $this->recordError('category', $index, 'دستهٔ والد پیدا نشد (یا حلقه در والدها وجود دارد).');
        }
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     */
    private function importBrands(array $rows): void
    {
        foreach ($rows as $index => $row) {
            $slug = $this->value($row, 'key') ?: $this->value($row, 'slug');
            $name = $this->value($row, 'name_fa');

            if ($slug === '' || $name === '') {
                $this->recordError('brand', $index, 'key و name_fa الزامی است.');

                continue;
            }

            $existing = Brand::query()->where('slug', $slug)->first();

            if ($existing === null) {
                Brand::query()->create([
                    'slug' => $slug,
                    'name_fa' => $name,
                    'name_en' => $this->value($row, 'name_en') ?: null,
                    'is_active' => true,
                ]);
                $this->created['brands']++;
            } else {
                $existing->fill([
                    'name_fa' => $name,
                    'name_en' => $this->value($row, 'name_en') ?: null,
                ])->save();
                $this->updated['brands']++;
            }
        }
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     */
    private function importProducts(array $rows, ProductService $products): void
    {
        $defaultSupplierMobile = (string) ($this->option('supplier') ?? '');

        foreach ($rows as $index => $row) {
            $sku = $this->value($row, 'key') ?: $this->value($row, 'sku');
            $name = $this->value($row, 'name');
            $categorySlug = $this->value($row, 'category');
            $supplierMobile = $this->value($row, 'supplier_mobile') ?: $defaultSupplierMobile;

            if ($sku === '' || $name === '' || $categorySlug === '') {
                $this->recordError('product', $index, 'sku، name و category الزامی است.');

                continue;
            }

            if ($supplierMobile === '') {
                $this->recordError('product', $index, 'تأمین‌کننده مشخص نیست (--supplier یا ستون supplier_mobile).');

                continue;
            }

            /** @var User|null $supplier */
            $supplier = User::query()->where('mobile', $supplierMobile)->first();
            $category = Category::query()->where('slug', $categorySlug)->first();

            if ($supplier === null) {
                $this->recordError('product', $index, "تأمین‌کننده با موبایل {$supplierMobile} پیدا نشد.");

                continue;
            }

            if ($category === null) {
                $this->recordError('product', $index, "دستهٔ {$categorySlug} پیدا نشد.");

                continue;
            }

            $brandSlug = $this->value($row, 'brand');
            $brand = $brandSlug === '' ? null : Brand::query()->where('slug', $brandSlug)->first();

            if ($brandSlug !== '' && $brand === null) {
                $this->recordError('product', $index, "برند {$brandSlug} پیدا نشد.");

                continue;
            }

            $existing = Product::query()->where('sku', $sku)->first();

            if ($existing !== null && $existing->supplier_id !== $supplier->getKey()) {
                $this->recordError('product', $index, 'این SKU به تأمین‌کنندهٔ دیگری تعلق دارد.');

                continue;
            }

            $payload = [
                'category_id' => $category->getKey(),
                'brand_id' => $brand?->getKey(),
                'sku' => $sku,
                'slug' => $this->value($row, 'slug') ?: null,
                'name' => $name,
                'short_description' => $this->value($row, 'short_description') ?: null,
                'description' => $this->value($row, 'description') ?: null,
                'status' => $this->status($row),
                'prices' => $this->prices($row),
                'stock' => max(0, (int) $this->value($row, 'stock')),
            ];

            try {
                DB::transaction(function () use ($existing, $supplier, $payload, $products): void {
                    if ($existing === null) {
                        $products->create($supplier, $payload);
                        $this->created['products']++;
                    } else {
                        $products->update($existing, $payload);
                        $this->updated['products']++;
                    }
                });
            } catch (Throwable $e) {
                $this->recordError('product', $index, $e->getMessage());
            }
        }
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, array{amount: int, discount_percent: int}>
     */
    private function prices(array $row): array
    {
        $rows = [];

        foreach (['consumer', 'store', 'supplier', 'marketer'] as $role) {
            $amount = $this->value($row, 'price_'.$role);

            if ($amount === '' || ! is_numeric($amount)) {
                continue;
            }

            $rows[$role] = ['amount' => (int) $amount, 'discount_percent' => (int) ($this->value($row, 'discount_'.$role) ?: 0)];
        }

        return $rows;
    }

    /** @param  array<string, string>  $row */
    private function status(array $row): string
    {
        $status = $this->value($row, 'status');

        return in_array($status, Product::STATUSES, true) ? $status : Product::STATUS_PUBLISHED;
    }

    /** @return array<int, array<string, string>> */
    private function readRows(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return [];
        }

        $headers = fgetcsv($handle);
        $headers = $headers === false ? [] : array_map(static fn ($header): string => trim(str_replace("\u{FEFF}", '', (string) $header)), $headers);

        if ($headers === []) {
            fclose($handle);

            return [];
        }

        $rows = [];

        while (($values = fgetcsv($handle)) !== false) {
            if ($values === [null]) {
                continue;
            }

            $row = [];

            foreach ($headers as $position => $header) {
                $row[$header] = trim((string) ($values[$position] ?? ''));
            }

            $row['type'] = strtolower($row['type'] ?? '');

            if (in_array($row['type'], ['category', 'brand', 'product'], true)) {
                $rows[] = $row;
            }
        }

        fclose($handle);

        return $rows;
    }

    /** @param  array<string, string>  $row */
    private function value(array $row, string $key): string
    {
        return trim((string) ($row[$key] ?? ''));
    }

    private function recordError(string $type, int|string $row, string $message): void
    {
        $this->errors[] = ['type' => $type, 'row' => (string) $row, 'message' => $message];
    }

    private function report(bool $dryRun): void
    {
        foreach ($this->errors as $error) {
            $this->warn("ردیف {$error['row']} ({$error['type']}): {$error['message']}");
        }

        $prefix = $dryRun ? '[dry-run] ' : '';

        $this->info(sprintf(
            '%sدسته‌بندی: %d جدید / %d به‌روز — برند: %d جدید / %d به‌روز — محصول: %d جدید / %d به‌روز',
            $prefix,
            $this->created['categories'], $this->updated['categories'],
            $this->created['brands'], $this->updated['brands'],
            $this->created['products'], $this->updated['products'],
        ));

        if ($this->errors !== []) {
            $this->error(count($this->errors).' ردیف رد شد.');
        }
    }
}
