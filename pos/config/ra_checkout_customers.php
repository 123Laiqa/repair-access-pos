<?php

// Find and New customer at the POS checkout (31 Dec 2026). "44", "44,24", "all", or 0 for no shop.
// A shop that is not listed has exactly the checkout it had before.
return ['shops' => (string) env('RA_CHECKOUT_CUSTOMERS_SHOPS', '0')];
