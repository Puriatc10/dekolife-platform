<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Application\StartPayment;
use App\Shared\Commerce\CommerceException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Starts a payment for the signed-in buyer and hands them to the active gateway's redirect
 * URL. The amount is read from the order inside `StartPayment`; this controller passes no
 * money and accepts none.
 */
final class PaymentWebController
{
    public function __construct(private readonly StartPayment $start) {}

    public function start(Request $request, int $order): RedirectResponse
    {
        /** @var User $buyer */
        $buyer = $request->user();

        abort_unless(
            in_array($buyer->activeRoleCode(), [RoleCode::Consumer, RoleCode::Store], true),
            403,
            'پرداخت فقط برای سطح مصرف‌کننده و فروشگاه در دسترس است.',
        );

        $model = Order::query()
            ->whereKey($order)
            ->where('buyer_user_id', $buyer->getKey())
            ->firstOrFail();

        try {
            $payment = $this->start->start($buyer, $model, null, $request->all());
        } catch (CommerceException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        $target = (string) ($payment->redirect_url ?? '');

        if ($target === '') {
            return back()->withErrors(['payment' => 'درگاه پرداخت نشانی پرداخت برنگرداند؛ دوباره تلاش کنید.']);
        }

        return redirect()->away($target);
    }
}
