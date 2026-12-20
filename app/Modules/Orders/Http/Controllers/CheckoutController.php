<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Orders\Application\CheckoutService;
use App\Modules\Orders\Domain\Models\Order;
use App\Shared\Commerce\CommerceException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Session-authenticated checkout from the cart page.
 *
 * The only inputs are the idempotency key and the quote hash the buyer was shown; the amount
 * is recomputed by `CheckoutService` inside its transaction (DEC-102). A refusal (changed
 * quote, unavailable line, stock shortage) returns to the cart with the server's message.
 */
final class CheckoutController
{
    public function __construct(private readonly CheckoutService $checkout) {}

    public function place(Request $request): RedirectResponse
    {
        /** @var User $buyer */
        $buyer = $request->user();

        abort_unless(
            in_array($buyer->activeRoleCode(), [RoleCode::Consumer, RoleCode::Store], true),
            403,
            'ثبت سفارش فقط برای سطح مصرف‌کننده و فروشگاه در دسترس است.',
        );

        $data = $request->validate(array_merge([
            'quote_hash' => ['required', 'string', 'size:64'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ], CheckoutService::deliveryRules()), CheckoutService::deliveryMessages());

        try {
            $order = $this->checkout->place(
                $buyer,
                (string) $data['idempotency_key'],
                (string) $data['quote_hash'],
                $request->all(),
                CheckoutService::deliverySnapshot($data),
            );
        } catch (CommerceException $e) {
            return back()->withErrors(['checkout' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->to($this->orderUrl($buyer, $order))
            ->with('status', 'سفارش ثبت شد؛ برای تکمیل خرید، دکمهٔ پرداخت را بزنید.');
    }

    private function orderUrl(User $buyer, Order $order): string
    {
        $route = $buyer->activeRoleCode() === RoleCode::Store
            ? 'store.orders.show'
            : 'account.orders.show';

        return route($route, $order);
    }
}
