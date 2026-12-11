<?php

declare(strict_types=1);

namespace App\Modules\Cart\Http\Controllers\Api;

use App\Models\User;
use App\Modules\Cart\Application\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The buyer's own cart, reached only through the bearer token.
 *
 * No cart id ever appears in a path: `CartService` resolves the active cart of the
 * authenticated user, so one buyer cannot read or write another's basket by guessing an id.
 * The only amount in the response is the server-resolved quote — the request never carries one.
 */
final class CartController
{
    public function __construct(private readonly CartService $carts) {}

    /** GET /api/v1/cart */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->carts->quoteFor($this->user($request))]);
    }

    /** POST /api/v1/cart/items */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json(['data' => $this->carts->add(
            $this->user($request),
            (int) $data['product_id'],
            isset($data['variant_id']) ? (int) $data['variant_id'] : null,
            (int) $data['quantity'],
        )], 201);
    }

    /** PATCH /api/v1/cart/items/{cartItem} */
    public function update(Request $request, int $cartItem): JsonResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0']]);

        return response()->json(['data' => $this->carts->updateQuantity(
            $this->user($request),
            $cartItem,
            (int) $data['quantity'],
        )]);
    }

    /** DELETE /api/v1/cart/items/{cartItem} */
    public function destroy(Request $request, int $cartItem): JsonResponse
    {
        return response()->json(['data' => $this->carts->remove($this->user($request), $cartItem)]);
    }

    /** DELETE /api/v1/cart */
    public function clear(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->carts->clear($this->user($request))]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
