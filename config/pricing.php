<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Pricing
|--------------------------------------------------------------------------
|
| `default_role` is the level whose price a product falls back to when the viewer's level has
| no explicit row (REQ-PRI-002: «قیمت سطح ناموجود به سطح پیش‌فرض برمی‌گردد و در پنل ادمین
| علامت می‌خورد»). Consumer is the safe default: it is the price the public sees, so a missing
| partner row can never accidentally expose a cheaper or a zero amount.
|
*/

return [

    'default_role' => env('PRICING_DEFAULT_ROLE', 'consumer'),

];
