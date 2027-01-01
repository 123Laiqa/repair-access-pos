# IMEI handover check · synthetic review only

Branch `dot/imei-consent-review` from verified main `bd0739a3b17bf83be9dbf97fd4ea316bb89c0742`.
Implementation `0c1e998a406aed0d1db2ad7f6cd8cc48f7cf0f98`. Owner review required before activation. Only the central publisher handles releases.

## Scope and privacy impact

The proposed purpose is to confirm a device presented for a specific shop-to-shop handover. The receiving owner already has the device identifier. A positive result reveals a link to one eligible source record. It proves neither legal ownership nor a device's safety, provenance or theft status. A negative result also covers unavailable consent. Never use this for automated refusal or customer profiling.

Only Laravel's testing environment registers the authenticated JSON POST actions under `/pos/imei-consent/` in `pos/routes/web.php`. A second switch defaults off. Only the fixture supplies a random dedicated key and enables the switch. The schema in `pos/database/review/imei_consent.php` is outside automatic migrations. No live UI, notification, scanner hook, catalogue, background feed or provider call exists.

* In `pos/app/Http/Controllers/RaImeiConsentController.php`, grant requires an active non-support owner, approved source and different approved recipient shop, one local in-stock serial unit in an active branch, explicit boolean consent and exact purpose `device-handover-v1`. Owner status and withdrawal take the random grant ID. The owner should confirm the recipient independently before conveying this ID privately. No automatic delivery.
* A replacement cancels the older grant for that pair and unit. Withdrawal locks the grant and clears the tag immediately. A check already committed cannot be recalled. The receiving shop's active owner supplies the ID, purpose and one exact IMEI in the request body. The first authorized attempt consumes the grant even on mismatch. Five check attempts and five grant attempts per shop per rolling minute, including failures and throttled requests. Withdrawal has no such cap.
* Access expires at ten minutes. Source approval, owner, unit eligibility and serial are checked again. HMAC-SHA256 with a per-grant UUID and purpose separates identical devices across grants. The server handles plaintext transiently. The tag is pseudonymous and key compromise could enable guessing. No raw IMEI is added to the new tables or bound as a search parameter. The receiving response contains only a non-cacheable match boolean. No stock list, personal details, customer, repair or financial history is returned.
* The review tables retain shop, actor, unit and consent references, status, purpose, times and minimal event outcomes for accountability. Unrecognized IDs and submitted values are excluded from events. The test database disappears after execution. Expiry is enforced on access, so untouched expired tags could remain in a persistent database.

## Evidence and rollback

Run from `pos/` with the project's dependencies and isolated SQLite memory settings in phpunit.xml.

```sh
APP_KEY="base64:$(openssl rand -base64 32)" vendor/bin/phpunit tests/Feature/RaImeiConsentTest.php tests/Feature/RaBookingImeiTest.php tests/Feature/RaPhoneGridTest.php
APP_ENV=local DB_CONNECTION=sqlite DB_DATABASE=:memory: APP_KEY="base64:$(openssl rand -base64 32)" php artisan route:list --path=pos/imei-consent
```

PHP 8.4.29, PHPUnit 11.5.57. 20 tests passed with 337 assertions. No matching local routes. New `pos/tests/Feature/RaImeiConsentTest.php` exercises two synthetic shops via HTTP, access boundaries, missing consent/key, scoped tags, replacement, withdrawal, mismatch, replay, limits, expiry, branch/shop/stock changes, unchanged inventory and independent schema rollback. Existing booking and phone grid suites passed. Scanner pilot remains separate.

Rollback by declining the branch or reverting `0c1e998a406aed0d1db2ad7f6cd8cc48f7cf0f98` on a review branch. No application database rollback is needed. The isolated schema's down method removes only the two review tables.

Before any activation, review the purpose and consent wording with the owner, verify the recipient selection and private handoff flow, require fresh authentication, review privacy obligations and rights handling, suppress request capture throughout the stack, isolate and rotate keys, and enforce automatic deletion of expired tags and bounded restricted audit retention. Test MySQL lock races, distributed abuse controls, CSRF and session behavior, and the eventual UI separately. None of those live controls or integrations were verified here.
