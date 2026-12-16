<?php

// Competitor gaps batch 10 (15 Dec 2026): one-way sync of booked appointments to a branch's Google Calendar. Off by default.
// Needs a Google Cloud OAuth client (web application) owned by Repair Access; none is set up yet.
return [
    'enabled' => (bool) env('RA_GOOGLE_CALENDAR', false),
    'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
    'scope' => 'https://www.googleapis.com/auth/calendar.events',
    'days_ahead' => 60,
    'batch' => 100,
    'timeout_seconds' => 15,
];
