<?php

return [
    // Q-STK-3: approved quantities stay held at the sending branch for this many days if not dispatched.
    'hold_days' => (int) env('RA_STOCK_REQUEST_HOLD_DAYS', 7),
];
