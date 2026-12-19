<?php

return [
    /*
    | How long the name, phone number and street address stay on the orders of a customer who has DELETED their
    | account, in months from the order date. Orders, amounts, taxes and payments themselves are never deleted.
    |
    | Empty (the default) = not decided: nothing is removed. No legal period is assumed here. The figure must come from
    | the business and its tax/legal adviser; then set ORDER_PERSONAL_DATA_RETENTION_MONTHS and run
    | `php artisan orders:purge-personal-data` (a dry run unless --force). It is deliberately not scheduled.
    */
    'order_personal_data_retention_months' => env('ORDER_PERSONAL_DATA_RETENTION_MONTHS'),
];
