<?php

declare(strict_types=1);

namespace App\Shared\Commerce;

use Closure;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs a money- or stock-moving command in one transaction, retrying a deadlock.
 *
 * ADR-0013 §2: a SQLSTATE `40001` deadlock or lock-timeout rolls back the **entire** command
 * and is retried at the application-command boundary, at most three times, with jitter, reusing
 * the same idempotency key. Retry is not a substitute for the lock ladder — it only covers the
 * case where two transactions still collide (for example on the shared-lock an insert takes
 * against a parent row another transaction holds exclusively).
 *
 * The jitter matters: without it both racers would retry in lockstep and collide again.
 */
final class TransactionalCommand
{
    private const MAX_ATTEMPTS = 3;

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $command
     * @return TReturn
     */
    public function run(Closure $command): mixed
    {
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                return DB::transaction($command);
            } catch (Throwable $e) {
                if ($attempt >= self::MAX_ATTEMPTS || ! $this->isConcurrencyError($e)) {
                    throw $e;
                }

                // 20–120 ms of jitter so two racers do not retry on the same instant.
                usleep(random_int(20_000, 120_000));
            }
        }
    }

    private function isConcurrencyError(Throwable $e): bool
    {
        if ($e instanceof DeadlockException) {
            return true;
        }

        return $e instanceof QueryException && in_array((string) $e->getCode(), ['40001', '40P01'], true);
    }
}
