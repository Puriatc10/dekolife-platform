<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Application;

use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Pricing\Domain\Models\ProductPrice;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Writes the price list of a product (ADR-0011).
 *
 * The default level's price is mandatory: the storefront must always have something to show
 * for a guest, and a product whose only row is a partner price would be invisible to the
 * public. Other levels are optional and are reported as «تعیین نشده» in the admin product form
 * rather than being written as zero (REQ-PRI-002 acceptance 2).
 *
 * Every write is attributed per level: one audit row names the level, the old amount and the new
 * one (پیوست ۱ بند ۱۰: «تغییر قیمت» در لاگ حسابرسی). A save that changes no amount writes
 * nothing, so the trail is a list of real decisions rather than a list of form submissions.
 */
final class PriceWriter
{
    /** A sanity ceiling on a discount, not a business rule (below 100 % so a price stays non-negative). */
    private const MAX_DISCOUNT_PERCENT = 90;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, array{amount: int|string|null, discount_percent?: int|string|null}>  $prices
     *
     * @throws ValidationException when a level is unknown, an amount is invalid, or the default level is missing
     */
    public function sync(Product $product, array $prices): void
    {
        $default = (string) config('pricing.default_role', 'consumer');

        if ($prices === []) {
            throw ValidationException::withMessages(['prices' => 'حداقل قیمت سطح پیش‌فرض لازم است.']);
        }

        $rows = [];
        $now = now();

        foreach ($prices as $code => $row) {
            if (RoleCode::tryFrom($code) === null) {
                throw ValidationException::withMessages(["prices.{$code}" => "سطح کاربری [{$code}] شناخته‌شده نیست."]);
            }

            $row = is_array($row) ? $row : [];
            $amount = $row['amount'] ?? null;
            $isEmpty = $amount === null || (is_string($amount) && trim($amount) === '');

            // Optional levels left blank in the form are "not set" — ignore them rather than
            // failing on null (the form submits every role row on every save).
            if ($isEmpty) {
                if ($code === $default) {
                    throw ValidationException::withMessages([
                        "prices.{$default}.amount" => 'قیمت سطح پیش‌فرض ('.$default.') الزامی است.',
                    ]);
                }

                continue;
            }

            if (! is_numeric($amount) || (int) $amount < 0 || (float) $amount !== (float) (int) $amount) {
                throw ValidationException::withMessages([
                    "prices.{$code}.amount" => 'مبلغ قیمت باید عدد صحیح نامنفی باشد.',
                ]);
            }

            $rawDiscount = $row['discount_percent'] ?? 0;
            $discount = is_string($rawDiscount) && trim($rawDiscount) === '' ? 0 : $rawDiscount;

            if (! is_numeric($discount) || (float) $discount !== (float) (int) $discount) {
                throw ValidationException::withMessages([
                    "prices.{$code}.discount_percent" => 'درصد تخفیف باید عدد صحیح بین ۰ و '.self::MAX_DISCOUNT_PERCENT.' باشد.',
                ]);
            }

            $discount = (int) $discount;

            if ($discount < 0 || $discount > self::MAX_DISCOUNT_PERCENT) {
                throw ValidationException::withMessages([
                    "prices.{$code}.discount_percent" => 'درصد تخفیف باید بین ۰ و '.self::MAX_DISCOUNT_PERCENT.' باشد.',
                ]);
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

        $kept = array_column($rows, 'role_code');

        if (! in_array($default, $kept, true)) {
            throw ValidationException::withMessages([
                "prices.{$default}.amount" => 'قیمت سطح پیش‌فرض ('.$default.') الزامی است.',
            ]);
        }

        // The previous rows are read before the upsert: the audit row for a price change has to
        // carry what the level cost until now, and after the write that value is gone.
        $before = ProductPrice::query()
            ->where('product_id', $product->getKey())
            ->get()
            ->keyBy(static fn (ProductPrice $row): string => (string) $row->role_code);

        ProductPrice::query()->upsert($rows, ['product_id', 'role_code'], ['amount', 'discount_percent', 'updated_at']);

        // A level removed in the form (or cleared to blank) is removed here too; a leftover row
        // would keep filtering on a price nobody can edit any more.
        $removed = ProductPrice::query()
            ->where('product_id', $product->getKey())
            ->whereNotIn('role_code', $kept)
            ->get();

        $changes = $this->priceChanges($rows, $before, $removed);

        $removed->each(static function (ProductPrice $row): void {
            $row->delete();
        });

        if ($changes !== []) {
            $this->audit->log('pricing.price.changed', ['levels' => $changes], $product);
        }
    }

    /**
     * The per-level delta of one save: which level, from what amount to what amount. Only real
     * changes appear, so re-submitting an unchanged form adds no audit noise.
     *
     * @param  array<int, array<string, mixed>>  $rows  the rows written by this save
     * @param  Collection<string, ProductPrice>  $before  the rows before it
     * @param  Collection<int, ProductPrice>  $removed  levels dropped by this save
     * @return array<int, array{level: string, from: int|null, to: int|null, discount_from: int|null, discount_to: int|null}>
     */
    private function priceChanges(array $rows, Collection $before, Collection $removed): array
    {
        $changes = [];

        foreach ($rows as $row) {
            $level = (string) $row['role_code'];
            $old = $before->get($level);

            $from = $old === null ? null : (int) $old->amount;
            $discountFrom = $old === null ? null : (int) $old->discount_percent;
            $to = (int) $row['amount'];
            $discountTo = (int) $row['discount_percent'];

            if ($from === $to && $discountFrom === $discountTo) {
                continue;
            }

            $changes[] = [
                'level' => $level,
                'from' => $from,
                'to' => $to,
                'discount_from' => $discountFrom,
                'discount_to' => $discountTo,
            ];
        }

        foreach ($removed as $row) {
            $changes[] = [
                'level' => (string) $row->role_code,
                'from' => (int) $row->amount,
                'to' => null,
                'discount_from' => (int) $row->discount_percent,
                'discount_to' => null,
            ];
        }

        return $changes;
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
