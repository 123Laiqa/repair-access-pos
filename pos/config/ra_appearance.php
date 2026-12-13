<?php

// POS Settings → Appearance: shop default and personal colours and font for the staff POS.
// Off by default. Never changes the customer website theme.
return [
    'enabled' => (bool) env('RA_APPEARANCE_ENABLED', false),
];
