<?php

declare(strict_types=1);

namespace App\Modules\Cart\Http\Controllers;

use App\Models\User;
use App\Modules\Cart\Application\CartService;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Loyalty\Application\PointsLedger;
use App\Modules\Loyalty\Application\TierDiscount;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Session-authenticated cart pages for the storefront.
 *
 * Every amount comes from `CartService` (server quote, resolved for the active role); the
 * request never carries a price. The cart is buyer-only for the web panels (consumer/store);
 * the API keeps its own token-scoped route.
 */
final class CartController
{
    public function __construct(
        private readonly CartService $carts,
        private readonly PointsLedger $points,
        private readonly TierDiscount $tiers,
    ) {}

    public function show(Request $request): View
    {
        $user = $this->buyer($request);
        $quote = $this->carts->quoteFor($user);
        $balance = $this->points->balanceFor($user);
        $band = $this->tiers->bandFor($balance);

        return view('cart::show', [
            'quote' => $quote,
            'pointsBalance' => $balance,
            'tierPercent' => $band === null ? 0 : intdiv($band['basis_points'], 100),
            'idempotencyKey' => (string) Str::ulid(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->buyer($request);
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        try {
            $this->carts->add(
                $user,
                (int) $data['product_id'],
                isset($data['variant_id']) ? (int) $data['variant_id'] : null,
                (int) $data['quantity'],
            );
        } catch (ModelNotFoundException) {
            return back()->withErrors(['cart' => 'این کالا دیگر قابل خرید نیست.'])->withInput();
        }

        return redirect()->route('cart.show')->with('status', 'کالا به سبد خرید اضافه شد.');
    }

    public function update(Request $request, int $cartItem): RedirectResponse
    {
        $user = $this->buyer($request);
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:99'],
        ]);

        $this->carts->updateQuantity($user, $cartItem, (int) $data['quantity']);

        return redirect()->route('cart.show')->with('status', 'سبد خرید به‌روزرسانی شد.');
    }

    public function destroy(Request $request, int $cartItem): RedirectResponse
    {
        $this->carts->remove($this->buyer($request), $cartItem);

        return redirect()->route('cart.show')->with('status', 'کالا از سبد خرید حذف شد.');
    }

    private function buyer(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        $active = $user->activeRoleCode();
        abort_unless(
            in_array($active, [RoleCode::Consumer, RoleCode::Store], true),
            403,
            'سبد خرید فقط برای سطح مصرف‌کننده و فروشگاه در دسترس است.',
        );

        return $user;
    }
}
