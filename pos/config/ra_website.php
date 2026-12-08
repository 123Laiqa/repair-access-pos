<?php

return [
    // Staff copies of new website/API bookings to the shop's booking-copy recipients (S1/S-05).
    // Off until the owner approves sending on this installation.
    'booking_copies_enabled' => (bool) env('RA_BOOKING_COPY_EMAILS', false),
];
