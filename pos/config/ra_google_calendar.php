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
    // Two-way: read the calendar back. Busy times block booking slots; bookings moved in the calendar are flagged.
    'two_way' => (bool) env('RA_CALENDAR_TWO_WAY', false),
    // Microsoft 365 / Outlook calendar through Microsoft Graph. Needs a Microsoft Entra app owned by Repair Access.
    'microsoft' => [
        'enabled' => (bool) env('RA_MICROSOFT_CALENDAR', false),
        'client_id' => env('MICROSOFT_CALENDAR_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CALENDAR_CLIENT_SECRET'),
        'tenant' => env('MICROSOFT_CALENDAR_TENANT', 'common'),
        'scope' => 'offline_access https://graph.microsoft.com/Calendars.ReadWrite',
    ],
];
