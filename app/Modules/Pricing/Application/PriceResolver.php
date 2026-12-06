<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Application;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Pricing\Domain\Models\ProductPrice;
use App\Shared\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Resolves the one price a viewer is allowed to see (ADR-0011).
 *
 * Two rules are enforced here and nowhere else:
 *
 * 1. **Which level**: the session's active role for web (ADR-0007), consumer for a guest, and
 *    consumer for an API token *unless* the caller sends `X-Active-Role` naming a role the
 *    token's user actually holds. Safe default first; a partner price is opt-in.
 * 2. **What is loaded**: `forMany()` fetches only the viewer's row and the fallback row. A
 *    consumer request never reads a store amount from the database, so no template or
 *    serializer can leak what was never selected.
 */
final class PriceResolver
{
    public function roleFor(Request $request): RoleCode
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::guard('sanctum')->user();

        if ($user === null) {
            return RoleCode::Consumer;
        }

        // Web session: the active role is authoritative, including for a user who holds
        // several roles (ADR-0007). API requests have no meaningful session role.
        if (! $request->is('api/*')) {
            return $user->activeRoleCode() ?? RoleCode::Consumer;
        }

        $requested = RoleCode::tryFrom((string) $request->header('X-Active-Role', ''));

        if ($requested !== null && $user->hasRole($requested)) {
            return $requested;
        }

        return RoleCode::Consumer;
    }

    public function defaultRole(): RoleCode
    {
        return RoleCode::tryFrom((string) config('pricing.default_role', 'consumer'))
            ?? RoleCode::Consumer;
    }

    /**
     * Resolve prices for a page of products in one query (no N+1). The result is keyed by
     * product id and carries a null for a product with no price at all.
     *
     * @param  iterable<Product>  $products
     * @return array<int, ResolvedPrice|null>
     */
    public function forMany(iterable $products, RoleCode $level): array
    {
        $products = collect($products);
        $ids = $products->map(static fn (Product $product): int => (int) $product->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $default = $this->defaultRole();

        $rows = ProductPrice::query()
            ->whereIn('product_id', $ids)
            ->whereIn('role_code', array_values(array_unique([$level->value, $default->value])))
            ->get()
            ->groupBy('product_id');

        $resolved = [];

        foreach ($products as $product) {
            $resolved[(int) $product->getKey()] = $this->resolve(
                $rows->get((int) $product->getKey(), new Collection),
                $level,
                $default,
            );
        }

        return $resolved;
    }

    public function for(Product $product, RoleCode $level): ?ResolvedPrice
    {
        return $this->forMany([$product], $level)[(int) $product->getKey()] ?? null;
    }

    /**
     * Every stored row for a page of products — for the admin/supplier panels only. Never call
     * this from a storefront or an API controller: it is the price list, not the viewer's price
     * (ADR-0011).
     *
     * @param  iterable<Product>  $products
     * @return array<int, array<string, array{amount: int, discount_percent: int}>>
     */
    public function allForMany(iterable $products): array
    {
        $ids = collect($products)->map(static fn (Product $product): int => (int) $product->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $rows = ProductPrice::query()->whereIn('product_id', $ids)->get();

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(int) $row->product_id][(string) $row->role_code] = [
                'amount' => (int) $row->amount,
                'discount_percent' => (int) $row->discount_percent,
            ];
        }

        return $grouped;
    }

    /**
     * @param  Collection<int, ProductPrice>  $rows
     */
    private function resolve(Collection $rows, RoleCode $level, RoleCode $default): ?ResolvedPrice
    {
        $row = $rows->firstWhere('role_code', $level->value);
        $fallback = false;

        if ($row === null) {
            $row = $rows->firstWhere('role_code', $default->value);
            $fallback = true;
        }

        if ($row === null) {
            return null;
        }

        $amount = Money::fromToman((int) $row->amount);
        $percent = max(0, min(100, (int) $row->discount_percent));

        $final = $percent === 0
            ? $amount
            : $amount->subtract($amount->percentage($percent * 100));

        return new ResolvedPrice($amount, $percent, $final, $level, $fallback);
    }

    /** Whether a product has any price for the level the query is building for. */
    public function priceJoinAlias(): string
    {
        return 'resolved_price';
    }

    /** Guard for a requested role code coming from a form (not from the viewer). */
    public static function isKnownLevel(string $code): bool
    {
        return RoleCode::tryFrom($code) !== null;
    }

    /** @return array<int, string> */
    public static function levelCodes(): array
    {
        return array_map(static fn (RoleCode $role): string => $role->value, RoleCode::cases());
    }
}
