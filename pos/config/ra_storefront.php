<?php

return [
    // Unpaid website collection orders release their reserved stock after this many hours.
    'order_hold_hours' => (int) env('RA_STOREFRONT_ORDER_HOLD_HOURS', 72),
];
