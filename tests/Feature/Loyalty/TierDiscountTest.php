<?php

declare(strict_types=1);

use App\Modules\Loyalty\Application\TierDiscount;

/*
 * The tier bands are inclusive-lower/exclusive-upper and the 5 % band has no upper cap:
 * a balance above 200 points must keep 5 %, never drop to 0 %.
 */

it('keeps the 4% band through 99 points and the uncapped 5% band from 100 points', function (int $points, ?int $basisPoints): void {
    $band = app(TierDiscount::class)->bandFor($points);

    expect($band === null ? null : $band['basis_points'])->toBe($basisPoints);
})->with([
    'zero' => [0, null],
    'one' => [1, 400],
    '99' => [99, 400],
    '100' => [100, 500],
    '200' => [200, 500],
    '201' => [201, 500],
    'many' => [5000, 500],
]);
