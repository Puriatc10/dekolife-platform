<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Inventory
|--------------------------------------------------------------------------
|
| DEC-101: a gateway checkout holds stock for 20 minutes, an issued payment link for 24 hours.
| Both are configuration, never constants hidden in a job. The payment-link hold belongs to the
| Phase 2 slice and has no reader yet, so only the checkout value is defined here.
|
*/

return [

    'reservation' => [
        'hold_minutes' => (int) env('INVENTORY_HOLD_MINUTES', 20),
    ],

];
