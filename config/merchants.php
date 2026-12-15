<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Merchants
|--------------------------------------------------------------------------
|
| Marketer commission (پیوست ۶ بند ۳): one pending record per paid, attributed supplier
| sub-order, at a single admin-set percentage of the sub-order net total. No payout and no
| wallet in the MVP; the rate lives in configuration so an admin can edit it later.
|
*/

return [

    'commission_percent' => 5,

];
