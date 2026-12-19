<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Application\HandlePaymentCallback;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Infrastructure\Gateway\FakeGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Local fake-gateway screen: the simulator the demo and tests run against.
 *
 * It is refused outside local/testing and never active unless `payments.gateway` is `fake`.
 * The payment is scoped to the signed-in buyer (a foreign reference is a 404), the amount is
 * the stored payment row, and capture goes through the same callback pipeline as the API —
 * so the order transition, points, commission and stock commit happen exactly once.
 */
final class FakeGatewayWebController
{
    public function __construct(
        private readonly FakeGateway $gateway,
        private readonly HandlePaymentCallback $callbacks,
    ) {}

    public function show(Request $request, string $reference): View|RedirectResponse
    {
        $this->assertDemoGateway();
        $payment = $this->paymentFor($request, $reference);
        $order = $this->orderFor($payment);

        if (! $this->isPayable($payment)) {
            return redirect()->to($this->orderUrl($request->user(), $order))
                ->with('status', 'این پرداخت پیش‌تر پردازش شده است.');
        }

        return view('payments::fake', [
            'payment' => $payment,
            'order' => $order,
        ]);
    }

    public function pay(Request $request, string $reference): RedirectResponse
    {
        $this->assertDemoGateway();
        $payment = $this->paymentFor($request, $reference);
        $order = $this->orderFor($payment);

        if (! $this->isPayable($payment)) {
            return redirect()->to($this->orderUrl($request->user(), $order))
                ->with('status', 'این پرداخت پیش‌تر پردازش شده است.');
        }

        $this->gateway->simulateCapture($payment->reference, (int) $payment->amount, $payment->currency);
        $outcome = $this->callbacks->handle(['reference' => $payment->reference]);

        if (! in_array($outcome->result, ['applied', 'duplicate'], true)) {
            return back()->withErrors(['payment' => 'پرداخت آزمایشی اعمال نشد ('.$outcome->result.').']);
        }

        return redirect()->to($this->orderUrl($request->user(), $order))
            ->with('status', 'پرداخت آزمایشی با موفقیت ثبت شد.');
    }

    private function assertDemoGateway(): void
    {
        abort_unless(
            config('payments.gateway') === 'fake' && app()->environment(['local', 'testing']),
            404,
        );
    }

    private function paymentFor(Request $request, string $reference): Payment
    {
        /** @var User $buyer */
        $buyer = $request->user();

        return Payment::query()
            ->where('reference', $reference)
            ->where('buyer_user_id', $buyer->getKey())
            ->firstOrFail();
    }

    private function orderFor(Payment $payment): Order
    {
        return Order::query()->whereKey($payment->order_id)->firstOrFail();
    }

    private function isPayable(Payment $payment): bool
    {
        return in_array($payment->status, [Payment::STATUS_PENDING, Payment::STATUS_INITIATED], true);
    }

    private function orderUrl(User $buyer, Order $order): string
    {
        $route = $buyer->activeRoleCode() === RoleCode::Store
            ? 'store.orders.show'
            : 'account.orders.show';

        return route($route, $order);
    }
}
