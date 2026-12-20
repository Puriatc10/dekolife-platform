<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Loyalty
|--------------------------------------------------------------------------
|
| The tiered next-invoice discount of page 7 / پیوست ۴ بند ۲۰ (repeated at page 8 / پیوست ۵
| بند ۱۶): 1–99 points → 4 %, 100+ points → 5 %. The contract's two bands overlap at
| exactly 100; the boundary is inclusive-lower/exclusive-upper, so 100 points is the 5 % band.
| The 5 % band has no upper cap — a balance above 200 points must never fall back to 0 %.
|
| The fixed-amount rule for a balance above 200 points (پیوست ۴ بند ۲۱) is **Phase 2, not
| implemented** — see docs/mvp-scope.md §1. Until that rule ships, a buyer above 100 points
| keeps the 5 % tier discount.
|
*/

return [

    'tier_discount' => [
        'bands' => [
            ['min_points' => 1, 'max_points' => 99, 'basis_points' => 400],
            ['min_points' => 100, 'max_points' => null, 'basis_points' => 500],
        ],
    ],

    // Simple amount-based accrual on a paid invoice: 1 point per N Toman of the paid total.
    // Admin-editable later; the default lives here so no magic number sits in the listener.
    'accrual' => [
        'toman_per_point' => 10_000,
    ],

];
