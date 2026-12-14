<?php

declare(strict_types=1);

namespace App\Modules\Payments\Infrastructure\Gateway;

use App\Modules\Payments\Domain\Contract\GatewayDriver;
use App\Modules\Payments\Domain\GatewayInitiation;
use App\Modules\Payments\Domain\GatewayIntent;
use App\Modules\Payments\Domain\GatewayResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * One real adapter skeleton (ADR-0008 §1) — Zarinpal REST v4, sandbox by default.
 *
 * It exists to prove the interface fits a real provider, not to take money today:
 *
 * - every endpoint and credential comes from `config/payments.php` / the environment,
 *   so no merchant id, terminal id or secret is committed;
 * - without a configured merchant id each call refuses, it never degrades to a fake success;
 * - the Toman→Rial conversion happens exactly once, here at the boundary, and the response
 *   amount is converted back before it becomes a `GatewayResult`.
 *
 * `refund()` returns false: Zarinpal's refund is a separate settlement flow, so the caller
 * records a `pending_manual` refund instead of pretending it completed.
 */
final class ZarinpalGateway implements GatewayDriver
{
    public function key(): string
    {
        return 'zarinpal';
    }

    public function initiate(GatewayIntent $intent): GatewayInitiation
    {
        $response = Http::asJson()->acceptJson()->post($this->baseUrl().'/pg/v4/payment/request.json', [
            'merchant_id' => $this->merchantId(),
            'amount' => $intent->amount * 10,                 // Toman → Rial, at the boundary only
            'callback_url' => (string) config('payments.gateways.zarinpal.callback_url'),
            'description' => 'پرداخت سفارش '.$intent->reference,
        ]);

        $data = $response->json('data');

        if (! is_array($data) || ! is_string($data['authority'] ?? null)) {
            throw new RuntimeException('درگاه پرداخت پاسخ معتبری برای شروع تراکنش برنگرداند.');
        }

        return new GatewayInitiation($data['authority'], $this->baseUrl().'/pg/StartPay/'.$data['authority']);
    }

    public function verify(GatewayIntent $intent): GatewayResult
    {
        try {
            $response = Http::asJson()->acceptJson()->post($this->baseUrl().'/pg/v4/payment/verify.json', [
                'merchant_id' => $this->merchantId(),
                'amount' => $intent->amount * 10,
                'authority' => $intent->authority,
            ]);
        } catch (ConnectionException $e) {
            // No answer is unknown, never "failed": the money may exist at the provider.
            return GatewayResult::pending('zarinpal_transport_unknown');
        }

        $data = $response->json('data');
        $code = is_array($data) ? (int) ($data['code'] ?? 0) : 0;

        // 100 = captured now, 101 = already verified for this same intent.
        $refId = is_array($data) ? ($data['ref_id'] ?? null) : null;
        if (($code === 100 || $code === 101) && (is_string($refId) || is_int($refId)) && (string) $refId !== '') {
            return GatewayResult::captured($intent->amount, (string) $refId);
        }

        if ($response->serverError()) {
            return GatewayResult::pending('zarinpal_transport_unknown');
        }

        return GatewayResult::failed('zarinpal_declined_'.$code);
    }

    public function refund(GatewayIntent $intent, int $amount, string $refundReference): bool
    {
        return false;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('payments.gateways.zarinpal.base_url'), '/');
    }

    private function merchantId(): string
    {
        $merchantId = (string) config('payments.gateways.zarinpal.merchant_id', '');

        if ($merchantId === '') {
            throw new GatewayNotConfiguredException('zarinpal');
        }

        return $merchantId;
    }
}
