<?php

declare(strict_types=1);

namespace App\Modules\Payments\Infrastructure\Gateway;

use App\Modules\Payments\Domain\Contract\GatewayDriver;
use App\Modules\Payments\Domain\GatewayInitiation;
use App\Modules\Payments\Domain\GatewayIntent;
use App\Modules\Payments\Domain\GatewayResult;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A deterministic gateway that needs no network and no credentials.
 *
 * It is the driver the test suite and the local demo run against. `verify()` reads the
 * simulator's own ledger (`pay_fake_captures`) — the stand-in for the bank's server-side
 * answer — so a browser payload can never make it say `captured`. `simulateCapture()` is the
 * "buyer paid inside the gateway" action, called by the demo route or directly from a test.
 *
 * Every value is derived from the reference, so two runs produce the same authority and
 * gateway reference.
 */
final class FakeGateway implements GatewayDriver
{
    public function __construct()
    {
        if (app()->environment('production')) {
            throw new RuntimeException('درایور ساختگی پرداخت در محیط تولید غیرفعال است.');
        }
    }

    public function key(): string
    {
        return 'fake';
    }

    public function initiate(GatewayIntent $intent): GatewayInitiation
    {
        return new GatewayInitiation(
            'FAKE-AUTH-'.strtoupper(substr(hash('sha256', $intent->reference), 0, 24)),
            rtrim((string) config('app.url'), '/').'/payments/fake/'.$intent->reference,
        );
    }

    public function verify(GatewayIntent $intent): GatewayResult
    {
        $capture = DB::table('pay_fake_captures')->where('reference', $intent->reference)->first();

        if ($capture === null) {
            return GatewayResult::failed('fake_gateway_no_capture');
        }

        return GatewayResult::captured(
            (int) $capture->amount,
            (string) $capture->gateway_reference,
            (string) $capture->currency,
        );
    }

    public function refund(GatewayIntent $intent, int $amount, string $refundReference): bool
    {
        return DB::table('pay_fake_captures')
            ->where('reference', $intent->reference)
            ->whereNull('refunded_at')
            ->update(['refunded_at' => now()]) === 1;
    }

    /** The simulated buyer pays the stored amount inside the fake gateway. */
    public function simulateCapture(string $reference, int $amount, string $currency = 'IRT'): void
    {
        DB::table('pay_fake_captures')->updateOrInsert(
            ['reference' => $reference],
            [
                'amount' => $amount,
                'currency' => $currency,
                'gateway_reference' => $this->gatewayReferenceFor($reference),
                'captured_at' => now(),
            ],
        );
    }

    public function gatewayReferenceFor(string $reference): string
    {
        return 'FAKE-'.strtoupper(substr(hash('sha256', 'capture:'.$reference), 0, 24));
    }
}
