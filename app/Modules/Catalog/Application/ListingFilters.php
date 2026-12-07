<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\Models\Category;
use Illuminate\Http\Request;

/**
 * One parser for the listing query string, shared by the HTML page and the JSON API.
 *
 * Sharing it is not tidiness: the two surfaces must answer the same filters with the same
 * result set (the category page and the mobile list are the same product list), and a filter
 * that exists on one and not the other is a bug waiting for a screenshot to find.
 */
final class ListingFilters
{
    /**
     * @return array{q: string, category: Category|null, brands: array<int, string>, price_min: int|null, price_max: int|null, in_stock: bool|null, discounted: bool|null, rating_min: float|null, attributes: array<string, mixed>, sort: string}
     */
    public static function fromRequest(Request $request, ?Category $category): array
    {
        $attributes = $request->query('attr', []);

        return [
            'q' => trim((string) $request->query('q', '')),
            'category' => $category,
            'brands' => array_values(array_filter((array) $request->query('brand', []), 'is_string')),
            'price_min' => $request->filled('price_min') ? (int) $request->query('price_min') : null,
            'price_max' => $request->filled('price_max') ? (int) $request->query('price_max') : null,
            'in_stock' => $request->has('in_stock') ? $request->boolean('in_stock') : null,
            'discounted' => $request->has('discounted') ? $request->boolean('discounted') : null,
            'rating_min' => $request->filled('rating_min') ? (float) $request->query('rating_min') : null,
            'attributes' => is_array($attributes) ? $attributes : [],
            'sort' => (string) $request->query('sort', 'newest'),
        ];
    }

    /** @return array<int, int> */
    public static function compareIds(Request $request): array
    {
        $raw = $request->query('ids', []);

        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        return array_values(array_unique(array_filter(
            array_map('intval', (array) $raw),
            static fn (int $id): bool => $id > 0,
        )));
    }
}
