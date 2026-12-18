<?php

/*
 * ShipStation tracking import. Shops that print labels in ShipStation (which takes orders straight from WooCommerce,
 * Shopify, eBay and Amazon) can bring the tracking number back onto the matching web order in the POS. Read only: no
 * labels are bought, no orders or addresses are sent, nothing is changed in ShipStation. Each shop uses its own API
 * key and secret, stored encrypted. Off by default.
 */
return [
    'enabled' => (bool) env('RA_SHIPSTATION', false),
    'api' => 'https://ssapi.shipstation.com',
    'lookback_days' => 14,
    'timeout_seconds' => 15,
];
