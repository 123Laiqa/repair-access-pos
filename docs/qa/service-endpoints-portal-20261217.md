# Machine endpoints under the portal split — 17 Dec 2026

Branch: `claude/service-endpoints-portal-20261217`
Flag: `RA_MACHINE_ENDPOINTS_ON_SERVICE_HOSTS` (default **false**, nothing changes until it is set)
No migration, no schema change, no new route, no permission change.

Follows on from `customer-links-portal-20261217.md`. That batch fixed the two public **customer**
links the split stranded; the route sweep that found them also turned up three endpoints with no
host. This batch fixes the two that are machine endpoints. The third is a product decision and is
still untouched (see below).

## The defect

With `RA_PORTAL_SEPARATION=true` (live since 16 Dec), two machine endpoints reach **no host at all**:

| Endpoint | Path | Called by |
|---|---|---|
| Zapier app API | `/api/zapier/v1/*` | the Repair Access Zapier app, bearer API key |
| WhatsApp webhook | `/hooks/whatsapp` | Meta, signed with the app secret |

Why each host refuses them:

- **Staff portal** — `RaPortalBoundary` allows `/`, sign-in, support, identity paths and `pos/*`.
  Neither path is under `pos/`, so both 404.
- **Operator portal** — only `admin/*`.
- **Service host (`RA_SERVICE_HOSTS`)** — the boundary's service rule matches `api/v1/*` and
  `payments/*` only. `api/zapier/v1/me` does not match `api/v1/*` (the segment after `api/` is
  `zapier`), and `hooks/whatsapp` matches neither. Both therefore fall through to
  `abort_unless($portal !== null, 404)`, and on a service host `$portal` is null — so they 404 on
  the one kind of host that exists to answer them.
- **Sales site (apex, `APP_URL`)** — static document root, does not run the app.

Not currently breaking live: `RA_ZAPIER` and `RA_WHATSAPP` are both off, and `RA_SERVICE_HOSTS` is
unset. It would break the moment either integration is switched on after the split.

This is the same shape of defect as the customer-links batch, but the answer differs: these two are
called by another system, carry no session and have no user-facing page, so they belong on a service
origin, exactly like `api/v1/*` — not on the staff portal.

## The change

- `config/ra_portals.php` — `machine_endpoints_on_service_hosts`
  (`RA_MACHINE_ENDPOINTS_ON_SERVICE_HOSTS`), off by default.
- `RaPortalHosts::machineEndpointsOnServiceHosts()` — requires `RA_PORTAL_SEPARATION` as well, so
  the flag is inert on a single-host install (where the boundary returns early anyway).
- `RaPortalHosts::machineEndpointPath()` — matches `api/zapier/v1/*` and `hooks/whatsapp` and
  nothing else. Deliberately an explicit list, not `hooks/*`: a boundary should name what it opens.
- `RaPortalBoundary` — with the flag on, those two paths take the same branch as `api/v1/*` and
  `payments/*`: served on a `RA_SERVICE_HOSTS` origin, 404 on every other host.

With the flag unset the paths fall through exactly as they do today, so the diff is inert twice
over: once on the flag and once on `RA_SERVICE_HOSTS` being empty.

## Access is not widened

Both endpoints keep every gate they already had; this only decides which host answers:

- Zapier — `RaZapierApiController::available()` still requires `RA_ZAPIER` plus API keys and the
  webhook tables, then a `ra122_…` bearer key matched by hash against a non-revoked client whose
  shop is approved, with per-IP and per-client rate limits. Tenancy comes from the key.
- WhatsApp — the controller still 404s unless `RA_WHATSAPP=true` and the provider is `meta`, the
  verify handshake still needs the ≥16-character verify token, and every POST is still rejected
  unless the `X-Hub-Signature-256` HMAC matches the app secret.

Serving them on a service host that is not also a portal host means neither endpoint gains a POS or
Super Admin session cookie: the boundary's `return $next($request)` for this branch happens before
the per-portal session rebinding, as it already does for `api/v1/*`.

## Tenant, role and branch checks

Neither endpoint has a role or branch dimension — both are machine callers with no user session.
Tenancy is carried by the credential (Zapier: the hashed API key's `ra_shop_id`; WhatsApp: Meta's
signed payload resolved against the shop's own settings), not by the host, and this change does not
touch either path. The flag opens those two paths only — `admin`, `pos`, `api/zapier/v2/*` and
`hooks/anything-else` all still 404 on a service host (covered by test).

## MySQL migration checks

Not applicable: there is no migration in this batch. Nothing was added to
`pos/database/migrations`, so neither the 64-character auto-generated index name problem nor the
second `TIMESTAMP NOT NULL` without a default can arise here.

## Tests

`pos/tests/Feature/RaPortalServiceEndpointsTest.php` — 15 tests. Zapier: reaches the app on a
service host, refused on the staff, operator and unknown hosts, still refused on a service host with
the flag off, unchanged when the portals are not split. WhatsApp: verification handshake succeeds on
a service host, refused on the staff and operator addresses, still refused with the flag off, wrong
verify token still 403, unsigned POST still 403. Flag scope: no other path opened on a service host,
no cross-portal path opened, the `api/v1` rule unchanged.

The Zapier assertions distinguish a boundary 404 from the controller's own 404 by its JSON body
(`{"error":"Not found"}`), so "served" really means the request reached the app rather than simply
returning the same status code.

## Rollback

Unset `RA_MACHINE_ENDPOINTS_ON_SERVICE_HOSTS` (or set it false) — the boundary returns to exactly
today's behaviour with no deploy. To remove the code, revert the branch; nothing else depends on it.

## Still needed before this helps live

`RA_MACHINE_ENDPOINTS_ON_SERVICE_HOSTS=true` **and** a `RA_SERVICE_HOSTS` entry in the live `.env`,
plus the integration's own flag. All of those are live changes and were **not** made from this run.

## Still unfixed, reported only

`/s/{slug}` — the customer-app short link a shop copies out of the POS to share. It is generated on
the staff address and then 404s there. Where it belongs (the sales site, a shop storefront, or the
staff portal behind a flag like the customer links) is a product decision, not a code fix, so it has
been left alone and reported to the mailbox for Taswar to settle.
