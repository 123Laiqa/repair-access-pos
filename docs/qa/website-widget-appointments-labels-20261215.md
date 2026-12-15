# Website widget, appointment tools and labels (batch 7, 15 Dec 2026)

Staging only. Three switches in `config/ra_website_widget.php`, all off: `RA_WEBSITE_WIDGET`, `RA_APPOINTMENT_TOOLS`, `RA_LABELS`.

## Website booking and tracking widget (owner: Website booking widget)
- Owner lists the https websites the widget may appear on (up to 10). The page sends `Content-Security-Policy: frame-ancestors 'self' <those sites>`, so other sites can't show it.
- Embed: `<div data-repair-access-widget></div><script src="/pos/w/<key>.js" async></script>`. The script adds an iframe and resizes it from messages sent by our own origin only.
- Booking: branch, make, model, fault, day and free time (from the existing branch slots), name, phone, optional email, contact consent. Lands in Online repair requests as `WEB-…` with `ra_website_widget_id`. Booking copies go through the existing RaBookingCopies.
- Protection: signed form token (HMAC with the app key, at least 3 seconds old, at most 2 hours) instead of the session CSRF check, which browsers block in another site's frame; hidden honeypot field; 5 bookings and 10 tracker tries per hour per visitor address; slot capacity, daily cap and closed day checked again under a branch lock.
- Tracker: reference (`RA-R123` or `WEB-…`) plus the phone number on it, matched on the last 10 digits. Every miss gives the same message. A repair shows device, status and due date, plus a link to the full tracking page when customer links are on. Never shows the customer's name.
- Pausing a widget makes its page say online booking isn't available.

## Appointment settings (owner and manager)
- Closed days per branch: no slots that day. Bookings already on a closed day are listed for staff to call.
- Daily booking limit per branch: once reached, every slot that day shows as full.
- Reminder emails (owner switch, 3 to 72 hours before, default 24, never under 2 hours before). Only bookings made after the switch is turned on, with an email, status pending or accepted. One per booking and appointment time; a moved appointment gets a new one. Command `ra:appointment-reminders`, not yet scheduled (suggest every 15 minutes).
- Hook in the existing `RaWebsiteSettings::slots()`: two checks that do nothing while the switch is off. They also apply to the website API and storefront, which use the same slots.

## Labels (all shop roles)
- Search products, set copies, add repair numbers. Layouts: A4 65-up (38 x 21 mm), A4 24-up (64 x 34 mm), A4 shelf edge 21-up (70 x 42 mm), 50 x 25 mm label printer roll. Skip used labels on a part-used sheet. Up to 650 labels.
- Code 128 barcodes drawn as SVG by `App\Support\RaCode128` (no new package). Uses the product barcode, or the SKU.
- Repair labels show the device, the customer's first name and the date in. Staff only see repairs in their own branches.

## Tests
- `tests/Feature/RaWebsiteWidgetTest.php` (8). Full suite 2093 pass; 13 failures also fail on unchanged main.

## Known limits
- The bookings API (W123) checks the slot under a lock but not the daily cap or closed days at that moment; the slot list it validates against does.
- Reminders are email only. SMS reminders need the SMS outbox to accept bookings that have no repair yet.
- No Google Calendar sync yet (needs a Google OAuth client).
- A failed reminder isn't retried.
- Barcodes are printed, not yet checked with a real scanner.
