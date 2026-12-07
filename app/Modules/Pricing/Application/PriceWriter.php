<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Application;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Pricing\Domain\Models\ProductPrice;
use InvalidArgumentException;

/**
 * Writes the price list of a product (ADR-0011).
 *
 * The default level's price is mandatory: the storefront must always have something to show
 * for a guest, and a product whose only row is a partner price would be invisible to the
 * public. Other levels are optional and are reported as «تعیین نشده» in the admin product form
 * rather than being written as zero (REQ-PRI-002 acceptance 2).
 */
final class PriceWriter
{
    /** A sanity ceiling on a discount, not a business rule (below 100 % so a price stays non-negative). */
    private const MAX_DISCOUNT_PERCENT = 90;

    /**
     * @param  array<string, array{amount: int|string, discount_percent?: int|string}>  $prices
     *
     * @throws InvalidArgumentException when a level is unknown, an amount is negative, or the default level is missing
     */
    public function sync(Product $product, array $prices): void
    {
        $default = (string) config('pricing.default_role', 'consumer');

        if ($prices === []) {
            throw new InvalidArgumentException('حداقل قیمت سطح پیش‌فرض لازم است.');
        }

        $rows = [];
        $now = now();

        foreach ($prices as $code => $row) {
            if (RoleCode::tryFrom($code) === null) {
                throw new InvalidArgumentException("سطح کاربری [{$code}] شناخته‌شده نیست.");
            }

            $amount = $row['amount'] ?? null;

            if (! is_numeric($amount) || (int) $amount < 0) {
                throw new InvalidArgumentException('مبلغ قیمت باید عددی نامنفی باشد.');
            }

            $discount = (int) ($row['discount_percent'] ?? 0);

            if ($discount < 0 || $discount > self::MAX_DISCOUNT_PERCENT) {
                throw new InvalidArgumentException('درصد تخفیف باید بین ۰ و '.self::MAX_DISCOUNT_PERCENT.' باشد.');
            }

            $rows[] = [
                'product_id' => $product->getKey(),
                'role_code' => $code,
                'amount' => (int) $amount,
                'discount_percent' => $discount,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! array_key_exists($default, $prices)) {
            throw new InvalidArgumentException('قیمت سطح پیش‌فرض ('.$default.') الزامی است.');
        }

        ProductPrice::query()->upsert($rows, ['product_id', 'role_code'], ['amount', 'discount_percent', 'updated_at']);

        // A level removed in the form is removed here too; a leftover row would keep filtering
        // on a price nobody can edit any more.
        ProductPrice::query()
            ->where('product_id', $product->getKey())
            ->whereNotIn('role_code', array_keys($prices))
            ->delete();
    }

    /** @return array<int, string> levels with no explicit price — the admin form flags these. */
    public function missingLevels(Product $product): array
    {
        $present = ProductPrice::query()
            ->where('product_id', $product->getKey())
            ->pluck('role_code')
            ->all();

        return array_values(array_diff(PriceResolver::levelCodes(), $present));
    }
}
