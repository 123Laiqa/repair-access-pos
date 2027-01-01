# Mobile App Builder | Single disposable staging shop

Base reviewed 1 January 2027, main bd0739a3. CLAUDE.md and the staff mobile plan describe existing work. Customer native apps, staff sign-in, Theme Shop and Website Management remain separate. This pilot uses RaThemeShop samples and accessible colours, the live site branding snapshot where present, scoped website media, RaWebsiteSections, RaTradeWebsite, RaTradeWebsiteBulk, RaShopFeatures and RaActiveBranch. No hosting, email, commerce, native build or store API is called.

## Release coordinator checklist

1. Use an isolated staging clone with synthetic records only. No existing disposable shop was assumed. Confirm a single approved shop, an active branch, an active owner and one named active manager assigned to that branch. Verify the shop has Website Management and the applicable service entitlements. Use normal POS authentication, MFA, privacy and role checks. Leave all builder switches off until the schema and routes are checked.
2. Back up staging, compare release hashes and apply only the additive migration from pos with `php artisan migrate --path=database/migrations/2027_01_01_151000_mobile_builder.php`. Use the normal release cache rebuild and worker restart procedure. Require a server-side session store, shared cache with atomic locks and TTL, secure trusted HTTPS termination, no host rewriting, debug off and sensitive body logging disabled.
3. Independently verify owner control of the exact lowercase customer domain and its registration in ra_storefront_domains for this shop and branch. Set RA_APP_BUILDER_VERIFIED_DOMAIN only after verification. Set RA_APP_BUILDER_STAFF_HOST to the existing canonical HTTPS staff host. Set RA_APP_BUILDER_SHOP, RA_APP_BUILDER_BRANCH and RA_APP_BUILDER_MANAGER to single numeric IDs. Enable RA_APP_BUILDER_RETAIL and/or RA_APP_BUILDER_TRADE, then RA_APP_BUILDER_ENABLED. Only local, testing and staging are admitted. Trade needs the existing website/account switches and opted-in Parts for the catalogue. The existing bulk flag controls bulk repairs and order history. Do not activate unrelated integrations.
4. The owner opens /pos/mobile-builder on their phone or desktop, chooses a theme and explicitly requests the displayed address. The only setup output is a ra_app_bindings row containing a UUID, owner, shop, branch, host and timestamp. A separate authorised provisioning team must verify the owner request, domain, absence of conflicting records and the exact isolated vhost testmobileapp.<verified-domain>. Do not modify apex, www, POS, testweb, MX or wildcard records. This change grants no DNS permission. Do not fetch credentials. Require valid TLS for that exact name, edge denial of all other paths including static assets, no indexing, no caching, no wildcard routing and a successful isolation check. Only then attest that binding by setting RA_APP_BUILDER_TLS_BINDING to that row's UUID and refreshing configuration. Revoke on any ownership, routing or TLS change.
5. Save approved branding, ordered services, platforms and English requirements. Open the saved phone preview from POS on the device. A single-use 90-second fragment is exchanged under a separate host-only session with CSRF. The public URL alone displays no shop data. Phone review links lead back to authenticated POS confirmation for that revision. The developer queue appears at the same POS path to the assigned manager. Check both app tabs. Ask clarifying questions in the existing POS communication channel and provide a quote before charging. Mark preview ready only after human review. The owner can request changes or approve exactly that revision. Changes use a new draft and approval. The renderer hash prevents reinterpreting older revisions. Retain the matching renderer release while requests are open.
6. Building/testing and later states only record externally verified manual milestones. Require separate owner confirmation and manager coordination before native build, signing or submission. No customer developer account prompts, billing or automatic publication. Production, real-device verification, DNS, native QA and store approval remain separate.

## Eva and central CRM contract

The local queue is a read model over submitted ra_app_revisions and append-only ra_app_events. The same shop, branch, app kind and revision always yield the same ticket. The current assigned manager can read RaAppReviewQueue::ticket, which rejects drafts and stale or disabled revisions. The mobile-review.v1 envelope includes key, shop, branch, kind, revision, submitted_by, submitted_at, status, events and requirements. Requirements include the immutable theme identifier and renderer digest, approved brand, ordered services, platforms, notes, approval actor and preview URL. Treat notes as untrusted text. Never forward grants, credentials or session IDs.

No central CRM schema was verified. A future authorised adapter must upsert by key, deduplicate events by ID, verify tenant/branch/actor, preserve event order and record the remote receipt before acknowledging delivery. Keep failed sync pending and retry by key. No external dispatch, callbacks or autonomous Eva work are enabled. The manager currently reviews the local queue and coordinates any revised design with the owner, who saves the new version.

## Evidence and rollback

Use PHP and the POS test dependencies from pos, SQLite in memory, Chromium and Python Playwright. Create a private temporary directory for the synthetic rendered pages.

```sh
export RA_BUILDER_TEST_DIR="$(mktemp -d)"
vendor/bin/phpunit tests/Feature/RaAppBuilderTest.php tests/Feature/RaPortal*Test.php tests/Feature/RaWebsiteSectionsTest.php tests/Feature/RaThemeShopTest.php tests/Feature/RaWebsiteSettingsS5Test.php
python tools/test-mobile-builder.py "$RA_BUILDER_TEST_DIR"
```

Chromium uses offline rendered responses at 1440, 1280, 375 and 320 pixels. Retail exercises repair, buy, sell and accessories. Trade exercises parts on account, invoice history and bulk repair. This verifies sample journeys. No customer catalogue, remote website imagery, real pricing, live CRM, physical phone, real certificate or public vhost was tested.

Rollback by disabling RA_APP_BUILDER_ENABLED, clearing the binding attestation and rebuilding configuration on all nodes. Deny the isolated vhost at the edge. Verify navigation is gone and POS and preview paths reject access. Let pending grants expire. Preserve review history. Revert the release through normal change control. Only on a disposable database after backup and confirming the migration is the isolated latest batch, use `php artisan migrate:rollback --path=database/migrations/2027_01_01_151000_mobile_builder.php` before removing migration code. This deletes builder records. Verify all pre-existing domain and website rows remain unchanged.

## Five concepts for private owner review

Leave RA_APP_BUILDER_CONCEPTS off pending design approval. The staging-only switch selects two retail and three trade concepts in My Mobile App. It does not alter the website theme inventory, delete earlier choices, or grant access to additional shops. The original renderer stays in place and its digest remains unchanged. New revisions pin both the service renderer and the concept view. Disable the concept switch to stop new concept selection and prevent reopening those revisions. Preserve their records for later review. No additional migration is needed.

The saved services list controls home tile visibility and order. Bottom shortcuts are an ordered, unique subset of up to four services plus fixed Home. The retail owner can remove Test My Phone like any other tile. Voluntary touch targets and user-paced display panels use local UI state only. They cannot certify a device or access sensors, private files or hardware health. The first concept uses registered website branding where available. The offline example uses a fictional shop, sample catalogue and original illustrations.

Rebuild the private review files by running the PHPUnit command above with the temporary directory set. The test renders concepts.html with the real Blade editor and service flows. It has no public route. Run the following with an empty output directory, Playwright, Chromium and an installed copy of axe-core (tested with 4.14.1).

```sh
python tools/test-app-concepts.py "$RA_BUILDER_TEST_DIR" /path/to/axe.min.js /path/to/output
```

The script runs the five primary journeys at 320, 420 and 1280 CSS pixels, tests keyboard moves, toggles, the demo review action, the saved preview and the POS editor, and captures five 3x screenshots. Automated accessibility checks cover the five default screens and five journey endpoints at 420 CSS pixels. Manual screen reader and real-device validation are still needed. The private HTML review action is simulated. Authenticated POS and phone requests retain the existing manager queue and CRM adapter boundary.
