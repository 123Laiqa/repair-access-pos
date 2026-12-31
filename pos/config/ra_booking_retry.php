<?php

// When a test website gets no proper answer to a booking: say so, keep the details through a refresh, and make a retry safe
// (owner, 31 Dec 2026: "Build and test it"). Shops are named here: "3", "3,19" or "all". "0" means nobody. testweb. addresses only.
return ['shops' => (string) env('RA_BOOKING_RETRY_SHOPS', '0')];
