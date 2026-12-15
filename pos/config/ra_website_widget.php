<?php

// Batch 7: website widget, appointment tools and labels. Every switch is off until the owner approves it.
return [
    'widget_enabled' => (bool) env('RA_WEBSITE_WIDGET', false),
    'appointments_enabled' => (bool) env('RA_APPOINTMENT_TOOLS', false),
    'labels_enabled' => (bool) env('RA_LABELS', false),
    // Widget limits per visitor address.
    'bookings_per_hour' => 5,
    'track_tries_per_hour' => 10,
    'form_token_minutes' => 120,
    'form_min_seconds' => 3,
    // Reminders go this many hours before the appointment, and never less than 2 hours before.
    'reminder_hours_default' => 24,
    'reminder_batch' => 200,
];
