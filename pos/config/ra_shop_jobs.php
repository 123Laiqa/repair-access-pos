<?php

// The five set jobs in the four Repair Agent plans (owner, 27 Dec 2026). Built, and off for every shop until the owner says go.
return [
    // Shop ids, 'all' or '0' (off). A shop's owner still has to switch each job on.
    'shops' => (string) env('RA_SHOP_JOBS_SHOPS', '0'),
    // Shops trying the jobs out: every message goes to the shop's own address and never to a customer (owner, 27 Dec 2026).
    'own_address_shops' => (string) env('RA_SHOP_JOBS_OWN_ADDRESS', '24'),
    // Emails to customers go out between these hours, UK time.
    'from_hour' => 9, 'to_hour' => 19,
    // When a shop has not saved its opening hours, the day's summary goes out at this time.
    'closing' => '18:00',
];
