<?php

// The shop's own social pages at the foot of its test website (owner, 31 Dec 2026: "Put them in").
// Shops are named here: "3", "3,19" or "all". "0" means nobody. testweb. addresses only, never a main website.
return ['shops' => (string) env('RA_SOCIAL_LINKS_SHOPS', '0')];
