<?php

// The shop's own logo on a test website that still has the standard design (owner, 31 Dec 2026, one shop).
// Shops are named here: "3", "3,19" or "all". "0" means nobody. testweb. addresses only. A theme draws the logo itself.
return ['shops' => (string) env('RA_PLAIN_LOGO_SHOPS', '0')];
