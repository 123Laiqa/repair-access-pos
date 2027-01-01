<?php

// Stock In and Stock Out by IMEI scan (owner, 1 Jan 2027). "0" = off everywhere, "24" or "24,44" = those shops, "all" = every shop that is
// not a phone trader (they keep their own Stock in page; one named here by its number does get it). Stock already added stays when this is off.
return ['shops' => (string) env('RA_SCAN_STOCK_SHOPS', '0')];
