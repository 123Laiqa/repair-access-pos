# QA: Google Calendar sync (batch 10, 15 Dec 2026)

Staging only. Off by default, and Connect stays disabled until a Google OAuth client is configured.

## What it does
One-way copy of booked appointments (website booking, booking widget, booking API) into a Google Calendar per branch.
Pending and accepted bookings with an appointment in the next 60 days are added; moved bookings are updated; declined or
cancelled ones are removed. Events show booking number, device, the customer's first name and a short fault note. Phone
numbers, emails and surnames are not sent to Google. Changes made in Google are not read back.

## Setup (needs the owner's yes; nothing has been created)
1. A Google Cloud project owned by Repair Access, with the Google Calendar API enabled.
2. OAuth consent screen (External) and an OAuth client of type Web application.
   Authorised redirect URI: `https://<pos domain>/pos/google-calendar/callback`.
   Scope used: `https://www.googleapis.com/auth/calendar.events` only. Google treats this as a sensitive scope, so
   Google's app verification is needed before shops outside the test-user list can connect.
3. Staging .env: `RA_GOOGLE_CALENDAR=true`, `GOOGLE_CALENDAR_CLIENT_ID=…`, `GOOGLE_CALENDAR_CLIENT_SECRET=…`.
4. `php artisan migrate` (migration 2026_12_15_950000, additive), clear config and view caches.
5. Schedule `php artisan ra:google-calendar-sync` every 5 minutes once tested (not scheduled yet).

## Checks
- Owner only; managers get 403. Page warns and disables Connect while no client is set.
- Connect sends the owner to Google; the return is checked against a one-time state in the session (15 minutes).
- The refresh token is stored encrypted. Expired access is refreshed; if the owner removes access in Google the branch pauses with a message.
- Calendar ID accepts "primary" or a Google Calendar ID only.
- Disconnect revokes Repair Access's access at Google and deletes the local copy. Events already copied stay in Google.

## Tests
`php artisan test tests/Feature/RaGoogleCalendarTest.php`: 5 pass (Google calls are faked). Full suite: 2111 pass, 13 failures that also fail on main.
