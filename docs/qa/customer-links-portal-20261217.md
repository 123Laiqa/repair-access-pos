# Public customer links under the portal split — 17 Dec 2026

Branch: `claude/public-links-portal-20261217`
Flag: `RA_CUSTOMER_LINKS_ON_STAFF_HOST` (default **false**, nothing changes until it is set)
No migration, no schema change, no new route, no permission change.

## The defect

With `RA_PORTAL_SEPARATION=true` (live since 16 Dec), two public customer pages reach **no host at all**:

| Page | Path | Where it is sent from |
|---|---|---|
| Newsletter unsubscribe | `/newsletter/unsubscribe/{id}/{token}` | every shop marketing email |
| Trade invite acceptance | `/trade-invite/{token}` | trade/supplier invite email |

Why each host refuses them:

- **Sales site (apex, `APP_URL`)** — the document root serves static files; neither path is in the
  host-routing `.htaccess` list, and the apex is not a portal host, so `RaPortalBoundary` would 404
  them even if they reached Laravel.
- **Staff portal** — `RaPortalBoundary` allows `/`, sign-in, support, identity paths and `pos/*`.
  Neither path is under `pos/`, so both 404.
- **Operator portal** — only `admin/*`.

Links in these emails are built outside a request (console commands, queued mail), so they use
`APP_URL`, which on a split install is the sales site. The pages are token-gated and carry no
session, so they belong to no portal — this is the same situation `RA_TRIAL_ON_STAFF_HOST` was added
for, and it is fixed the same way.

Not currently breaking live: newsletter send and trade-invite email are both switched off. It would
break the moment either flag is turned on.

Checked and **not** affected: the customer payment link (`RaRepairPayLinks`) is
`/pos/c/pay/{token}` and the existing-shop supplier invite is `/pos/supplier-invite/{token}`. Both
sit under `pos/`, so every portal host already serves them.

## The change

- `config/ra_portals.php` — `customer_links_on_staff_host` (`RA_CUSTOMER_LINKS_ON_STAFF_HOST`), off.
- `RaPortalHosts::customerLinksOnStaffHost()`, `::customerLinkPath()`, `::customerLinkUrl()`.
- `RaPortalBoundary` — with the flag on, the staff portal also serves those two paths. A
  shop-branded POS address (via the origin) may serve its own shop's links.
- `RaNewsletter::unsubscribeUrl()` and `RaTradeInvites::url()` build on the staff address **only**
  when the current host cannot serve app routes: no request at all (scheduled mail, a console
  command), or a host outside the portals such as the sales site. A request already on the staff
  address, the origin or a shop-branded POS address keeps its own host, so branded links stay
  branded.

## Tenant, role and branch checks

The two pages are public and token-gated; there is no role or branch dimension. Tenancy is carried
by the token itself — `RaNewsletter::findByToken()` HMACs the shop id, subscriber id and address, so
a token cannot be replayed against another shop. A wrong token is still a 404 on the staff address
(covered by test). The flag opens those two paths only: `admin`, `newsletter` and every other path
still 404 on the staff address (covered by test).

## Tests

`pos/tests/Feature/RaPortalCustomerLinksTest.php` — 11 tests. Boundary: served on staff, refused on
operator, still 404 with the flag off, bad token still rejected, no other path opened. Links: built
on the staff address outside a request, both trade-invite kinds, current host kept when the request
is already on a portal host, unchanged with the flag off, unchanged when the portals are not split,
malformed staff host ignored.

## Rollback

Unset `RA_CUSTOMER_LINKS_ON_STAFF_HOST` (or set it false) — the boundary and both link builders
return to exactly today's behaviour with no deploy. To remove the code, revert the branch; nothing
else depends on it.

## Still needed before this helps live

`RA_CUSTOMER_LINKS_ON_STAFF_HOST=true` in the live `.env`. That is a live change and was **not**
made from this run.
