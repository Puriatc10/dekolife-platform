<?php

declare(strict_types=1);

namespace App\Modules\Orders\Console\Commands;

use App\Modules\Orders\Application\ExpireUnpaidOrders;
use Illuminate\Console\Command;

/**
 * `orders:expire-unpaid` — releases the stock held by orders whose payment window closed
 * (ADR-0013 §6, DEC-101).
 *
 * Idempotent by construction: each order is re-read under its own lock and a terminal order is
 * skipped, so a late scheduler pass can never revive an expired hold or release a paid one.
 */
final class ExpireUnpaidOrdersCommand extends Command
{
    protected $signature = 'orders:expire-unpaid {--chunk=100 : orders to inspect per pass}';

    protected $description = 'Release the stock held by unpaid orders whose hold has expired.';

    public function handle(ExpireUnpaidOrders $expiry): int
    {
        $expired = $expiry->handle((int) $this->option('chunk'));

        $this->info("expired {$expired} unpaid order(s).");

        return self::SUCCESS;
    }
}
